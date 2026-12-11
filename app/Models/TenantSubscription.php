<?php

namespace App\Models;

use App\Enums\BillingCycle;
use Carbon\CarbonImmutable;
use Database\Factories\TenantSubscriptionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The one subscription of an SSB. Dates are calendar dates in Asia/Jakarta and `active_until` is the
 * last day that is still active.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $plan_id
 * @property BillingCycle $billing_cycle
 * @property int $month_count
 * @property CarbonImmutable|null $period_starts_on
 * @property CarbonImmutable|null $active_until
 * @property int $period_value
 * @property CarbonImmutable|null $trial_ends_on
 * @property string|null $next_plan_id
 * @property BillingCycle|null $next_billing_cycle
 * @property int|null $next_month_count
 */
class TenantSubscription extends Model
{
    /** @use HasFactory<TenantSubscriptionFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'plan_id',
        'billing_cycle',
        'month_count',
        'period_starts_on',
        'active_until',
        'period_value',
        'trial_ends_on',
        'next_plan_id',
        'next_billing_cycle',
        'next_month_count',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'month_count' => 'integer',
            'period_starts_on' => 'immutable_date',
            'active_until' => 'immutable_date',
            'period_value' => 'integer',
            'trial_ends_on' => 'immutable_date',
            'next_billing_cycle' => BillingCycle::class,
            'next_month_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'next_plan_id');
    }

    /** @return HasMany<SubscriptionHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(SubscriptionHistory::class);
    }
}
