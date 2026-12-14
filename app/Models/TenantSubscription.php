<?php

namespace App\Models;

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
 * `plan_id` and `month_count` are what runs today. A different plan or cycle that is already paid for waits
 * in `paid_changes`, oldest first, until its period begins.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $plan_id
 * @property int $month_count
 * @property CarbonImmutable|null $period_starts_on
 * @property CarbonImmutable|null $active_until
 * @property int $period_value
 * @property CarbonImmutable|null $trial_ends_on
 * @property string|null $next_plan_id
 * @property int|null $next_month_count
 * @property list<array{starts_on: string, plan_id: string, month_count: int}>|null $paid_changes
 */
class TenantSubscription extends Model
{
    /** @use HasFactory<TenantSubscriptionFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'plan_id',
        'month_count',
        'period_starts_on',
        'active_until',
        'period_value',
        'trial_ends_on',
        'next_plan_id',
        'next_month_count',
        'paid_changes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'month_count' => 'integer',
            'period_starts_on' => 'immutable_date',
            'active_until' => 'immutable_date',
            'period_value' => 'integer',
            'trial_ends_on' => 'immutable_date',
            'next_month_count' => 'integer',
            'paid_changes' => 'array',
        ];
    }

    /** @return array{starts_on: string, plan_id: string, month_count: int}|null The last change paid ahead. */
    public function lastPaidChange(): ?array
    {
        $changes = $this->paid_changes ?? [];

        return $changes === [] ? null : $changes[array_key_last($changes)];
    }

    /** Plan of the last period paid for, which the next bill continues unless a change is scheduled. */
    public function paidPlan(): SubscriptionPlan
    {
        $id = $this->lastPaidChange()['plan_id'] ?? $this->plan_id;

        return $id === $this->plan_id ? $this->plan : SubscriptionPlan::query()->findOrFail($id);
    }

    public function paidMonthCount(): int
    {
        return $this->lastPaidChange()['month_count'] ?? $this->month_count;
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
