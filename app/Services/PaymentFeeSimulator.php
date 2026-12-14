<?php

namespace App\Services;

use App\DTOs\PaymentFeeBreakdown;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Support\PaymentFeeFormState;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class PaymentFeeSimulator
{
    public function __construct(private readonly PaymentFeeCalculator $calculator) {}

    /**
     * @param  array<string, mixed>|null  $state  Form state as produced by {@see PaymentFeeFormState}: percentage fields are percents.
     */
    public function simulate(PaymentFeePurpose $purpose, ?array $state, mixed $principalAmount = null): HtmlString
    {
        $state ??= [];
        $data = PaymentFeeFormState::toPolicyData($state);
        $mode = PaymentFeeFormState::mode($data['platform_fee_mode']);
        $breakdown = null;
        $error = null;

        try {
            $breakdown = $this->calculator->calculate(
                principalAmount: PaymentFeeFormState::wholeRupiah($principalAmount) ?: $purpose->sampleAmount(),
                platformFeeMode: $mode,
                platformFeeConfiguredValue: $mode === PlatformFeeMode::Fixed
                    ? (int) $data['platform_fee_fixed_amount']
                    : (int) $data['platform_fee_basis_points'],
                mdrBasisPoints: (int) $data['estimated_mdr_basis_points'],
                payerShareBasisPoints: (int) $data['payer_share_basis_points'],
            );
        } catch (ValidationException $exception) {
            $error = (string) collect($exception->errors())->flatten()->first();
        }

        $view = view('filament.platform.payment-fee-simulation', [
            'breakdown' => $breakdown instanceof PaymentFeeBreakdown ? $breakdown : null,
            'error' => $error,
            'payerLabel' => $purpose->payerLabel(),
            'receiverLabel' => $purpose->receiverLabel(),
            'showPlatformFee' => $purpose !== PaymentFeePurpose::Subscription,
        ]);

        return new HtmlString($view instanceof View ? $view->render() : '');
    }
}
