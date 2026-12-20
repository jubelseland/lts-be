<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionInvoiceStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\CompetitionExpense;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Support\RupiahFormatter;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionFinanceService
{
    public function __construct(private readonly LtsWorkflowNotificationService $notifications) {}

    public function issueInvoice(
        CompetitionEntry $entry,
        LtsUser $actor,
        mixed $amount = null,
        ?CarbonInterface $dueAt = null,
        ?string $notes = null,
    ): CompetitionInvoice {
        $this->authorizeManage($actor);

        try {
            return DB::transaction(function () use ($entry, $actor, $amount, $dueAt, $notes): CompetitionInvoice {
                $lockedEntry = CompetitionEntry::query()->lockForUpdate()
                    ->with(['category.competition', 'tenant', 'tournamentTeam'])
                    ->whereKey($entry->getKey())->firstOrFail();

                if ($lockedEntry->status !== CompetitionEntryStatus::Approved) {
                    throw ValidationException::withMessages(['competition_entry_id' => 'Tagihan hanya dapat diterbitkan untuk pendaftaran yang disetujui.']);
                }

                if ($lockedEntry->invoice()->exists()) {
                    throw ValidationException::withMessages(['competition_entry_id' => 'Pendaftaran ini sudah memiliki tagihan.']);
                }

                $registrationFee = $lockedEntry->category->registration_fee;

                if ($registrationFee === null || $registrationFee <= 0) {
                    throw ValidationException::withMessages(['competition_entry_id' => 'Kategori ini tidak memiliki biaya pendaftaran yang dapat ditagihkan.']);
                }

                $amount ??= $registrationFee;
                $amount = $this->positiveIntegerAmount($amount, 'amount');

                $invoice = new CompetitionInvoice([
                    'competition_entry_id' => $lockedEntry->getKey(),
                    'invoice_number' => $this->newInvoiceNumber(),
                    'amount' => $amount,
                    'issued_at' => now(),
                    'due_at' => $dueAt,
                    'notes' => $notes,
                    'created_by_lts_user_id' => $actor->getKey(),
                ]);
                $invoice->save();
                app(SsbWorkflowNotificationService::class)->competitionInvoiceChanged((string) $invoice->getKey(), 'issued');

                return $invoice->refresh();
            });
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'competition_invoices_competition_entry_id_unique')) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Pendaftaran ini sudah memiliki tagihan.']);
            }

            throw $exception;
        }
    }

    public function cancelInvoice(CompetitionInvoice $invoice, string $reason, LtsUser $actor): CompetitionInvoice
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'cancellation_reason');

        return DB::transaction(function () use ($invoice, $reason, $actor): CompetitionInvoice {
            $locked = CompetitionInvoice::query()->lockForUpdate()->whereKey($invoice->getKey())->firstOrFail();

            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan sudah dibatalkan.']);
            }

            if ($locked->payments()->whereIn('status', [CompetitionPaymentStatus::PendingVerification, CompetitionPaymentStatus::Verified])
                ->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan dengan pembayaran aktif tidak dapat dibatalkan.']);
            }

            $locked->forceFill([
                'cancelled_at' => now(),
                'cancelled_by_lts_user_id' => $actor->getKey(),
                'cancellation_reason' => $reason,
            ])->save();
            app(SsbWorkflowNotificationService::class)->competitionInvoiceChanged((string) $locked->getKey(), 'cancelled');

            return $locked->refresh();
        });
    }

    public function recordPayment(
        CompetitionInvoice $invoice,
        mixed $amount,
        CompetitionPaymentMethod | string $method,
        CarbonInterface $paidAt,
        LtsUser $actor,
        ?string $reference = null,
        ?string $notes = null,
    ): CompetitionPayment {
        $this->authorizeManage($actor);
        $amount = $this->positiveIntegerAmount($amount, 'amount');
        $method = $method instanceof CompetitionPaymentMethod ? $method : CompetitionPaymentMethod::tryFrom($method);

        if ($method === null) {
            throw ValidationException::withMessages(['method' => 'Metode pembayaran tidak valid.']);
        }

        return DB::transaction(function () use ($invoice, $amount, $method, $paidAt, $actor, $reference, $notes): CompetitionPayment {
            $locked = CompetitionInvoice::query()->lockForUpdate()->whereKey($invoice->getKey())->firstOrFail();

            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan yang dibatalkan tidak dapat menerima pembayaran.']);
            }

            if ($locked->entry?->status !== CompetitionEntryStatus::Approved) {
                throw ValidationException::withMessages(['invoice' => 'Pembayaran manual hanya dapat dicatat setelah pendaftaran disetujui. SSB harus mengirim bukti transfer untuk ditinjau bersama pendaftarannya.']);
            }

            if ($locked->payments()->where('status', CompetitionPaymentStatus::PendingVerification)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan memiliki bukti pembayaran yang masih menunggu verifikasi.']);
            }

            $paidBefore = (int) $locked->payments()
                ->where('status', CompetitionPaymentStatus::Verified)
                ->whereNull('voided_at')->sum('amount');
            $outstanding = (int) $locked->amount - $paidBefore;

            if ($amount > $outstanding) {
                throw ValidationException::withMessages(['amount' => 'Pembayaran melebihi sisa tagihan sebesar ' . RupiahFormatter::format(max($outstanding, 0)) . '.']);
            }

            $payment = new CompetitionPayment([
                'competition_invoice_id' => $locked->getKey(),
                'amount' => $amount,
                'method' => $method,
                'status' => CompetitionPaymentStatus::Verified,
                'reference' => $reference,
                'paid_at' => $paidAt,
                'notes' => $notes,
                'recorded_by_lts_user_id' => $actor->getKey(),
            ]);
            $payment->save();
            app(SsbWorkflowNotificationService::class)->competitionPaymentAdjusted((string) $payment->getKey());

            if ($paidBefore < (int) $locked->amount && ($paidBefore + $amount) === (int) $locked->amount) {
                $this->notifications->invoiceSettled((string) $locked->getKey(), $actor);
            }

            return $payment->refresh();
        });
    }

    public function voidPayment(CompetitionPayment $payment, string $reason, LtsUser $actor): CompetitionPayment
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'void_reason');

        return DB::transaction(function () use ($payment, $reason, $actor): CompetitionPayment {
            $paymentRecord = CompetitionPayment::query()->whereKey($payment->getKey())->firstOrFail();
            $invoice = CompetitionInvoice::query()->lockForUpdate()->whereKey($paymentRecord->competition_invoice_id)->firstOrFail();
            $lockedPayment = CompetitionPayment::query()->lockForUpdate()->whereKey($paymentRecord->getKey())->firstOrFail();

            if ($lockedPayment->voided_at !== null) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran sudah dibatalkan.']);
            }

            if ($lockedPayment->status !== CompetitionPaymentStatus::Verified) {
                throw ValidationException::withMessages(['payment' => 'Bukti pembayaran yang belum diverifikasi tidak dapat dibatalkan sebagai pembayaran.']);
            }

            $lockedPayment->forceFill([
                'voided_at' => now(),
                'voided_by_lts_user_id' => $actor->getKey(),
                'void_reason' => $reason,
            ])->save();
            app(SsbWorkflowNotificationService::class)->competitionPaymentAdjusted((string) $lockedPayment->getKey());

            $invoice->refresh();

            return $lockedPayment->refresh();
        });
    }

    public function verifyPaymentProof(CompetitionPayment $payment, LtsUser $actor): CompetitionPayment
    {
        $this->authorizeManage($actor);

        return DB::transaction(function () use ($payment, $actor): CompetitionPayment {
            $paymentRecord = CompetitionPayment::query()->whereKey($payment->getKey())->firstOrFail();
            $invoice = CompetitionInvoice::query()->lockForUpdate()->whereKey($paymentRecord->competition_invoice_id)->firstOrFail();
            $lockedPayment = CompetitionPayment::query()->lockForUpdate()->whereKey($paymentRecord->getKey())->firstOrFail();

            if ($lockedPayment->status !== CompetitionPaymentStatus::PendingVerification
                || $lockedPayment->voided_at !== null
                || blank($lockedPayment->proof_path)) {
                throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi.']);
            }

            if ($invoice->cancelled_at !== null) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan yang dibatalkan tidak dapat menerima verifikasi pembayaran.']);
            }

            $paidBefore = (int) $invoice->payments()
                ->where('status', CompetitionPaymentStatus::Verified)
                ->whereNull('voided_at')
                ->sum('amount');
            $outstanding = (int) $invoice->amount - $paidBefore;

            if ($outstanding < 1 || (int) $lockedPayment->amount !== $outstanding) {
                throw ValidationException::withMessages(['payment' => 'Nominal bukti pembayaran tidak sesuai dengan sisa tagihan.']);
            }

            $lockedPayment->status = CompetitionPaymentStatus::Verified;
            $lockedPayment->reviewed_by_lts_user_id = $actor->getKey();
            $lockedPayment->reviewed_at = now();
            $lockedPayment->recorded_by_lts_user_id = $actor->getKey();
            $lockedPayment->save();

            $this->notifications->invoiceSettled((string) $invoice->getKey(), $actor);
            app(SsbWorkflowNotificationService::class)->competitionPaymentReviewed((string) $lockedPayment->getKey());

            return $lockedPayment->refresh();
        });
    }

    public function rejectPaymentProof(CompetitionPayment $payment, string $reason, LtsUser $actor): CompetitionPayment
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'rejection_reason');

        return DB::transaction(function () use ($payment, $reason, $actor): CompetitionPayment {
            $paymentRecord = CompetitionPayment::query()->whereKey($payment->getKey())->firstOrFail();
            CompetitionInvoice::query()->lockForUpdate()->whereKey($paymentRecord->competition_invoice_id)->firstOrFail();
            $lockedPayment = CompetitionPayment::query()->lockForUpdate()->whereKey($paymentRecord->getKey())->firstOrFail();

            if ($lockedPayment->status !== CompetitionPaymentStatus::PendingVerification
                || $lockedPayment->voided_at !== null
                || blank($lockedPayment->proof_path)) {
                throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi.']);
            }

            $lockedPayment->status = CompetitionPaymentStatus::Rejected;
            $lockedPayment->reviewed_by_lts_user_id = $actor->getKey();
            $lockedPayment->reviewed_at = now();
            $lockedPayment->rejection_reason = $reason;
            $lockedPayment->save();
            app(SsbWorkflowNotificationService::class)->competitionPaymentReviewed((string) $lockedPayment->getKey());

            return $lockedPayment->refresh();
        });
    }

    /** @param array{description: string, amount: mixed, occurred_on: mixed, payee?: ?string, reference?: ?string, notes?: ?string} $data */
    public function recordExpense(Competition $competition, array $data, LtsUser $actor): CompetitionExpense
    {
        $this->authorizeManage($actor);
        $amount = $this->positiveIntegerAmount($data['amount'] ?? null, 'amount');
        $validated = validator($data, [
            'description' => ['required', 'string', 'max:180'],
            'occurred_on' => ['required', 'date'],
            'payee' => ['nullable', 'string', 'max:180'],
            'reference' => ['nullable', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ])->validate();

        return CompetitionExpense::query()->create([
            'competition_id' => $competition->getKey(),
            'description' => $validated['description'],
            'amount' => $amount,
            'occurred_on' => $validated['occurred_on'],
            'payee' => $validated['payee'] ?? null,
            'reference' => $validated['reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'recorded_by_lts_user_id' => $actor->getKey(),
        ]);
    }

    public function voidExpense(CompetitionExpense $expense, string $reason, LtsUser $actor): CompetitionExpense
    {
        $this->authorizeManage($actor);
        $reason = $this->requiredReason($reason, 'void_reason');

        return DB::transaction(function () use ($expense, $reason, $actor): CompetitionExpense {
            $locked = CompetitionExpense::query()->lockForUpdate()->whereKey($expense->getKey())->firstOrFail();

            if ($locked->voided_at !== null) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran sudah dibatalkan.']);
            }

            $locked->forceFill([
                'voided_at' => now(),
                'voided_by_lts_user_id' => $actor->getKey(),
                'void_reason' => $reason,
            ])->save();

            return $locked->refresh();
        });
    }

    /** @return array{total_invoiced: int, total_received: int, outstanding: int, total_expenses: int, net_cash: int} */
    public function summary(Competition $competition): array
    {
        $entryIds = CompetitionEntry::query()->whereHas('category', fn ($query) => $query->where('competition_id', $competition->getKey()))
            ->select('competition_entries.id');
        $invoices = CompetitionInvoice::query()->whereIn('competition_entry_id', $entryIds)->whereNull('cancelled_at');
        $totalInvoiced = (int) (clone $invoices)->sum('amount');
        $invoiceIds = (clone $invoices)->select('competition_invoices.id');
        $totalReceived = (int) CompetitionPayment::query()->whereIn('competition_invoice_id', $invoiceIds)
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')->sum('amount');
        $totalExpenses = (int) CompetitionExpense::query()->where('competition_id', $competition->getKey())
            ->whereNull('voided_at')->sum('amount');

        return [
            'total_invoiced' => $totalInvoiced,
            'total_received' => $totalReceived,
            'outstanding' => $totalInvoiced - $totalReceived,
            'total_expenses' => $totalExpenses,
            'net_cash' => $totalReceived - $totalExpenses,
        ];
    }

    /**
     * Gross transfers, QRIS MDR, platform fee owed by LTS and net funds from verified, unvoided payments.
     *
     * @return array{gross_received: int, mdr_total: int, platform_fee_due: int, net_received: int}
     */
    public function feeSummary(Competition $competition): array
    {
        $entryIds = CompetitionEntry::query()->whereHas('category', fn ($query) => $query->where('competition_id', $competition->getKey()))
            ->select('competition_entries.id');
        $invoiceIds = CompetitionInvoice::query()->whereIn('competition_entry_id', $entryIds)->whereNull('cancelled_at')
            ->select('competition_invoices.id');

        $totals = CompetitionPayment::query()
            ->whereIn('competition_invoice_id', $invoiceIds)
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')
            ->selectRaw('COALESCE(SUM(amount + payer_fee_amount), 0) as gross_received')
            ->selectRaw('COALESCE(SUM(mdr_amount), 0) as mdr_total')
            ->selectRaw('COALESCE(SUM(platform_fee_amount), 0) as platform_fee_due')
            ->selectRaw('COALESCE(SUM(COALESCE(receiver_net_amount, amount)), 0) as net_received')
            ->first();

        return [
            'gross_received' => (int) ($totals?->gross_received ?? 0),
            'mdr_total' => (int) ($totals?->mdr_total ?? 0),
            'platform_fee_due' => (int) ($totals?->platform_fee_due ?? 0),
            'net_received' => (int) ($totals?->net_received ?? 0),
        ];
    }

    /** @return array{amount: int, paid: int, outstanding: int, status: string} */
    public function invoiceSummary(CompetitionInvoice $invoice): array
    {
        $invoice->loadMissing('payments');
        $paid = (int) $invoice->payments
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')->sum('amount');
        $outstanding = (int) $invoice->amount - $paid;

        if ($invoice->cancelled_at !== null) {
            $status = CompetitionInvoiceStatus::Cancelled;
        } elseif ($outstanding <= 0) {
            $status = CompetitionInvoiceStatus::Paid;
        } elseif ($invoice->due_at !== null && $invoice->due_at->toDateString() < today()->toDateString()) {
            $status = CompetitionInvoiceStatus::Overdue;
        } elseif ($paid > 0) {
            $status = CompetitionInvoiceStatus::PartiallyPaid;
        } else {
            $status = CompetitionInvoiceStatus::Unpaid;
        }

        return ['amount' => (int) $invoice->amount, 'paid' => $paid, 'outstanding' => max($outstanding, 0), 'status' => $status->value];
    }

    private function newInvoiceNumber(): string
    {
        return CompetitionInvoice::generateInvoiceNumber();
    }

    private function positiveIntegerAmount(mixed $amount, string $field): int
    {
        if (filter_var($amount, FILTER_VALIDATE_INT) === false || (int) $amount <= 0) {
            throw ValidationException::withMessages([$field => 'Nominal harus berupa bilangan bulat Rupiah yang lebih besar dari nol.']);
        }

        return (int) $amount;
    }

    private function requiredReason(string $reason, string $field): string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages([$field => 'Alasan wajib diisi minimal 3 karakter.']);
        }

        return $reason;
    }

    private function authorizeManage(LtsUser $actor): void
    {
        if (! $actor->hasPermission('competition-finance.manage')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengelola keuangan kompetisi.');
        }
    }
}
