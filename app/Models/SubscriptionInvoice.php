<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use Carbon\CarbonImmutable;
use Database\Factories\SubscriptionInvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One bill of an SSB subscription. Plan, price and MDR are copies taken when it was issued, so later
 * plan or fee changes never rewrite history.
 *
 * @property string $id
 * @property string $number
 * @property string $tenant_id
 * @property string $subscription_id
 * @property string $plan_id
 * @property SubscriptionInvoiceType $type
 * @property SubscriptionInvoiceStatus $status
 * @property string $plan_name
 * @property list<string> $plan_features
 * @property BillingCycle $billing_cycle
 * @property int $month_count
 * @property int $price_amount
 * @property int $mdr_basis_points
 * @property int $payer_share_basis_points
 * @property int $payer_fee_amount
 * @property int $total_amount
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $period_starts_on
 * @property CarbonImmutable|null $period_ends_on
 * @property int $bonus_days
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $cancelled_at
 */
class SubscriptionInvoice extends Model
{
    /** @use HasFactory<SubscriptionInvoiceFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'number',
        'tenant_id',
        'subscription_id',
        'plan_id',
        'type',
        'status',
        'plan_name',
        'plan_features',
        'billing_cycle',
        'month_count',
        'price_amount',
        'mdr_basis_points',
        'payer_share_basis_points',
        'payer_fee_amount',
        'total_amount',
        'due_on',
        'period_starts_on',
        'period_ends_on',
        'bonus_days',
        'paid_at',
        'cancelled_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => SubscriptionInvoiceType::class,
            'status' => SubscriptionInvoiceStatus::class,
            'plan_features' => 'array',
            'billing_cycle' => BillingCycle::class,
            'month_count' => 'integer',
            'price_amount' => 'integer',
            'mdr_basis_points' => 'integer',
            'payer_share_basis_points' => 'integer',
            'payer_fee_amount' => 'integer',
            'total_amount' => 'integer',
            'due_on' => 'immutable_date',
            'period_starts_on' => 'immutable_date',
            'period_ends_on' => 'immutable_date',
            'bonus_days' => 'integer',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<SubscriptionInvoice> $query */
    public function scopeUnsettled(Builder $query): void
    {
        $query->whereIn('status', SubscriptionInvoiceStatus::UNSETTLED);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<TenantSubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'subscription_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return HasMany<SubscriptionPaymentProof, $this> */
    public function proofs(): HasMany
    {
        return $this->hasMany(SubscriptionPaymentProof::class, 'invoice_id');
    }

    /**
     * Ordered instead of latestOfMany, which needs MAX() on the UUID key and PostgreSQL has none.
     *
     * @return HasOne<SubscriptionPaymentProof, $this>
     */
    public function latestProof(): HasOne
    {
        return $this->hasOne(SubscriptionPaymentProof::class, 'invoice_id')->orderByDesc('created_at')->orderByDesc('id');
    }
}
