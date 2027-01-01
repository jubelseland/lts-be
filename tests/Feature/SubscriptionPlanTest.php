<?php

use App\Enums\SubscriptionFeature;
use App\Filament\Platform\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Filament\Platform\Resources\SubscriptionPlans\SubscriptionPlanResource;
use App\Models\PlatformUser;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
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
        'cycles' => cycles([1 => 150_000, 3 => 400_000]),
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
        ->and($plans[0]->features)->toBe(['students', 'personnel', 'training', 'student_billing', 'competition', 'public_content'])
        ->and($plans[1]->featureHighlights($plans[0])['features'])->toBe([SubscriptionFeature::Achievement, SubscriptionFeature::Announcement, SubscriptionFeature::PersonnelAttendance])
        ->and($plans[2]->featureHighlights($plans[1])['features'])->toBe([SubscriptionFeature::Marketplace, SubscriptionFeature::AdvancedFinance, SubscriptionFeature::Health])
        ->and($plans[2]->features)->toEqualCanonicalizing(array_column(SubscriptionFeature::offered(), 'value'))
        ->and($plans->pluck('is_featured')->all())->toBe([false, true, false])
        ->and($plans->pluck('cycles')->all())->toBe([[], [], []]);
});

it('prices each cycle as Platform set it, shortest first', function (): void {
    $plan = SubscriptionPlan::factory()->make(['cycles' => cycles([12 => 1_000_000, 1 => 100_000, 3 => 270_000])]);

    expect($plan->cycleMonths())->toBe([1, 3, 12])
        ->and($plan->price(1))->toBe(100_000)
        ->and($plan->price(3))->toBe(270_000)
        ->and($plan->price(2))->toBe(0)
        ->and($plan->offers(12))->toBeTrue()
        ->and($plan->offers(2))->toBeFalse()
        ->and($plan->cycleSaving(1))->toBe(0)
        ->and($plan->cycleSaving(3))->toBe(30_000)
        ->and($plan->cycleSaving(12))->toBe(200_000);
});

it('compares plans by the monthly price of their shortest cycle', function (): void {
    $yearlyOnly = SubscriptionPlan::factory()->make(['cycles' => cycles([12 => 1_200_000])]);
    $cheaper = SubscriptionPlan::factory()->make(['cycles' => cycles([1 => 90_000])]);
    $same = SubscriptionPlan::factory()->make(['cycles' => cycles([3 => 300_000])]);

    expect($yearlyOnly->isPricierThan($cheaper))->toBeTrue()
        ->and($cheaper->isPricierThan($yearlyOnly))->toBeFalse()
        ->and($yearlyOnly->isPricierThan($same))->toBeFalse();
});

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
        ->cycles->toBe(cycles([1 => 150_000, 3 => 400_000]))
        ->trial_days->toBe(14)
        ->features->toBe([SubscriptionFeature::Students->value, SubscriptionFeature::Training->value]);
});

it('saves a price typed with thousand separators as whole rupiah', function (string $typed, int $saved): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm(['cycles' => [['months' => 12, 'price' => $typed]]]))
        ->assertHasNoFormErrors();

    expect(SubscriptionPlan::query()->where('name', 'Paket Khusus')->firstOrFail()->price(12))->toBe($saved);
})->with([
    'one group' => ['100.000', 100_000],
    'two groups' => ['1.500.000', 1_500_000],
    'no separator' => ['750000', 750_000],
]);

it('keeps the saved price when only the name is edited', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 100_000, 12 => 1_500_000])]);

    manageSubscriptionPlans()
        ->callAction(TestAction::make('edit')->table($plan), ['name' => 'Paket Baru'])
        ->assertHasNoFormErrors();

    expect($plan->refresh()->priceList())->toBe([1 => 100_000, 12 => 1_500_000]);
});

it('refuses to publish a plan without a priced cycle', function (array $cycles, string $field): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm(['cycles' => $cycles]))
        ->assertHasFormErrors([$field]);

    expect(SubscriptionPlan::query()->where('name', 'Paket Khusus')->exists())->toBeFalse();
})->with([
    'no cycle' => [[], 'cycles'],
    'a cycle without a price' => [[['months' => 1, 'price' => 0]], 'cycles.0.price'],
    'the same length twice' => [[['months' => 3, 'price' => 100], ['months' => 3, 'price' => 200]], 'cycles.0.months'],
]);

it('keeps a cycle that an SSB is billed on until that SSB moves off it', function (): void {
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 100_000, 3 => 270_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['month_count' => 3]);
    $onlyMonthly = ['cycles' => cycles([1 => 100_000])];

    manageSubscriptionPlans()
        ->callAction(TestAction::make('edit')->table($plan), $onlyMonthly)
        ->assertHasFormErrors(['cycles']);

    expect($plan->refresh()->cycleMonths())->toBe([1, 3]);

    $subscription->update(['next_plan_id' => $plan->id, 'next_month_count' => 1]);

    manageSubscriptionPlans()
        ->callAction(TestAction::make('edit')->table($plan), $onlyMonthly)
        ->assertHasNoFormErrors();

    expect($plan->refresh()->cycleMonths())->toBe([1]);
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

it('lists only what a bigger plan adds to the one before it', function (): void {
    $basic = SubscriptionPlan::factory()->make(['name' => 'Paket Dasar', 'features' => [SubscriptionFeature::Students->value]]);
    $full = SubscriptionPlan::factory()->make(['features' => [SubscriptionFeature::Marketplace->value, SubscriptionFeature::Students->value]]);

    expect($full->featureHighlights($basic))->toBe(['inherits' => 'Paket Dasar', 'features' => [SubscriptionFeature::Marketplace]])
        ->and($basic->featureHighlights())->toBe(['inherits' => null, 'features' => [SubscriptionFeature::Students]])
        ->and($basic->featureHighlights($full))->toBe(['inherits' => null, 'features' => [SubscriptionFeature::Students]]);
});

it('does not offer internal tournaments in a plan', function (): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm([
            'features' => [SubscriptionFeature::Students->value, SubscriptionFeature::Tournament->value],
        ]))
        ->assertHasFormErrors(['features.1']);

    expect(SubscriptionFeature::offered())->not->toContain(SubscriptionFeature::Tournament)
        ->and(SubscriptionPlan::query()->where('name', 'Paket Khusus')->exists())->toBeFalse();
});

it('leaves internal tournaments off the plan cards of a plan that still holds them', function (): void {
    $basic = SubscriptionPlan::factory()->make(['name' => 'Paket Dasar', 'features' => [SubscriptionFeature::Students->value]]);
    $full = SubscriptionPlan::factory()->make(['features' => [
        SubscriptionFeature::Students->value,
        SubscriptionFeature::Tournament->value,
        SubscriptionFeature::Health->value,
    ]]);

    expect($full->featureHighlights($basic))->toBe(['inherits' => 'Paket Dasar', 'features' => [SubscriptionFeature::Health]]);
});

it('keeps a single recommended plan', function (): void {
    $first = SubscriptionPlan::factory()->create(['is_featured' => true]);
    $second = SubscriptionPlan::factory()->create(['is_featured' => true]);

    expect(SubscriptionPlan::query()->where('is_featured', true)->pluck('id')->all())->toBe([$second->id])
        ->and($first->refresh()->is_featured)->toBeFalse();
});

it('lets a platform admin mark the recommended plan', function (): void {
    enableSubscriptionBilling();

    manageSubscriptionPlans()
        ->callAction(CreateAction::class, subscriptionPlanForm(['is_featured' => true]))
        ->assertHasNoFormErrors();

    expect(SubscriptionPlan::query()->where('name', 'Paket Khusus')->firstOrFail()->is_featured)->toBeTrue();
});
