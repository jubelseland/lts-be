<?php

namespace App\Services;

use App\Enums\PlatformQrisUsage;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\PlatformQris;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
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
            return DB::transaction(function () use ($user, $invoice, $file, $disk, &$storedPath): SubscriptionPaymentProof {
                $locked = SubscriptionInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->status !== SubscriptionInvoiceStatus::Open) {
                    throw ValidationException::withMessages(['proof' => 'Invoice ini tidak sedang menunggu pembayaran.']);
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
                    'proof_mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'proof_file_size' => (int) $file->getSize(),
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
    }

    /** Accept a payment and move the subscription into the period it paid for. */
    public function approve(SubscriptionPaymentProof $proof, PlatformUser $actor): void
    {
        DB::transaction(function () use ($proof, $actor): void {
            [$lockedProof, $invoice] = $this->lockPending($proof);
            $subscription = TenantSubscription::query()->whereKey($invoice->subscription_id)->lockForUpdate()->firstOrFail();

            $today = $this->subscriptions->today();
            $activeUntil = $subscription->active_until;
            $periodStart = $subscription->period_starts_on;
            $remainingDays = $activeUntil !== null && $activeUntil->toDateString() >= $today->toDateString()
                ? $this->days($today, $activeUntil)
                : 0;
            $totalDays = $activeUntil !== null && $periodStart !== null ? $this->days($periodStart, $activeUntil) : 0;
            $carried = $remainingDays > 0
                ? $this->calculator->unusedValue($subscription->period_value, $totalDays, $remainingDays)
                : 0;
            $isUpgrade = $invoice->type === SubscriptionInvoiceType::Upgrade;

            $start = $isUpgrade || $this->hadLocked($activeUntil, $lockedProof, $today) ? $today : $activeUntil->addDay();
            $end = $this->calculator->periodEnd($start, $invoice->billing_cycle, $invoice->month_count);
            $bonusDays = 0;

            if ($isUpgrade && $remainingDays > 0) {
                $bonusDays = $subscription->trial_ends_on !== null
                    ? $remainingDays
                    : $this->calculator->bonusDays($subscription->period_value, $totalDays, $remainingDays, $invoice->price_amount, $this->days($start, $end));
                $end = $end->addDays($bonusDays);
            }

            $before = $this->subscriptions->snapshot($subscription);

            $subscription->fill([
                'plan_id' => $invoice->plan_id,
                'billing_cycle' => $invoice->billing_cycle,
                'month_count' => $invoice->month_count,
                'period_starts_on' => $start->min($today),
                'active_until' => $end,
                'period_value' => $invoice->price_amount + $carried,
                'trial_ends_on' => null,
                'next_plan_id' => null,
                'next_billing_cycle' => null,
                'next_month_count' => null,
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

    /**
     * Whether the SSB lost access before it paid, which restarts the period today. A proof sent
     * before the lock date keeps the old end however late it is verified.
     */
    private function hadLocked(?CarbonImmutable $activeUntil, SubscriptionPaymentProof $proof, CarbonImmutable $today): bool
    {
        if ($activeUntil === null) {
            return true;
        }

        $graceDays = (int) PlatformSetting::query()->whereKey(1)->value('subscription_grace_days');
        $lastOpenDay = $activeUntil->addDays($graceDays)->toDateString();

        return $today->toDateString() > $lastOpenDay
            && $proof->created_at->setTimezone(TenantTimezone::DEFAULT)->toDateString() > $lastOpenDay;
    }

    /** Number of calendar days from $first to $last, both included. */
    private function days(CarbonImmutable $first, CarbonImmutable $last): int
    {
        return (int) $first->diffInDays($last) + 1;
    }
}
