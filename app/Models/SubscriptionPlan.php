<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionFeature;
use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $name
 * @property string|null $description
 * @property int $monthly_price
 * @property int $yearly_price
 * @property int $trial_days
 * @property list<string> $features
 * @property bool $is_active
 * @property bool $is_public
 * @property int $sort_order
 */
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['name', 'description', 'monthly_price', 'yearly_price', 'trial_days', 'features', 'is_active', 'is_public', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'monthly_price' => 'integer',
            'yearly_price' => 'integer',
            'trial_days' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<TenantSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'plan_id');
    }

    /** A plan an SSB is on, is moving to, or has applied with can only be switched off. */
    public function isInUse(): bool
    {
        return $this->subscriptions()->exists()
            || TenantSubscription::query()->where('next_plan_id', $this->getKey())->exists()
            || SubscriptionInvoice::query()->where('plan_id', $this->getKey())->exists()
            || TenantApplication::query()
                ->where('subscription_plan_id', $this->getKey())
                ->where('status', TenantApplication::STATUS_PENDING)
                ->exists();
    }

    /** Whole-Rupiah price of one invoice: monthly price times the month count, or the yearly price. */
    public function price(BillingCycle $cycle, int $monthCount = 1): int
    {
        $months = $cycle->months($monthCount);

        return $cycle === BillingCycle::Yearly ? $this->yearly_price : $this->monthly_price * $months;
    }

    public function hasFeature(SubscriptionFeature $feature): bool
    {
        return in_array($feature->value, $this->features ?? [], true);
    }
}
