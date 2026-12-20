<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

final class TenantTimezone
{
    public const DEFAULT = 'Asia/Jakarta';

    public static function forUser(?User $user): string
    {
        return self::forTenant($user?->tenant);
    }

    public static function forTenant(?Tenant $tenant): string
    {
        $timezone = $tenant?->settings?->timezone;

        return self::isValid($timezone) ? $timezone : self::DEFAULT;
    }

    public static function forTenantId(?string $tenantId): string
    {
        if (blank($tenantId)) {
            return self::DEFAULT;
        }

        $timezone = TenantSetting::query()
            ->where('tenant_id', $tenantId)
            ->value('timezone');

        return self::isValid(is_string($timezone) ? $timezone : null) ? (string) $timezone : self::DEFAULT;
    }

    public static function nowForUser(?User $user): Carbon
    {
        return Carbon::now(self::forUser($user));
    }

    public static function todayForUser(?User $user): Carbon
    {
        return self::nowForUser($user)->startOfDay();
    }

    public static function todayForTenant(?Tenant $tenant): Carbon
    {
        return Carbon::now(self::forTenant($tenant))->startOfDay();
    }

    /**
     * Build UTC bounds for a date range selected in the tenant timezone.
     *
     * @return array{from: Carbon|null, until: Carbon|null}
     */
    public static function utcBounds(?string $from, ?string $until, string $timezone): array
    {
        return [
            'from' => filled($from) ? Carbon::parse($from, $timezone)->startOfDay()->utc() : null,
            'until' => filled($until) ? Carbon::parse($until, $timezone)->endOfDay()->utc() : null,
        ];
    }

    /**
     * Express a stored (UTC) moment in the tenant timezone for display.
     */
    public static function local(?DateTimeInterface $moment, string $timezone = self::DEFAULT): ?CarbonImmutable
    {
        return $moment === null ? null : CarbonImmutable::instance($moment)->timezone($timezone);
    }

    /**
     * Read a wall-clock value typed in the tenant timezone and return the UTC moment to store.
     */
    public static function fromLocal(string $wallClock, string $timezone = self::DEFAULT): CarbonImmutable
    {
        return CarbonImmutable::parse($wallClock, $timezone)->utc();
    }

    private static function isValid(?string $timezone): bool
    {
        return filled($timezone) && in_array($timezone, timezone_identifiers_list(), true);
    }
}
