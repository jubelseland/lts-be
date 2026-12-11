<?php

use App\Enums\BillingCycle;
use App\Enums\SubscriptionFeature;
use App\Filament\Platform\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Filament\Platform\Resources\SubscriptionPlans\SubscriptionPlanResource;
use App\Models\PlatformUser;
use App\Models\SubscriptionPlan;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function manageSubscriptionPlans(): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ManageSubscriptionPlans::class);
}

function subscriptionPlanForm(array $overrides = []): array
{
    return [
        'name' => 'Paket Khusus',
        'monthly_price' => 150_000,
        'yearly_price' => 1_500_000,
        'trial_days' => 14,
        'features' => [SubscriptionFeature::Students->value, SubscriptionFeature::Training->value],
        'is_active' => true,
        'is_public' => true,
        'sort_order' => 4,
        ...$overrides,
    ];
}

it('seeds the three default plans, hidden until priced', function (): void {
    $plans = SubscriptionPlan::query()->orderBy('sort_order')->get();

    expect($plans->pluck('name')->all())->toBe(['Basic', 'Medium', 'Full'])
        ->and($plans->pluck('is_public')->unique()->all())->toBe([false])
        ->and($plans->pluck('is_active')->unique()->all())->toBe([true])
        ->and($plans[0]->features)->toHaveCount(6)
        ->and($plans[1]->features)->toHaveCount(10)
        ->and($plans[2]->features)->toHaveCount(13);
});

it('prices monthly by month count and yearly flat', function (): void {
    $plan = SubscriptionPlan::factory()->make(['monthly_price' => 100_000, 'yearly_price' => 1_000_000]);

    expect($plan->price(BillingCycle::Monthly, 3))->toBe(300_000)
        ->and($plan->price(BillingCycle::Yearly, 3))->toBe(1_000_000)
        ->and(BillingCycle::Monthly->months(3))->toBe(3)
        ->and(BillingCycle::Yearly->months(3))->toBe(12);
});

it('rejects a month count outside 1 to 11', function (int $count): void {
    SubscriptionPlan::factory()->make()->price(BillingCycle::Monthly, $count);
})->with([0, 12])->throws(ValidationException::class);

it('knows which modules a plan includes', function (): void {
    $plan = SubscriptionPlan::factory()->make(['features' => [SubscriptionFeature::Students->value]]);

    expect($plan->hasFeature(SubscriptionFeature::Students))->toBeTrue()
        ->and($plan->hasFeature(SubscriptionFeature::Marketplace))->toBeFalse();
});

it('is only available in SaaS mode', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');

    expect(SubscriptionPlanResource::canViewAny())->toBeFalse();

    enableSubscriptionBilling();

    expect(SubscriptionPlanResource::canViewAny())->toBeTrue();
});

it('lets a platform admin create a plan with its modules', function (): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm())
        ->assertHasNoFormErrors();

    expect(SubscriptionPlan::query()->where('name', 'Paket Khusus')->firstOrFail())
        ->monthly_price->toBe(150_000)
        ->trial_days->toBe(14)
        ->features->toBe([SubscriptionFeature::Students->value, SubscriptionFeature::Training->value]);
});

it('refuses to publish a plan without a price', function (): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm(['monthly_price' => 0, 'yearly_price' => 0]))
        ->assertHasFormErrors(['monthly_price', 'yearly_price']);

    expect(SubscriptionPlan::query()->where('name', 'Paket Khusus')->exists())->toBeFalse();
});

it('lets a platform admin edit the module checklist of a plan', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::query()->where('name', 'Basic')->firstOrFail();

    manageSubscriptionPlans()
        ->callAction(TestAction::make('edit')->table($plan), [
            'features' => [SubscriptionFeature::Marketplace->value],
        ])
        ->assertHasNoFormErrors();

    expect($plan->refresh()->features)->toBe([SubscriptionFeature::Marketplace->value]);
});
