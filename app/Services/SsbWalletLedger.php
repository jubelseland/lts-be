<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\FinancePayment;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

final class SsbWalletLedger
{
    /**
     * Credits the SSB wallet with the net amount of a verified student payment, exactly once per payment.
     *
     * @param  array<string, mixed>  $meta
     */
    public function creditStudentPayment(FinancePayment $payment, int $amount, string $description, array $meta = []): SsbWalletEntry
    {
        return $this->post(
            SsbWalletEntry::DIRECTION_CREDIT,
            (string) $payment->tenant_id,
            $amount,
            SsbWalletEntry::SOURCE_STUDENT_PAYMENT,
            (string) $payment->getKey(),
            $description,
            $meta,
        );
    }

    /**
     * Holds the withdrawal amount by debiting the wallet, exactly once per withdrawal.
     */
    public function debitWithdrawal(SsbWithdrawal $withdrawal, string $description): SsbWalletEntry
    {
        return $this->post(
            SsbWalletEntry::DIRECTION_DEBIT,
            (string) $withdrawal->tenant_id,
            $withdrawal->amount,
            SsbWalletEntry::SOURCE_WITHDRAWAL,
            (string) $withdrawal->getKey(),
            $description,
            ['withdrawal_id' => (string) $withdrawal->getKey()],
        );
    }

    /**
     * Returns a held withdrawal amount to the wallet, exactly once per withdrawal.
     */
    public function reverseWithdrawal(SsbWithdrawal $withdrawal, string $description): SsbWalletEntry
    {
        return $this->post(
            SsbWalletEntry::DIRECTION_CREDIT,
            (string) $withdrawal->tenant_id,
            $withdrawal->amount,
            SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL,
            (string) $withdrawal->getKey(),
            $description,
            ['withdrawal_id' => (string) $withdrawal->getKey()],
        );
    }

    public function balanceFor(string $tenantId): int
    {
        return (int) SsbWallet::query()->where('tenant_id', $tenantId)->value('balance_amount');
    }

    public function lockedWallet(string $tenantId): SsbWallet
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Wallet locking must run inside the caller transaction.');
        }

        try {
            SsbWallet::query()->firstOrCreate(['tenant_id' => $tenantId], ['balance_amount' => 0]);
        } catch (UniqueConstraintViolationException) {
            // Another transaction created the wallet first; the locked read below returns it.
        }

        return SsbWallet::query()->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function post(string $direction, string $tenantId, int $amount, string $sourceType, string $sourceId, string $description, array $meta): SsbWalletEntry
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Wallet posting must run inside the caller transaction.');
        }

        if ($amount < 1) {
            throw new LogicException('Wallet amount must be at least one Rupiah.');
        }

        $existing = SsbWalletEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('direction', $direction)
            ->first();

        if ($existing instanceof SsbWalletEntry) {
            return $existing;
        }

        $wallet = $this->lockedWallet($tenantId);
        $balance = $direction === SsbWalletEntry::DIRECTION_CREDIT
            ? $wallet->balance_amount + $amount
            : $wallet->balance_amount - $amount;

        if ($balance < 0) {
            throw new ApiException('INSUFFICIENT_WALLET_BALANCE', 'Saldo dompet tidak mencukupi.', 422);
        }

        $entry = SsbWalletEntry::query()->create([
            'ssb_wallet_id' => $wallet->getKey(),
            'tenant_id' => $wallet->tenant_id,
            'direction' => $direction,
            'amount' => $amount,
            'balance_after' => $balance,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'description' => $description,
            'meta' => $meta === [] ? null : $meta,
        ]);

        $wallet->forceFill(['balance_amount' => $balance])->save();

        return $entry;
    }
}
