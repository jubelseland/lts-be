<?php

namespace App\Services;

use App\Enums\PlatformQrisUsage;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\PlatformQris;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\ImageStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SubscriptionPaymentService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionCalculator $calculator,
        private readonly SubscriptionAccess $access,
        private readonly PlatformWorkflowNotificationService $platformNotifications,
    ) {}

    /** Upload the transfer proof of an open invoice. Only an admin of the SSB may do this. */
    public function submit(User $user, SubscriptionInvoice $invoice, UploadedFile $file): SubscriptionPaymentProof
    {
        if ($user->tenant_id !== $invoice->tenant_id || ! $user->hasRole('admin')) {
            throw new AuthorizationException('Hanya admin SSB yang dapat membayar tagihan langganan.');
        }

        $storedPath = null;
        $disk = Storage::disk('s3');

        try {
            $proof = DB::transaction(function () use ($user, $invoice, $file, $disk, &$storedPath): SubscriptionPaymentProof {
                $locked = SubscriptionInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->status !== SubscriptionInvoiceStatus::Open) {
                    throw ValidationException::withMessages(['proof' => $locked->status === SubscriptionInvoiceStatus::Cancelled
                        ? 'Tagihan ini sudah diganti. Periksa nominal tagihan terbaru, lalu unggah lagi.'
                        : 'Invoice ini tidak sedang menunggu pembayaran.']);
                }

                $qris = PlatformQris::activeFor(PlatformQrisUsage::Subscription);

                if ($qris === null) {
                    throw ValidationException::withMessages(['proof' => 'QRIS pembayaran langganan belum tersedia. Hubungi admin Platform.']);
                }

                $storedPath = ImageStorage::storeWithVisibility(
                    $file,
                    'subscription-payment-proofs/' . $locked->tenant_id . '/' . $locked->getKey(),
                    'private',
                );

                if (blank($storedPath) || ! $disk->exists($storedPath)) {
                    throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan. Silakan coba lagi.']);
                }

                $proof = SubscriptionPaymentProof::query()->create([
                    'invoice_id' => $locked->getKey(),
                    'tenant_id' => $locked->tenant_id,
                    'platform_qris_id' => $qris->getKey(),
                    'proof_path' => $storedPath,
                    'proof_original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'proof_mime_type' => 'image/webp',
                    'proof_file_size' => $disk->size($storedPath),
                    'status' => SubscriptionPaymentProof::STATUS_PENDING,
                    'submitted_by_user_id' => $user->getKey(),
                ]);

                $locked->update(['status' => SubscriptionInvoiceStatus::PendingVerification]);

                return $proof;
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== '') {
                $disk->delete($storedPath);
            }

            throw $exception;
        }

        $this->platformNotifications->subscriptionProofSubmitted((string) $proof->getKey());

        return $proof;
    }

    /**
     * Upgrade and pay in one step, so an upgrade is only billed once its proof is in. Nothing changes
     * when the total differs from the one the admin was shown.
     */
    public function submitUpgrade(
        User $user,
        TenantSubscription $subscription,
        SubscriptionPlan $plan,
        int $months,
        int $expectedTotal,
        UploadedFile $file,
    ): SubscriptionPaymentProof {
        return DB::transaction(function () use ($user, $subscription, $plan, $months, $expectedTotal, $file): SubscriptionPaymentProof {
            $invoice = $this->subscriptions->changePlan($subscription, $plan, $months, $user);

            if ($invoice === null || $invoice->total_amount !== $expectedTotal) {
                throw ValidationException::withMessages(['proof' => 'Harga paket atau biaya QRIS baru saja berubah. Periksa total terbaru, lalu unggah lagi.']);
            }

            return $this->submit($user, $invoice, $file);
        });
    }

    /** Accept a payment and move the subscription into the period it paid for. */
    public function approve(SubscriptionPaymentProof $proof, PlatformUser $actor): void
    {
        DB::transaction(function () use ($proof, $actor): void {
            [$lockedProof, $invoice] = $this->lockPending($proof);
            $subscription = $this->subscriptions->applyDueChanges(
                TenantSubscription::query()->whereKey($invoice->subscription_id)->lockForUpdate()->firstOrFail(),
            );

            $today = $this->subscriptions->today();
            $activeUntil = $subscription->active_until;
            [$remainingDays, $totalDays] = $this->subscriptions->unusedPeriod($subscription);
            $carried = $remainingDays > 0
                ? $this->calculator->unusedValue($subscription->period_value, $totalDays, $remainingDays)
                : 0;
            $isUpgrade = $invoice->type === SubscriptionInvoiceType::Upgrade;

            $start = $isUpgrade || $this->access->hasLapsed($activeUntil, $lockedProof->created_at) ? $today : $activeUntil->addDay();
            $end = $this->calculator->periodEnd($start, $invoice->month_count);
            $bonusDays = 0;

            if ($isUpgrade) {
                $bonusDays = $this->subscriptions->upgradeBonusDays($subscription, $invoice->price_amount, $this->calculator->days($start, $end));
                $end = $end->addDays($bonusDays);
            }

            // A change scheduled after this invoice was issued stays for the next one.
            $appliesSchedule = $isUpgrade || ($invoice->plan_id === $subscription->next_plan_id
                && $invoice->month_count === $subscription->next_month_count);

            // The period carrying a value begins where the paid time does, so free days before it keep none.
            $periodStart = $isUpgrade || $carried === 0 ? $start : $today->max($subscription->period_starts_on ?? $today);

            $before = $this->subscriptions->snapshot($subscription);

            // A renewal paid early keeps the running plan until its own period begins. An upgrade starts now.
            $waits = ! $isUpgrade
                && $start->toDateString() > $today->toDateString()
                && ($subscription->paid_changes !== null
                    || $invoice->plan_id !== $subscription->plan_id
                    || $invoice->month_count !== $subscription->month_count);

            $subscription->fill([
                ...($waits
                    ? ['paid_changes' => [...($subscription->paid_changes ?? []), [
                        'starts_on' => $start->toDateString(),
                        'plan_id' => $invoice->plan_id,
                        'month_count' => $invoice->month_count,
                    ]]]
                    : ['plan_id' => $invoice->plan_id, 'month_count' => $invoice->month_count, 'paid_changes' => null]),
                'period_starts_on' => $periodStart,
                'active_until' => $end,
                'period_value' => $invoice->price_amount + $carried,
                'trial_ends_on' => null,
                ...($appliesSchedule ? ['next_plan_id' => null, 'next_month_count' => null] : []),
            ])->save();

            $invoice->update([
                'status' => SubscriptionInvoiceStatus::Paid,
                'paid_at' => now(),
                'period_starts_on' => $start,
                'period_ends_on' => $end,
                'bonus_days' => $bonusDays,
            ]);

            $this->review($lockedProof, $actor, SubscriptionPaymentProof::STATUS_APPROVED);
            $this->subscriptions->record($subscription, $isUpgrade ? 'upgraded' : 'renewed', $before, $actor);
            app(SsbWorkflowNotificationService::class)->subscriptionProofReviewed((string) $lockedProof->getKey());
        });
    }

    /** Refuse a proof; the invoice goes back to open so the SSB can upload again. */
    public function reject(SubscriptionPaymentProof $proof, PlatformUser $actor, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Alasan penolakan wajib diisi.']);
        }

        DB::transaction(function () use ($proof, $actor, $reason): void {
            [$lockedProof, $invoice] = $this->lockPending($proof);

            $this->review($lockedProof, $actor, SubscriptionPaymentProof::STATUS_REJECTED, $reason);
            $invoice->update(['status' => SubscriptionInvoiceStatus::Open]);
            app(SsbWorkflowNotificationService::class)->subscriptionProofReviewed((string) $lockedProof->getKey());
        });
    }

    /** @return array{SubscriptionPaymentProof, SubscriptionInvoice} */
    private function lockPending(SubscriptionPaymentProof $proof): array
    {
        $lockedProof = SubscriptionPaymentProof::query()->whereKey($proof->getKey())->lockForUpdate()->firstOrFail();
        $invoice = SubscriptionInvoice::query()->whereKey($lockedProof->invoice_id)->lockForUpdate()->firstOrFail();

        if ($lockedProof->status !== SubscriptionPaymentProof::STATUS_PENDING || $invoice->status !== SubscriptionInvoiceStatus::PendingVerification) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran ini sudah ditinjau.']);
        }

        return [$lockedProof, $invoice];
    }

    private function review(SubscriptionPaymentProof $proof, PlatformUser $actor, string $status, ?string $reason = null): void
    {
        $proof->update([
            'status' => $status,
            'rejection_reason' => $reason,
            'reviewed_by_platform_user_id' => $actor->getKey(),
            'reviewed_at' => now(),
        ]);
    }
}
