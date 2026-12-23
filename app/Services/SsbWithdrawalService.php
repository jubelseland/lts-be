<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SsbPayoutAccount;
use App\Models\SsbWallet;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class SsbWithdrawalService
{
    public const int DEFAULT_MINIMUM_AMOUNT = 10_000;

    public const int DEFAULT_RESERVE_AMOUNT = 0;

    public const int DEFAULT_AUTO_INTERVAL_DAYS = 7;

    public const int MAX_AUTO_INTERVAL_DAYS = 365;

    public const string DEFAULT_AUTO_TIME = '03:00';

    /** The scheduler checks the clock this often, so only times on this step can be chosen. */
    public const int AUTO_TIME_STEP_MINUTES = 15;

    public function __construct(
        private readonly SsbWalletLedger $wallets,
        private readonly NotificationService $notifications,
        private readonly PlatformWorkflowNotificationService $platformNotifications,
    ) {}

    public function canManage(User $user): bool
    {
        return $user->is_active
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('finance_payment.record'));
    }

    /**
     * Minimum for one SSB: its own setting, else the platform-wide setting, else the configured default.
     */
    public function minimumAmount(?string $tenantId = null): int
    {
        return max($this->resolvedSetting('min_withdrawal_amount', $tenantId, self::DEFAULT_MINIMUM_AMOUNT), 1);
    }

    public function globalMinimumAmount(): int
    {
        return $this->minimumAmount();
    }

    /**
     * Part of the wallet balance that stays in the wallet (saldo mengendap).
     */
    public function reserveAmount(?string $tenantId = null): int
    {
        return max($this->resolvedSetting('reserve_amount', $tenantId, self::DEFAULT_RESERVE_AMOUNT), 0);
    }

    public function globalReserveAmount(): int
    {
        return $this->reserveAmount();
    }

    /**
     * Saves the platform-wide withdrawal rules edited from the payment configuration page.
     */
    public function updateGlobalRules(int $minimumAmount, int $reserveAmount): void
    {
        PlatformSetting::query()->whereKey(1)->update([
            'min_withdrawal_amount' => $minimumAmount,
            'reserve_amount' => $reserveAmount,
        ]);
    }

    /**
     * Saves one SSB's own withdrawal rules; null falls back to the global value.
     */
    public function updateTenantRules(Tenant $tenant, ?int $minimumAmount, ?int $reserveAmount): void
    {
        $tenant->forceFill([
            'min_withdrawal_amount' => $minimumAmount,
            'reserve_amount' => $reserveAmount,
        ])->save();
    }

    public function hasTenantRules(Tenant $tenant): bool
    {
        return $tenant->min_withdrawal_amount !== null
            || $tenant->reserve_amount !== null
            || $tenant->auto_withdrawal_enabled !== null
            || $tenant->auto_withdrawal_interval_days !== null;
    }

    /**
     * Whether the system requests withdrawals by itself: the setting of the SSB, else the platform-wide one, else off.
     */
    public function autoWithdrawalEnabled(?Tenant $tenant = null): bool
    {
        return $tenant?->auto_withdrawal_enabled ?? PlatformSetting::current()?->auto_withdrawal_enabled ?? false;
    }

    /**
     * Calendar days between two automatic withdrawals, resolved like autoWithdrawalEnabled().
     */
    public function autoWithdrawalIntervalDays(?Tenant $tenant = null): int
    {
        return max($tenant?->auto_withdrawal_interval_days
            ?? PlatformSetting::current()?->auto_withdrawal_interval_days
            ?? self::DEFAULT_AUTO_INTERVAL_DAYS, 1);
    }

    /**
     * The daily run time in Western Indonesia Time (HH:MM), the same for every SSB.
     */
    public function autoWithdrawalTime(): string
    {
        return PlatformSetting::current()?->auto_withdrawal_time ?? self::DEFAULT_AUTO_TIME;
    }

    /**
     * Saves the global automatic withdrawal rules; the run time stays as it is when none is given.
     */
    public function updateGlobalAutoRules(bool $enabled, int $intervalDays, ?string $time = null): void
    {
        PlatformSetting::query()->whereKey(1)->update([
            'auto_withdrawal_enabled' => $enabled,
            'auto_withdrawal_interval_days' => $intervalDays,
            ...($time === null ? [] : ['auto_withdrawal_time' => $time]),
        ]);
    }

    /**
     * Saves one SSB's own automatic withdrawal rules; null falls back to the global value.
     */
    public function updateTenantAutoRules(Tenant $tenant, ?bool $enabled, ?int $intervalDays): void
    {
        $tenant->forceFill([
            'auto_withdrawal_enabled' => $enabled,
            'auto_withdrawal_interval_days' => $intervalDays,
        ])->save();
    }

    /**
     * Balance that may be withdrawn: the wallet balance minus the reserve.
     */
    public function withdrawableAmount(string $tenantId): int
    {
        return max(0, $this->wallets->balanceFor($tenantId) - $this->reserveAmount($tenantId));
    }

    /**
     * @param  'min_withdrawal_amount'|'reserve_amount'  $column
     * @return 'tenant'|'platform'|'default'
     */
    public function settingSource(string $column, ?string $tenantId): string
    {
        return match (true) {
            $tenantId !== null && Tenant::query()->whereKey($tenantId)->value($column) !== null => 'tenant',
            PlatformSetting::current()?->getAttribute($column) !== null => 'platform',
            default => 'default',
        };
    }

    /**
     * @return 'tenant'|'platform'|'default'
     */
    public function minimumSource(?string $tenantId): string
    {
        return $this->settingSource('min_withdrawal_amount', $tenantId);
    }

    private function resolvedSetting(string $column, ?string $tenantId, int $default): int
    {
        $tenantValue = $tenantId === null ? null : Tenant::query()->whereKey($tenantId)->value($column);

        return (int) ($tenantValue ?? PlatformSetting::current()?->getAttribute($column) ?? $default);
    }

    public function hasOpenRequest(string $tenantId): bool
    {
        return SsbWithdrawal::query()
            ->where('tenant_id', $tenantId)
            ->where('status', SsbWithdrawal::STATUS_REQUESTED)
            ->exists();
    }

    /**
     * @return Collection<int, SsbPayoutAccount>
     */
    public function payoutAccountsFor(string $tenantId): Collection
    {
        return SsbPayoutAccount::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_default')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function defaultPayoutAccount(string $tenantId): ?SsbPayoutAccount
    {
        return $this->payoutAccountsFor($tenantId)->first();
    }

    /**
     * @param  array{bank_name: string, account_number: string, account_holder_name: string}  $data
     */
    public function createPayoutAccount(User $user, array $data, bool $makeDefault = false): SsbPayoutAccount
    {
        $this->authorize($user);
        $tenantId = (string) $user->tenant_id;

        return DB::transaction(function () use ($user, $data, $makeDefault, $tenantId): SsbPayoutAccount {
            $this->wallets->lockedWallet($tenantId);
            $attributes = $this->normalizedAccountData($data);
            $this->assertNotDuplicate($tenantId, $attributes['bank_name'], $attributes['account_number']);

            $isDefault = $makeDefault || ! SsbPayoutAccount::query()->where('tenant_id', $tenantId)->exists();

            if ($isDefault) {
                $this->clearDefault($tenantId);
            }

            return SsbPayoutAccount::query()->create([
                ...$attributes,
                'tenant_id' => $tenantId,
                'is_default' => $isDefault,
                'updated_by_user_id' => $user->getKey(),
            ]);
        });
    }

    /**
     * @param  array{bank_name: string, account_number: string, account_holder_name: string}  $data
     */
    public function updatePayoutAccount(User $user, SsbPayoutAccount $account, array $data, ?bool $makeDefault = null): SsbPayoutAccount
    {
        $this->authorize($user);
        $tenantId = (string) $user->tenant_id;

        return DB::transaction(function () use ($user, $account, $data, $makeDefault, $tenantId): SsbPayoutAccount {
            $this->wallets->lockedWallet($tenantId);
            $locked = $this->ownedAccount($tenantId, $account);
            $attributes = $this->normalizedAccountData($data);
            $this->assertNotDuplicate($tenantId, $attributes['bank_name'], $attributes['account_number'], $locked);

            if ($makeDefault === true && ! $locked->is_default) {
                $this->clearDefault($tenantId);
                $attributes['is_default'] = true;
            }

            $locked->forceFill([...$attributes, 'updated_by_user_id' => $user->getKey()])->save();

            return $locked;
        });
    }

    public function setDefaultPayoutAccount(User $user, SsbPayoutAccount $account): SsbPayoutAccount
    {
        $this->authorize($user);
        $tenantId = (string) $user->tenant_id;

        return DB::transaction(function () use ($user, $account, $tenantId): SsbPayoutAccount {
            $this->wallets->lockedWallet($tenantId);
            $locked = $this->ownedAccount($tenantId, $account);

            if (! $locked->is_default) {
                $this->clearDefault($tenantId);
                $locked->forceFill(['is_default' => true, 'updated_by_user_id' => $user->getKey()])->save();
            }

            return $locked;
        });
    }

    /**
     * Withdrawals keep their own copy of the bank details, so removing an account never alters past or waiting transfers.
     */
    public function deletePayoutAccount(User $user, SsbPayoutAccount $account): void
    {
        $this->authorize($user);
        $tenantId = (string) $user->tenant_id;

        DB::transaction(function () use ($account, $tenantId): void {
            $this->wallets->lockedWallet($tenantId);
            $locked = $this->ownedAccount($tenantId, $account);
            $wasDefault = $locked->is_default;
            $locked->delete();

            if ($wasDefault) {
                SsbPayoutAccount::query()
                    ->where('tenant_id', $tenantId)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->first()
                    ?->forceFill(['is_default' => true])
                    ->save();
            }
        });
    }

    public function request(User $user, int $amount, ?string $payoutAccountId = null): SsbWithdrawal
    {
        $this->authorize($user);
        $tenantId = (string) $user->tenant_id;

        $withdrawal = DB::transaction(function () use ($user, $amount, $tenantId, $payoutAccountId): SsbWithdrawal {
            $wallet = $this->wallets->lockedWallet($tenantId);
            $account = $payoutAccountId === null
                ? $this->defaultPayoutAccount($tenantId)
                : SsbPayoutAccount::query()->where('tenant_id', $tenantId)->whereKey($payoutAccountId)->first();

            return $this->createWithdrawal($wallet, $amount, $account, SsbWithdrawal::SOURCE_MANUAL, $user);
        });

        $this->platformNotifications->withdrawalRequested((string) $withdrawal->getKey());

        return $withdrawal;
    }

    /**
     * Lets the system request everything above the reserve for one SSB.
     *
     * The wallet is locked first and $isEligible then decides on that locked state, so a payment, a manual request or
     * a second run arriving at the same time cannot lead to a wrong amount or two requests. Returns null when it says no.
     *
     * @param  Closure(SsbWallet): bool  $isEligible
     */
    public function requestAutomatically(string $tenantId, Closure $isEligible): ?SsbWithdrawal
    {
        $withdrawal = DB::transaction(function () use ($tenantId, $isEligible): ?SsbWithdrawal {
            $wallet = $this->wallets->lockedWallet($tenantId);

            if (! $isEligible($wallet)) {
                return null;
            }

            return $this->createWithdrawal(
                $wallet,
                $wallet->balance_amount - $this->reserveAmount($tenantId),
                $this->defaultPayoutAccount($tenantId),
                SsbWithdrawal::SOURCE_AUTO,
            );
        });

        if ($withdrawal instanceof SsbWithdrawal) {
            $this->announceAutomaticRequest($withdrawal);
        }

        return $withdrawal;
    }

    public function cancel(User $user, SsbWithdrawal $withdrawal): SsbWithdrawal
    {
        $this->authorize($user);

        $cancelled = DB::transaction(function () use ($user, $withdrawal): SsbWithdrawal {
            $this->wallets->lockedWallet((string) $user->tenant_id);
            $locked = SsbWithdrawal::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($withdrawal->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof SsbWithdrawal) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Penarikan tidak ditemukan.', 404);
            }

            $this->assertRequested($locked);
            $locked->forceFill(['status' => SsbWithdrawal::STATUS_CANCELLED])->save();
            $this->wallets->reverseWithdrawal($locked, 'Pembatalan penarikan dana');

            return $locked;
        });

        $this->platformNotifications->withdrawalCancelled((string) $cancelled->getKey());

        return $cancelled;
    }

    public function markPaid(PlatformUser $reviewer, SsbWithdrawal $withdrawal, UploadedFile $proof, ?string $notes = null): SsbWithdrawal
    {
        $this->assertReviewer($reviewer);

        $notes = trim((string) $notes);

        if (mb_strlen($notes) > 1000) {
            throw new ApiException('TRANSFER_NOTES_TOO_LONG', 'Catatan maksimal 1000 karakter.', 422);
        }

        if (! in_array($proof->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || ! $proof->isValid()
            || (int) $proof->getSize() < 1 || (int) $proof->getSize() > ImageStorage::MAX_SIZE_KB * 1024) {
            throw new ApiException('TRANSFER_PROOF_INVALID', 'Bukti transfer harus berupa foto JPEG, PNG, atau WebP maksimal ' . ImageStorage::MAX_SIZE_KB / 1024 . ' MB.', 422);
        }

        $storedPath = null;
        $disk = Storage::disk('s3');

        try {
            $paid = DB::transaction(function () use ($reviewer, $withdrawal, $proof, $notes, $disk, &$storedPath): SsbWithdrawal {
                $locked = SsbWithdrawal::query()->whereKey($withdrawal->getKey())->lockForUpdate()->firstOrFail();
                $this->assertRequested($locked);

                $storedPath = ImageStorage::storeWithVisibility($proof, 'ssb-withdrawal-proofs/' . $locked->tenant_id . '/' . $locked->getKey(), 'private');

                if (blank($storedPath) || ! $disk->exists($storedPath)) {
                    throw new ApiException('PROOF_STORAGE_FAILED', 'Bukti transfer gagal disimpan. Silakan coba lagi.', 503);
                }

                $locked->forceFill([
                    'status' => SsbWithdrawal::STATUS_PAID,
                    'reviewed_by_platform_user_id' => $reviewer->getKey(),
                    'reviewed_at' => now(),
                    'paid_at' => now(),
                    'notes' => $notes === '' ? null : $notes,
                    'transfer_proof_path' => $storedPath,
                    'transfer_proof_original_name' => mb_substr($proof->getClientOriginalName(), 0, 255),
                    'transfer_proof_mime_type' => 'image/webp',
                    'transfer_proof_file_size' => $disk->size($storedPath),
                ])->save();

                return $locked;
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== '') {
                $disk->delete($storedPath);
            }

            throw $exception;
        }

        $this->notifyTenant(
            $paid,
            ['id' => 'Penarikan dana ditransfer', 'en' => 'Withdrawal transferred'],
            ['id' => 'Penarikan ' . RupiahFormatter::format($paid->amount) . ' telah ditransfer ke ' . $paid->bank_name . ' ' . $paid->maskedAccountNumber() . '.', 'en' => 'The withdrawal of ' . RupiahFormatter::format($paid->amount) . ' has been transferred to ' . $paid->bank_name . ' ' . $paid->maskedAccountNumber() . '.'],
        );

        return $paid;
    }

    public function reject(PlatformUser $reviewer, SsbWithdrawal $withdrawal, string $reason): SsbWithdrawal
    {
        $this->assertReviewer($reviewer);
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new ApiException('REJECTION_REASON_REQUIRED', 'Alasan penolakan wajib diisi (maksimal 1000 karakter).', 422);
        }

        $rejected = DB::transaction(function () use ($reviewer, $withdrawal, $reason): SsbWithdrawal {
            $this->wallets->lockedWallet((string) $withdrawal->tenant_id);
            $locked = SsbWithdrawal::query()->whereKey($withdrawal->getKey())->lockForUpdate()->firstOrFail();
            $this->assertRequested($locked);

            $locked->forceFill([
                'status' => SsbWithdrawal::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'reviewed_by_platform_user_id' => $reviewer->getKey(),
                'reviewed_at' => now(),
            ])->save();
            $this->wallets->reverseWithdrawal($locked, 'Penarikan dana ditolak, saldo dikembalikan');

            return $locked;
        });

        $this->notifyTenant(
            $rejected,
            ['id' => 'Penarikan dana ditolak', 'en' => 'Withdrawal rejected'],
            ['id' => 'Penarikan ' . RupiahFormatter::format($rejected->amount) . ' ditolak: ' . $reason . ' Saldo dikembalikan ke dompet.', 'en' => 'The withdrawal of ' . RupiahFormatter::format($rejected->amount) . ' was rejected: ' . $reason . ' The balance was returned to the wallet.'],
        );

        return $rejected;
    }

    /**
     * Validates and records a withdrawal, then holds its amount. Runs inside the caller transaction with the wallet locked.
     */
    private function createWithdrawal(SsbWallet $wallet, int $amount, ?SsbPayoutAccount $account, string $source, ?User $requester = null): SsbWithdrawal
    {
        $tenantId = (string) $wallet->tenant_id;

        if (! $account instanceof SsbPayoutAccount) {
            throw new ApiException('PAYOUT_ACCOUNT_REQUIRED', 'Lengkapi rekening pencairan sebelum mengajukan penarikan.', 422);
        }

        if ($this->hasOpenRequest($tenantId)) {
            throw new ApiException('WITHDRAWAL_ALREADY_REQUESTED', 'Masih ada penarikan yang menunggu proses. Tunggu hingga selesai atau batalkan terlebih dahulu.', 409);
        }

        if ($amount < $this->minimumAmount($tenantId)) {
            throw new ApiException('WITHDRAWAL_BELOW_MINIMUM', 'Penarikan minimal ' . RupiahFormatter::format($this->minimumAmount($tenantId)) . '.', 422);
        }

        if ($amount > $wallet->balance_amount) {
            throw new ApiException('INSUFFICIENT_WALLET_BALANCE', 'Saldo dompet tidak mencukupi.', 422);
        }

        $reserve = $this->reserveAmount($tenantId);

        if ($amount > $wallet->balance_amount - $reserve) {
            throw new ApiException(
                'WITHDRAWAL_EXCEEDS_WITHDRAWABLE',
                'Nominal melebihi saldo yang dapat ditarik (' . RupiahFormatter::format(max(0, $wallet->balance_amount - $reserve)) . '). Saldo mengendap ' . RupiahFormatter::format($reserve) . ' tetap berada di dompet.',
                422,
            );
        }

        $withdrawal = SsbWithdrawal::query()->create([
            'tenant_id' => $tenantId,
            'ssb_wallet_id' => $wallet->getKey(),
            'amount' => $amount,
            'status' => SsbWithdrawal::STATUS_REQUESTED,
            'source' => $source,
            'bank_name' => $account->bank_name,
            'account_number' => $account->account_number,
            'account_holder_name' => $account->account_holder_name,
            'requested_by_user_id' => $requester?->getKey(),
        ]);

        $this->wallets->debitWithdrawal($withdrawal, ($source === SsbWithdrawal::SOURCE_AUTO ? 'Penarikan otomatis ke ' : 'Penarikan dana ke ') . $account->bank_name . ' ' . $account->maskedAccountNumber());

        return $withdrawal;
    }

    /**
     * The withdrawal is already saved, so a failing notification is only reported and never undoes it.
     */
    private function announceAutomaticRequest(SsbWithdrawal $withdrawal): void
    {
        $amount = RupiahFormatter::format($withdrawal->amount);
        $destination = $withdrawal->bank_name . ' ' . $withdrawal->maskedAccountNumber();

        rescue(fn () => $this->platformNotifications->withdrawalRequested((string) $withdrawal->getKey()));
        rescue(fn () => $this->notifyTenant(
            $withdrawal,
            ['id' => 'Penarikan otomatis diajukan', 'en' => 'Automatic withdrawal requested'],
            ['id' => 'Sistem mengajukan penarikan otomatis ' . $amount . ' ke ' . $destination . '. Platform akan memproses transfernya.', 'en' => 'The system automatically requested a withdrawal of ' . $amount . ' to ' . $destination . '. The Platform will process the transfer.'],
        ));
    }

    /**
     * @param  array{bank_name: string, account_number: string, account_holder_name: string}  $data
     * @return array{bank_name: string, account_number: string, account_holder_name: string}
     */
    private function normalizedAccountData(array $data): array
    {
        return [
            'bank_name' => trim($data['bank_name']),
            'account_number' => preg_replace('/\s+/', '', $data['account_number']) ?? $data['account_number'],
            'account_holder_name' => trim($data['account_holder_name']),
        ];
    }

    private function assertNotDuplicate(string $tenantId, string $bankName, string $accountNumber, ?SsbPayoutAccount $except = null): void
    {
        $exists = SsbPayoutAccount::query()
            ->where('tenant_id', $tenantId)
            ->where('bank_name', $bankName)
            ->where('account_number', $accountNumber)
            ->when($except instanceof SsbPayoutAccount, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();

        if ($exists) {
            throw new ApiException('PAYOUT_ACCOUNT_DUPLICATE', 'Rekening ini sudah terdaftar.', 422);
        }
    }

    private function clearDefault(string $tenantId): void
    {
        SsbPayoutAccount::query()->where('tenant_id', $tenantId)->where('is_default', true)->update(['is_default' => false]);
    }

    private function ownedAccount(string $tenantId, SsbPayoutAccount $account): SsbPayoutAccount
    {
        $owned = SsbPayoutAccount::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($account->getKey())
            ->lockForUpdate()
            ->first();

        if (! $owned instanceof SsbPayoutAccount) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Rekening pencairan tidak ditemukan.', 404);
        }

        return $owned;
    }

    private function authorize(User $user): void
    {
        if (! $this->canManage($user)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola penarikan dana.', 403);
        }
    }

    private function assertReviewer(PlatformUser $reviewer): void
    {
        if (! $reviewer->is_active) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Akun platform tidak aktif.', 403);
        }
    }

    private function assertRequested(SsbWithdrawal $withdrawal): void
    {
        if (! $withdrawal->isRequested()) {
            throw new ApiException('WITHDRAWAL_ALREADY_PROCESSED', 'Penarikan ini sudah diproses sebelumnya.', 409);
        }
    }

    /**
     * @param  array<string, string>  $title
     * @param  array<string, string>  $message
     */
    private function notifyTenant(SsbWithdrawal $withdrawal, array $title, array $message): void
    {
        $this->notifications->createForUsers(
            $this->notifications->financePaymentReviewers((string) $withdrawal->tenant_id),
            'ssb_withdrawal_' . $withdrawal->status,
            $title,
            $message,
            ['withdrawal_id' => (string) $withdrawal->getKey(), 'status' => $withdrawal->status, 'amount' => RupiahFormatter::format($withdrawal->amount)],
            $withdrawal,
        );
    }
}
