<?php

namespace App\Models;

use App\Enums\SubscriptionFeature;
use App\Support\RupiahFormatter;
use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $name
 * @property string|null $description
 * @property list<array{months: int, price: int}> $cycles
 * @property int $trial_days
 * @property list<string> $features
 * @property bool $is_active
 * @property bool $is_public
 * @property bool $is_featured
 * @property int $sort_order
 */
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    use HasUuids;

    /** The longest billing cycle a plan can offer, in months. */
    public const int MAX_CYCLE_MONTHS = 36;

    protected $fillable = ['name', 'description', 'cycles', 'trial_days', 'features', 'is_active', 'is_public', 'is_featured', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'trial_days' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Only one plan can be the recommended one. */
    protected static function booted(): void
    {
        static::saved(function (self $plan): void {
            if ($plan->is_featured) {
                static::query()->whereKeyNot($plan->getKey())->where('is_featured', true)->update(['is_featured' => false]);
            }
        });
    }

    /** Stored as whole numbers, shortest cycle first. */
    protected function cycles(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => json_decode($value ?? '[]', true) ?: [],
            set: fn (?array $value): string => (string) json_encode(collect($value)
                ->map(fn (array $cycle): array => ['months' => (int) $cycle['months'], 'price' => (int) $cycle['price']])
                ->sortBy('months')
                ->values()
                ->all()),
        );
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

    /** @return array<int, int> Price of one invoice, keyed by the months it covers. */
    public function priceList(): array
    {
        return array_column($this->cycles, 'price', 'months');
    }

    /** @return list<int> */
    public function cycleMonths(): array
    {
        return array_keys($this->priceList());
    }

    public function offers(int $months): bool
    {
        return array_key_exists($months, $this->priceList());
    }

    /** Whole-Rupiah price of one invoice for a cycle, zero when the plan does not offer it. */
    public function price(int $months): int
    {
        return $this->priceList()[$months] ?? 0;
    }

    /** What a longer cycle saves against paying the shortest one for the same time. */
    public function cycleSaving(int $months): int
    {
        if (! $this->offers($months)) {
            return 0;
        }

        [$base, $basePrice] = $this->shortestCycle();

        return max(0, intdiv($basePrice * $months, $base) - $this->price($months));
    }

    /** The line under a price: what the cycle saves, or how it is billed. */
    public function cycleNote(int $months): string
    {
        $saving = $this->cycleSaving($months);

        if ($saving === 0) {
            return $months === 1 ? 'Ditagih setiap bulan.' : "Sekali bayar untuk {$months} bulan.";
        }

        [$base] = $this->shortestCycle();

        return 'Hemat ' . RupiahFormatter::format($saving) . ' dibanding ' . ($base === 1 ? 'bulanan' : "siklus {$base} bulan");
    }

    /** Plans are ranked by what a month costs on their shortest cycle. */
    public function isPricierThan(self $other): bool
    {
        [$months, $price] = $this->shortestCycle();
        [$otherMonths, $otherPrice] = $other->shortestCycle();

        return $price * $otherMonths > $otherPrice * $months;
    }

    public static function priceSuffix(int $months): string
    {
        return $months === 1 ? 'per bulan' : "per {$months} bulan";
    }

    /**
     * Cycle lengths an SSB is billed on next, or has applied with. Removing one would stop its bills.
     *
     * @return list<int>
     */
    public function monthsInUse(): array
    {
        return TenantSubscription::query()->where('next_plan_id', $this->getKey())->pluck('next_month_count')
            ->merge(TenantSubscription::query()->where('plan_id', $this->getKey())->whereNull('next_plan_id')->whereNull('paid_changes')->pluck('month_count'))
            ->merge(TenantSubscription::query()->whereNull('next_plan_id')->whereNotNull('paid_changes')->get()
                ->filter(fn (TenantSubscription $subscription): bool => $subscription->lastPaidChange()['plan_id'] === $this->getKey())
                ->map(fn (TenantSubscription $subscription): int => $subscription->paidMonthCount()))
            ->merge(TenantApplication::query()->where('subscription_plan_id', $this->getKey())->where('status', TenantApplication::STATUS_PENDING)->pluck('month_count'))
            ->filter()
            ->map(fn (mixed $months): int => (int) $months)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** @return array{int, int} Months and price, [1, 0] when the plan has no cycle. */
    private function shortestCycle(): array
    {
        $prices = $this->priceList();
        $months = array_key_first($prices);

        return $months === null ? [1, 0] : [$months, $prices[$months]];
    }

    public function hasFeature(SubscriptionFeature $feature): bool
    {
        return in_array($feature->value, $this->features ?? [], true);
    }

    /**
     * The modules a plan card lists. A plan that holds everything in the one before it names that plan
     * and lists only the extras.
     *
     * @return array{inherits: string|null, features: list<SubscriptionFeature>}
     */
    public function featureHighlights(?self $previous = null): array
    {
        $own = array_values(array_filter(SubscriptionFeature::offered(), $this->hasFeature(...)));
        $extras = array_values(array_filter($own, fn (SubscriptionFeature $feature): bool => ! $previous?->hasFeature($feature)));
        $held = count($own) - count($extras);
        $includesPrevious = $held > 0 && $extras !== [] && $held === count($previous?->featureHighlights()['features'] ?? []);

        return [
            'inherits' => $includesPrevious ? $previous->name : null,
            'features' => $includesPrevious ? $extras : $own,
        ];
    }
}
