<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $payment_fee_policy_id
 * @property string|null $platform_user_id
 * @property string $action
 * @property int $version
 * @property array<string, mixed>|null $before
 * @property array<string, mixed> $after
 */
class PaymentFeePolicyHistory extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['payment_fee_policy_id', 'platform_user_id', 'action', 'version', 'before', 'after'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'before' => 'array',
            'after' => 'array',
        ];
    }

    /** @return BelongsTo<PaymentFeePolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(PaymentFeePolicy::class, 'payment_fee_policy_id');
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function platformUser(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class);
    }
}
