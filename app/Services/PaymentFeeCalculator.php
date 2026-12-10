<?php

namespace App\Services;

use App\DTOs\PaymentFeeBreakdown;
use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;
use Illuminate\Validation\ValidationException;

/**
 * Integer-Rupiah calculator that splits platform fee and QRIS MDR between payer and receiver.
 *
 * Let P = principal, A = platform fee, r = MDR rate, s = payer share. The payer pays
 * G = P + s * (A + MDR(G)), where MDR(G) = half-up(G * r). G is the smallest integer
 * satisfying that, so the payer fee is exactly ceil(s * (A + MDR)) and the rounding
 * remainder always falls on the receiver.
 */
final class PaymentFeeCalculator
{
    public const int BASIS_POINT_DENOMINATOR = 10_000;

    public const int MAX_MDR_BASIS_POINTS = 9_999;

    public const int MAX_AMOUNT = 10_000_000_000;

    private const int MAX_ADJUSTMENT_STEPS = 10;

    public function calculateForPolicy(int $principalAmount, PaymentFeePolicy $policy): PaymentFeeBreakdown
    {
        return $this->calculate(
            principalAmount: $principalAmount,
            platformFeeMode: $policy->platform_fee_mode,
            platformFeeConfiguredValue: $policy->platformFeeConfiguredValue(),
            mdrBasisPoints: $policy->estimated_mdr_basis_points,
            payerShareBasisPoints: $policy->payer_share_basis_points,
        );
    }

    public function calculate(
        int $principalAmount,
        PlatformFeeMode $platformFeeMode,
        int $platformFeeConfiguredValue,
        int $mdrBasisPoints,
        int $payerShareBasisPoints,
    ): PaymentFeeBreakdown {
        $this->assertValidInput($principalAmount, $platformFeeMode, $platformFeeConfiguredValue, $mdrBasisPoints, $payerShareBasisPoints);

        $platformFee = $platformFeeMode === PlatformFeeMode::Fixed
            ? $platformFeeConfiguredValue
            : $this->halfUpBasisPoints($principalAmount, $platformFeeConfiguredValue);

        $grossAmount = $this->minimumGrossAmount($principalAmount, $platformFee, $mdrBasisPoints, $payerShareBasisPoints);
        $mdrAmount = $this->halfUpBasisPoints($grossAmount, $mdrBasisPoints);
        $payerFee = $grossAmount - $principalAmount;
        $totalCost = $platformFee + $mdrAmount;
        $receiverBurden = $totalCost - $payerFee;
        $receiverNet = $grossAmount - $mdrAmount - $platformFee;

        if ($receiverNet < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran tidak mencukupi untuk menutup MDR dan biaya platform yang menjadi tanggungan penerima.',
            ]);
        }

        $this->assertInvariants($principalAmount, $grossAmount, $platformFee, $mdrAmount, $payerShareBasisPoints, $payerFee, $receiverBurden, $receiverNet);

        return new PaymentFeeBreakdown(
            principalAmount: $principalAmount,
            grossAmount: $grossAmount,
            platformFeeMode: $platformFeeMode,
            platformFeeConfiguredValue: $platformFeeConfiguredValue,
            platformFeeAmount: $platformFee,
            mdrBasisPoints: $mdrBasisPoints,
            mdrAmount: $mdrAmount,
            payerShareBasisPoints: $payerShareBasisPoints,
            payerFeeAmount: $payerFee,
            receiverBurdenAmount: $receiverBurden,
            receiverNetAmount: $receiverNet,
        );
    }

    private function minimumGrossAmount(int $principal, int $platformFee, int $mdrBasisPoints, int $payerShare): int
    {
        $denominator = self::BASIS_POINT_DENOMINATOR ** 2 - ($payerShare * $mdrBasisPoints);
        $numerator = ($principal * self::BASIS_POINT_DENOMINATOR + $payerShare * $platformFee) * self::BASIS_POINT_DENOMINATOR;
        $gross = intdiv($numerator + $denominator - 1, $denominator);

        for ($step = 0; $step < self::MAX_ADJUSTMENT_STEPS && ! $this->coversPayerShare($gross, $principal, $platformFee, $mdrBasisPoints, $payerShare); $step++) {
            $gross++;
        }

        for ($step = 0; $step < self::MAX_ADJUSTMENT_STEPS
            && $gross > $principal
            && $this->coversPayerShare($gross - 1, $principal, $platformFee, $mdrBasisPoints, $payerShare); $step++) {
            $gross--;
        }

        if (! $this->coversPayerShare($gross, $principal, $platformFee, $mdrBasisPoints, $payerShare)) {
            throw ValidationException::withMessages(['amount' => 'Perhitungan total pembayaran tidak konvergen.']);
        }

        return $gross;
    }

    private function coversPayerShare(int $gross, int $principal, int $platformFee, int $mdrBasisPoints, int $payerShare): bool
    {
        $mdr = $this->halfUpBasisPoints($gross, $mdrBasisPoints);

        return ($gross - $principal) >= $this->ceilBasisPoints($platformFee + $mdr, $payerShare);
    }

    private function halfUpBasisPoints(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + intdiv(self::BASIS_POINT_DENOMINATOR, 2), self::BASIS_POINT_DENOMINATOR);
    }

    private function ceilBasisPoints(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + self::BASIS_POINT_DENOMINATOR - 1, self::BASIS_POINT_DENOMINATOR);
    }

    private function assertValidInput(
        int $principal,
        PlatformFeeMode $mode,
        int $configuredValue,
        int $mdrBasisPoints,
        int $payerShare,
    ): void {
        if ($principal < 1 || $principal > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount' => 'Nominal pokok harus antara Rp1 dan Rp10.000.000.000.']);
        }

        if ($mode === PlatformFeeMode::Fixed && ($configuredValue < 0 || $configuredValue > self::MAX_AMOUNT)) {
            throw ValidationException::withMessages(['platform_fee_fixed_amount' => 'Biaya platform nominal tetap harus antara Rp0 dan Rp10.000.000.000.']);
        }

        if ($mode === PlatformFeeMode::Percentage && ($configuredValue < 0 || $configuredValue > self::BASIS_POINT_DENOMINATOR)) {
            throw ValidationException::withMessages(['platform_fee_basis_points' => 'Persentase biaya platform harus antara 0% dan 100%.']);
        }

        if ($mdrBasisPoints < 0 || $mdrBasisPoints > self::MAX_MDR_BASIS_POINTS) {
            throw ValidationException::withMessages(['estimated_mdr_basis_points' => 'Tarif MDR harus antara 0% dan 99,99%.']);
        }

        if ($payerShare < 0 || $payerShare > self::BASIS_POINT_DENOMINATOR) {
            throw ValidationException::withMessages(['payer_share_basis_points' => 'Porsi pembayar harus antara 0% dan 100%.']);
        }
    }

    private function assertInvariants(
        int $principal,
        int $gross,
        int $platformFee,
        int $mdr,
        int $payerShare,
        int $payerFee,
        int $receiverBurden,
        int $receiverNet,
    ): void {
        $valid = $gross >= $principal
            && $payerFee === $this->ceilBasisPoints($platformFee + $mdr, $payerShare)
            && $receiverBurden >= 0
            && $gross === ($mdr + $platformFee + $receiverNet)
            && $receiverNet === ($principal - $receiverBurden);

        if (! $valid) {
            throw ValidationException::withMessages(['calculation' => 'Hasil perhitungan biaya tidak memenuhi invarian akuntansi.']);
        }
    }
}
