<?php

namespace App\Models;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property PaymentFeePurpose $purpose
 * @property string|null $tenant_id
 * @property PlatformFeeMode $platform_fee_mode
 * @property int $platform_fee_fixed_amount
 * @property int $platform_fee_basis_points
 * @property int $estimated_mdr_basis_points
 * @property int $payer_share_basis_points
 * @property int $version
 */
class PaymentFeePolicy extends Model
{
    /** @use HasFactory<\Database\Factories\PaymentFeePolicyFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'purpose',
        'tenant_id',
        'platform_fee_mode',
        'platform_fee_fixed_amount',
        'platform_fee_basis_points',
        'estimated_mdr_basis_points',
        'payer_share_basis_points',
        'version',
        'updated_by_platform_user_id',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => 0,
        'platform_fee_basis_points' => 0,
        'estimated_mdr_basis_points' => 70,
        'payer_share_basis_points' => 10000,
        'version' => 1,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => PaymentFeePurpose::class,
            'platform_fee_mode' => PlatformFeeMode::class,
            'platform_fee_fixed_amount' => 'integer',
            'platform_fee_basis_points' => 'integer',
            'estimated_mdr_basis_points' => 'integer',
            'payer_share_basis_points' => 'integer',
            'version' => 'integer',
        ];
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }

    public function platformFeeConfiguredValue(): int
    {
        return $this->platform_fee_mode === PlatformFeeMode::Fixed
            ? $this->platform_fee_fixed_amount
            : $this->platform_fee_basis_points;
    }

    public function receiverShareBasisPoints(): int
    {
        return 10000 - $this->payer_share_basis_points;
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'updated_by_platform_user_id');
    }

    /** @return HasMany<PaymentFeePolicyHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(PaymentFeePolicyHistory::class);
    }
}
