<?php

namespace App\Support;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;

/**
 * Converts between a stored fee policy (basis points) and the plain-language form state (percent).
 */
class PaymentFeeFormState
{
    public const string PAYER_ALL = 'payer';

    public const string PAYER_SPLIT = 'split';

    public const string PAYER_NONE = 'receiver';

    public const string PAYER_CUSTOM = 'custom';

    /**
     * @return array<string, float|int|string>
     */
    public static function fromPolicy(PaymentFeePolicy $policy): array
    {
        return [
            'platform_fee_mode' => $policy->platform_fee_mode->value,
            'platform_fee_fixed_amount' => $policy->platform_fee_fixed_amount,
            'platform_fee_percent' => BasisPointFormatter::toPercent($policy->platform_fee_basis_points),
            'mdr_percent' => BasisPointFormatter::toPercent($policy->estimated_mdr_basis_points),
            'payer_mode' => static::payerModeFor($policy->payer_share_basis_points),
            'payer_percent' => BasisPointFormatter::toPercent($policy->payer_share_basis_points),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, int|string>
     */
    public static function toPolicyData(array $state): array
    {
        return [
            'platform_fee_mode' => static::mode($state['platform_fee_mode'] ?? null)->value,
            'platform_fee_fixed_amount' => static::wholeRupiah($state['platform_fee_fixed_amount'] ?? null),
            'platform_fee_basis_points' => BasisPointFormatter::fromPercent($state['platform_fee_percent'] ?? 0),
            'estimated_mdr_basis_points' => BasisPointFormatter::fromPercent($state['mdr_percent'] ?? 0),
            'payer_share_basis_points' => BasisPointFormatter::fromPercent($state['payer_percent'] ?? 0),
        ];
    }

    /**
     * Whole Rupiah from an input shown as "150.000": live form state still carries the dot separators.
     */
    public static function wholeRupiah(mixed $value): int
    {
        return (int) preg_replace('/\D/', '', (string) (is_float($value) ? (int) $value : $value));
    }

    public static function payerModeFor(int $payerShareBasisPoints): string
    {
        return match ($payerShareBasisPoints) {
            10_000 => self::PAYER_ALL,
            5_000 => self::PAYER_SPLIT,
            0 => self::PAYER_NONE,
            default => self::PAYER_CUSTOM,
        };
    }

    /**
     * Payer percentage implied by a preset, or null when the user types their own.
     */
    public static function presetPayerPercent(mixed $payerMode): ?int
    {
        return match ($payerMode) {
            self::PAYER_ALL => 100,
            self::PAYER_SPLIT => 50,
            self::PAYER_NONE => 0,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function payerModeOptions(PaymentFeePurpose $purpose): array
    {
        return [
            self::PAYER_ALL => $purpose->payerLabel() . ' menanggung semua',
            self::PAYER_SPLIT => 'Dibagi 50:50',
            self::PAYER_NONE => $purpose->receiverLabel() . ' menanggung semua',
            self::PAYER_CUSTOM => 'Atur persentase',
        ];
    }

    public static function mode(mixed $value): PlatformFeeMode
    {
        return $value instanceof PlatformFeeMode
            ? $value
            : (PlatformFeeMode::tryFrom((string) $value) ?? PlatformFeeMode::Fixed);
    }
}
