<?php

namespace App\Services;

use App\Models\SsbPayoutAccount;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Support\TenantTimezone;
use Carbon\CarbonInterface;
use RuntimeException;
use Throwable;

/**
 * Decides which SSBs are due and requests their withdrawals. The bank transfer itself stays with the Platform.
 */
final class SsbAutoWithdrawalService
{
    public const string SKIP_INACTIVE_TENANT = 'inactive_tenant';

    public const string SKIP_DISABLED = 'disabled';

    public const string SKIP_OPEN_REQUEST = 'open_request';

    public const string SKIP_NO_ACCOUNT = 'no_account';

    public const string SKIP_BELOW_MINIMUM = 'below_minimum';

    public const string SKIP_NOT_DUE = 'not_due';

    /** @var list<string> */
    public const array SKIP_REASONS = [
        self::SKIP_INACTIVE_TENANT,
        self::SKIP_DISABLED,
        self::SKIP_OPEN_REQUEST,
        self::SKIP_NO_ACCOUNT,
        self::SKIP_BELOW_MINIMUM,
        self::SKIP_NOT_DUE,
    ];

    public function __construct(private readonly SsbWithdrawalService $withdrawals) {}

    /**
     * Whether the current quarter of an hour is the configured one. Matching the quarter instead of the exact minute
     * keeps the daily run when the scheduler starts a little late.
     */
    public function isRunTime(): bool
    {
        $now = now(TenantTimezone::DEFAULT);

        return $now->setMinute($now->minute - $now->minute % SsbWithdrawalService::AUTO_TIME_STEP_MINUTES)->format('H:i') === $this->withdrawals->autoWithdrawalTime();
    }

    /**
     * Goes through every wallet holding money. One failing SSB is reported and never stops the others.
     *
     * @return array{scanned: int, created: int, errors: int, skipped: array<string, int>}
     */
    public function process(): array
    {
        $scanned = 0;
        $created = 0;
        $errors = 0;
        $skipped = array_fill_keys(self::SKIP_REASONS, 0);

        foreach (SsbWallet::query()->where('balance_amount', '>', 0)->lazyById() as $wallet) {
            $scanned++;

            try {
                $reason = $this->processWallet($wallet);
            } catch (Throwable $exception) {
                report(new RuntimeException("Penarikan otomatis gagal untuk SSB {$wallet->tenant_id}.", previous: $exception));
                $errors++;

                continue;
            }

            if ($reason === null) {
                $created++;
            } else {
                $skipped[$reason]++;
            }
        }

        return ['scanned' => $scanned, 'created' => $created, 'errors' => $errors, 'skipped' => $skipped];
    }

    /**
     * Why no withdrawal may be requested for this wallet right now, or null when it is due.
     */
    public function skipReason(SsbWallet $wallet): ?string
    {
        $tenantId = (string) $wallet->tenant_id;
        $tenant = Tenant::query()->find($tenantId);

        return match (true) {
            ! $tenant instanceof Tenant, $tenant->status !== 'active', $tenant->is_landing_only => self::SKIP_INACTIVE_TENANT,
            ! $this->withdrawals->autoWithdrawalEnabled($tenant) => self::SKIP_DISABLED,
            $this->withdrawals->hasOpenRequest($tenantId) => self::SKIP_OPEN_REQUEST,
            ! $this->withdrawals->defaultPayoutAccount($tenantId) instanceof SsbPayoutAccount => self::SKIP_NO_ACCOUNT,
            $wallet->balance_amount - $this->withdrawals->reserveAmount($tenantId) < max(1, $this->withdrawals->minimumAmount($tenantId)) => self::SKIP_BELOW_MINIMUM,
            ! $this->isDue($wallet, $this->withdrawals->autoWithdrawalIntervalDays($tenant)) => self::SKIP_NOT_DUE,
            default => null,
        };
    }

    /**
     * The unlocked check keeps the many wallets that are not due from being locked; the locked one is what counts.
     */
    private function processWallet(SsbWallet $wallet): ?string
    {
        $reason = $this->skipReason($wallet);

        if ($reason !== null) {
            return $reason;
        }

        $this->withdrawals->requestAutomatically((string) $wallet->tenant_id, function (SsbWallet $locked) use (&$reason): bool {
            $reason = $this->skipReason($locked);

            return $reason === null;
        });

        return $reason;
    }

    /**
     * Compares Jakarta calendar dates, not elapsed hours, so a run that starts a few seconds earlier than the last one still counts.
     */
    private function isDue(SsbWallet $wallet, int $intervalDays): bool
    {
        $dueOn = TenantTimezone::local($this->intervalStart($wallet))?->addDays($intervalDays)->toDateString();

        return $dueOn !== null && $dueOn <= now(TenantTimezone::DEFAULT)->toDateString();
    }

    /**
     * The last withdrawal, or the moment its money came back when it was refused, or the first money ever received.
     */
    private function intervalStart(SsbWallet $wallet): ?CarbonInterface
    {
        $last = SsbWithdrawal::query()
            ->where('tenant_id', $wallet->tenant_id)
            ->latest('created_at')
            ->latest('id')
            ->first();

        if (! $last instanceof SsbWithdrawal) {
            return SsbWalletEntry::query()
                ->where('ssb_wallet_id', $wallet->getKey())
                ->where('direction', SsbWalletEntry::DIRECTION_CREDIT)
                ->oldest('created_at')
                ->first()
                ?->created_at;
        }

        if (! in_array($last->status, [SsbWithdrawal::STATUS_REJECTED, SsbWithdrawal::STATUS_CANCELLED], true)) {
            return $last->created_at;
        }

        return SsbWalletEntry::query()
            ->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL)
            ->where('source_id', $last->getKey())
            ->first()
            ?->created_at ?? $last->created_at;
    }
}
