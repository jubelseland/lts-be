<?php

namespace App\Services;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;
use App\Models\PaymentFeePolicyHistory;
use App\Models\PlatformUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentFeePolicyService
{
    /** @var list<string> */
    private const array CONFIGURABLE_FIELDS = [
        'platform_fee_mode',
        'platform_fee_fixed_amount',
        'platform_fee_basis_points',
        'estimated_mdr_basis_points',
        'payer_share_basis_points',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTenantOverride(string $tenantId, array $data, PlatformUser $actor): PaymentFeePolicy
    {
        $purpose = PaymentFeePurpose::StudentBill;

        if (! Tenant::query()->whereKey($tenantId)->exists()) {
            throw ValidationException::withMessages(['tenant_id' => 'SSB tidak ditemukan.']);
        }

        return DB::transaction(function () use ($tenantId, $data, $actor, $purpose): PaymentFeePolicy {
            $exists = PaymentFeePolicy::query()
                ->where('purpose', $purpose->value)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['tenant_id' => 'SSB ini sudah memiliki kebijakan khusus.']);
            }

            $global = app(PaymentFeePolicyResolver::class)->resolve($purpose);
            $validated = $this->validated([...$global->only(self::CONFIGURABLE_FIELDS), ...$data]);

            $policy = new PaymentFeePolicy([
                ...$validated,
                'purpose' => $purpose,
                'tenant_id' => $tenantId,
                'version' => 1,
                'updated_by_platform_user_id' => $actor->getKey(),
            ]);
            $policy->save();

            $this->recordHistory($policy, $actor, 'created', null);

            return $policy->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PaymentFeePolicy $policy, array $data, PlatformUser $actor): PaymentFeePolicy
    {
        return DB::transaction(function () use ($policy, $data, $actor): PaymentFeePolicy {
            $locked = PaymentFeePolicy::query()->lockForUpdate()->findOrFail($policy->getKey());
            $before = $this->snapshot($locked);
            $validated = $this->validated([...$locked->only(self::CONFIGURABLE_FIELDS), ...$data]);

            $locked->fill($validated);

            if ($this->snapshot($locked) === $before) {
                return $locked;
            }

            $locked->version = $locked->version + 1;
            $locked->updated_by_platform_user_id = $actor->getKey();
            $locked->save();

            $this->recordHistory($locked, $actor, 'updated', $before);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateGlobal(PaymentFeePurpose $purpose, array $data, PlatformUser $actor): PaymentFeePolicy
    {
        $policy = PaymentFeePolicy::query()
            ->where('purpose', $purpose->value)
            ->whereNull('tenant_id')
            ->first();

        if (! $policy instanceof PaymentFeePolicy) {
            $policy = new PaymentFeePolicy(['purpose' => $purpose, 'version' => 1]);
            $policy->save();
        }

        return DB::transaction(function () use ($policy, $data, $actor, $purpose): PaymentFeePolicy {
            $policy = $this->update($policy, $data, $actor);

            // Also on an unchanged save, so a bill left behind by an earlier change catches up.
            if ($purpose === PaymentFeePurpose::Subscription) {
                app(SubscriptionInvoiceService::class)->repriceOpen();
            }

            return $policy;
        });
    }

    /**
     * Count active SSBs by who bears the QRIS and platform fees on student bills.
     *
     * @return array{payer: int, receiver: int, shared: int, total: int}
     */
    public function studentBillBurdenDistribution(): array
    {
        $globalShare = app(PaymentFeePolicyResolver::class)->resolve(PaymentFeePurpose::StudentBill)->payer_share_basis_points;
        $distribution = ['payer' => 0, 'receiver' => 0, 'shared' => 0, 'total' => 0];

        Tenant::query()
            ->where('status', 'active')
            ->with('studentBillFeePolicy:id,tenant_id,payer_share_basis_points')
            ->select(['id'])
            ->each(function (Tenant $tenant) use ($globalShare, &$distribution): void {
                $share = $tenant->studentBillFeePolicy?->payer_share_basis_points ?? $globalShare;

                $distribution[match (true) {
                    $share >= 10_000 => 'payer',
                    $share <= 0 => 'receiver',
                    default => 'shared',
                }]++;
                $distribution['total']++;
            });

        return $distribution;
    }

    public function deleteTenantOverride(PaymentFeePolicy $policy): void
    {
        if ($policy->isGlobal()) {
            throw ValidationException::withMessages(['policy' => 'Kebijakan global tidak dapat dihapus.']);
        }

        $policy->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data): array
    {
        return Validator::make($data, [
            'platform_fee_mode' => ['required', Rule::enum(PlatformFeeMode::class)],
            'platform_fee_fixed_amount' => ['required', 'integer', 'min:0', 'max:' . PaymentFeeCalculator::MAX_AMOUNT],
            'platform_fee_basis_points' => ['required', 'integer', 'min:0', 'max:' . PaymentFeeCalculator::BASIS_POINT_DENOMINATOR],
            'estimated_mdr_basis_points' => ['required', 'integer', 'min:0', 'max:' . PaymentFeeCalculator::MAX_MDR_BASIS_POINTS],
            'payer_share_basis_points' => ['required', 'integer', 'min:0', 'max:' . PaymentFeeCalculator::BASIS_POINT_DENOMINATOR],
        ], [], [
            'platform_fee_mode' => 'jenis biaya platform',
            'platform_fee_fixed_amount' => 'biaya platform nominal',
            'platform_fee_basis_points' => 'biaya platform persentase',
            'estimated_mdr_basis_points' => 'tarif MDR',
            'payer_share_basis_points' => 'porsi pembayar',
        ])->validate();
    }

    /** @return array<string, int|string> */
    private function snapshot(PaymentFeePolicy $policy): array
    {
        return [
            'platform_fee_mode' => $policy->platform_fee_mode->value,
            'platform_fee_fixed_amount' => $policy->platform_fee_fixed_amount,
            'platform_fee_basis_points' => $policy->platform_fee_basis_points,
            'estimated_mdr_basis_points' => $policy->estimated_mdr_basis_points,
            'payer_share_basis_points' => $policy->payer_share_basis_points,
        ];
    }

    /**
     * @param  array<string, int|string>|null  $before
     */
    private function recordHistory(PaymentFeePolicy $policy, PlatformUser $actor, string $action, ?array $before): void
    {
        PaymentFeePolicyHistory::query()->create([
            'payment_fee_policy_id' => $policy->getKey(),
            'platform_user_id' => $actor->getKey(),
            'action' => $action,
            'version' => $policy->version,
            'before' => $before,
            'after' => $this->snapshot($policy),
        ]);
    }
}
