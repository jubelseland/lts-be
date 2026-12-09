<?php

use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;
use App\Services\PaymentFeeCalculator;
use Illuminate\Validation\ValidationException;

function calculateFee(
    int $principal,
    int $feeValue = 0,
    int $mdrBps = 70,
    int $payerShareBps = 10_000,
    PlatformFeeMode $mode = PlatformFeeMode::Fixed,
): array {
    return (new PaymentFeeCalculator)
        ->calculate($principal, $mode, $feeValue, $mdrBps, $payerShareBps)
        ->toArray();
}

function bruteForceGross(int $principal, int $platformFee, int $mdrBps, int $payerShareBps): int
{
    for ($gross = $principal; ; $gross++) {
        $mdr = intdiv($gross * $mdrBps + 5_000, 10_000);
        $required = intdiv(($platformFee + $mdr) * $payerShareBps + 9_999, 10_000);

        if ($gross - $principal >= $required) {
            return $gross;
        }
    }
}

it('splits a student bill 60:40 between student and SSB', function (): void {
    $result = calculateFee(principal: 150_000, feeValue: 2_000, mdrBps: 70, payerShareBps: 6_000);

    expect($result)->toMatchArray([
        'gross_amount' => 151_838,
        'platform_fee_amount' => 2_000,
        'mdr_amount' => 1_063,
        'payer_fee_amount' => 1_838,
        'receiver_burden_amount' => 1_225,
        'receiver_net_amount' => 148_775,
    ]);
});

it('splits a competition payment 70:30 between SSB and LTS without a platform fee', function (): void {
    $result = calculateFee(principal: 1_500_000, feeValue: 0, mdrBps: 70, payerShareBps: 7_000);

    expect($result)->toMatchArray([
        'gross_amount' => 1_507_387,
        'platform_fee_amount' => 0,
        'mdr_amount' => 10_552,
        'payer_fee_amount' => 7_387,
        'receiver_burden_amount' => 3_165,
        'receiver_net_amount' => 1_496_835,
    ]);
});

it('charges the payer nothing when the receiver bears everything', function (): void {
    $result = calculateFee(principal: 150_000, feeValue: 2_000, mdrBps: 70, payerShareBps: 0);

    expect($result['gross_amount'])->toBe(150_000)
        ->and($result['payer_fee_amount'])->toBe(0)
        ->and($result['mdr_amount'])->toBe(1_050)
        ->and($result['receiver_net_amount'])->toBe(146_950);
});

it('lets the payer bear the full cost so the receiver nets the principal', function (): void {
    $result = calculateFee(principal: 150_000, feeValue: 2_000, mdrBps: 70, payerShareBps: 10_000);

    expect($result['receiver_burden_amount'])->toBe(0)
        ->and($result['receiver_net_amount'])->toBe(150_000)
        ->and($result['gross_amount'] - $result['mdr_amount'] - $result['platform_fee_amount'])->toBe(150_000);
});

it('computes a percentage platform fee from the principal with half-up rounding', function (int $principal, int $bps, int $expectedFee): void {
    $result = calculateFee(principal: $principal, feeValue: $bps, mdrBps: 0, payerShareBps: 0, mode: PlatformFeeMode::Percentage);

    expect($result['platform_fee_amount'])->toBe($expectedFee);
})->with([
    'exact' => [150_000, 150, 2_250],
    'rounds down below half' => [1_050, 50, 5],
    'rounds up at half' => [1_100, 50, 6],
    'zero percent' => [150_000, 0, 0],
]);

it('treats a zero MDR rate as no MDR', function (): void {
    $result = calculateFee(principal: 100_000, feeValue: 1_000, mdrBps: 0, payerShareBps: 5_000);

    expect($result['mdr_amount'])->toBe(0)
        ->and($result['payer_fee_amount'])->toBe(500)
        ->and($result['receiver_net_amount'])->toBe(99_500);
});

it('matches a brute-force search and keeps every invariant for random inputs', function (): void {
    mt_srand(20261209);

    for ($case = 0; $case < 300; $case++) {
        $principal = mt_rand(1_000, 5_000_000);
        $mode = mt_rand(0, 1) === 0 ? PlatformFeeMode::Fixed : PlatformFeeMode::Percentage;
        $value = $mode === PlatformFeeMode::Fixed ? mt_rand(0, 20_000) : mt_rand(0, 300);
        $mdr = mt_rand(0, 150);
        $share = mt_rand(0, 100) * 100 + (mt_rand(0, 4) === 0 ? mt_rand(1, 99) : 0);
        $share = min($share, 10_000);

        $result = calculateFee($principal, $value, $mdr, $share, $mode);

        expect($result['gross_amount'])->toBe(bruteForceGross($principal, $result['platform_fee_amount'], $mdr, $share))
            ->and($result['gross_amount'])->toBe($result['mdr_amount'] + $result['platform_fee_amount'] + $result['receiver_net_amount'])
            ->and($result['payer_fee_amount'])->toBe($result['gross_amount'] - $principal)
            ->and($result['receiver_burden_amount'])->toBeGreaterThanOrEqual(0)
            ->and($result['payer_fee_amount'] + $result['receiver_burden_amount'])->toBe($result['mdr_amount'] + $result['platform_fee_amount'])
            ->and($result['receiver_net_amount'])->toBe($principal - $result['receiver_burden_amount']);
    }
});

it('calculates from a stored policy', function (): void {
    $policy = new PaymentFeePolicy([
        'platform_fee_mode' => PlatformFeeMode::Fixed,
        'platform_fee_fixed_amount' => 2_000,
        'platform_fee_basis_points' => 999,
        'estimated_mdr_basis_points' => 70,
        'payer_share_basis_points' => 6_000,
    ]);

    $result = (new PaymentFeeCalculator)->calculateForPolicy(150_000, $policy);

    expect($result->grossAmount)->toBe(151_838)
        ->and($result->platformFeeAmount)->toBe(2_000);
});

it('rejects invalid input', function (array $arguments, string $errorKey): void {
    expect(fn () => calculateFee(...$arguments))->toThrow(ValidationException::class);

    try {
        calculateFee(...$arguments);
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($errorKey);
    }
})->with([
    'zero principal' => [['principal' => 0], 'amount'],
    'principal above limit' => [['principal' => 10_000_000_001], 'amount'],
    'negative fixed fee' => [['principal' => 1_000, 'feeValue' => -1], 'platform_fee_fixed_amount'],
    'percentage fee above 100%' => [['principal' => 1_000, 'feeValue' => 10_001, 'mode' => PlatformFeeMode::Percentage], 'platform_fee_basis_points'],
    'MDR at 100%' => [['principal' => 1_000, 'mdrBps' => 10_000], 'estimated_mdr_basis_points'],
    'payer share above 100%' => [['principal' => 1_000, 'payerShareBps' => 10_001], 'payer_share_basis_points'],
    'receiver cannot cover fee' => [['principal' => 1_000, 'feeValue' => 5_000, 'payerShareBps' => 0], 'amount'],
]);
