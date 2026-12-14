<?php

use App\Enums\SubscriptionFeature;
use App\Filament\App\Resources\CompetitionRegistrations\CompetitionRegistrationResource;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Filament\App\Resources\Students\RelationManagers\StudentScholarshipsRelationManager;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\Tournaments\TournamentResource;
use App\Filament\App\Widgets\SsbOperationsSnapshot;
use App\Models\Student;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\SubscriptionFeatureMap;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * An SSB admin whose plan holds exactly these modules.
 *
 * @param  list<SubscriptionFeature>  $features
 * @return array{User, SubscriptionPlan}
 */
function ssbOnPlan(array $features): array
{
    enableSubscriptionBilling();
    $plan = SubscriptionPlan::factory()->create(['features' => array_map(fn (SubscriptionFeature $feature): string => $feature->value, $features)]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create();
    $admin = subscriptionAdmin($subscription->tenant_id);
    test()->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    return [$admin, $plan];
}

function basicSsb(): User
{
    return ssbOnPlan([SubscriptionFeature::Students, SubscriptionFeature::Personnel, SubscriptionFeature::Training, SubscriptionFeature::StudentBilling, SubscriptionFeature::Competition, SubscriptionFeature::Announcement])[0];
}

it('maps every SSB resource and page to a module or marks it always open', function (): void {
    $panel = Filament::getPanel('ssb');
    $classes = [...$panel->getResources(), ...$panel->getPages()];
    $known = [...array_keys(SubscriptionFeatureMap::CLASSES), ...SubscriptionFeatureMap::ALWAYS_OPEN];

    expect(array_values(array_diff($classes, $known)))->toBe([]);
});

it('closes every mapped screen when the plan has no module', function (): void {
    ssbOnPlan([]);

    $open = collect(Filament::getPanel('ssb')->getResources())
        ->merge(Filament::getPanel('ssb')->getPages())
        ->filter(fn (string $class): bool => array_key_exists($class, SubscriptionFeatureMap::CLASSES) && $class::canAccess())
        ->values()
        ->all();

    expect($open)->toBe([]);
});

it('keeps the account and wallet screens open on a plan without modules', function (): void {
    ssbOnPlan([]);

    $closed = collect(SubscriptionFeatureMap::ALWAYS_OPEN)
        ->reject(fn (string $class): bool => $class::canAccess())
        ->values()
        ->all();

    expect($closed)->toBe([]);
});

it('hides a module the plan does not include, even from an SSB admin', function (): void {
    basicSsb();

    expect(MarketplaceProductResource::canAccess())->toBeFalse()
        ->and(MarketplaceProductResource::shouldRegisterNavigation())->toBeFalse()
        ->and(MarketplaceProductResource::canCreate())->toBeFalse()
        ->and(StudentResource::canAccess())->toBeTrue();

    $this->get(MarketplaceProductResource::getUrl())->assertForbidden();
    $this->get(StudentResource::getUrl())->assertOk();
});

it('opens LTS competitions but not internal tournaments on Basic', function (): void {
    basicSsb();

    expect(CompetitionRegistrationResource::canViewAny())->toBeTrue()
        ->and(TournamentResource::canViewAny())->toBeFalse();
});

it('opens a module as soon as Platform ticks it on the plan', function (): void {
    [$admin, $plan] = ssbOnPlan([SubscriptionFeature::Students]);
    $this->get(MarketplaceProductResource::getUrl())->assertForbidden();

    $plan->update(['features' => [SubscriptionFeature::Students->value, SubscriptionFeature::Marketplace->value]]);
    $admin->unsetRelation('tenant');

    $this->get(MarketplaceProductResource::getUrl())->assertOk();
});

it('refuses the export of a module outside the plan', function (string $routeName, int $status): void {
    basicSsb();

    $this->get(route($routeName))->assertStatus($status);
})->with([
    'toko' => ['marketplace-products.export', 403],
    'pesanan toko' => ['marketplace-orders.export', 403],
    'rapor' => ['player-reports.export', 403],
    'cedera' => ['injuries.export', 403],
    'beasiswa' => ['scholarship-students.export', 403],
    'izin siswa' => ['student-leaves.export', 403],
    'siswa' => ['students.export', 200],
]);

it('hides a tab that belongs to another module', function (): void {
    $admin = basicSsb();
    $student = Student::factory()->create(['tenant_id' => $admin->tenant_id]);

    expect(StudentScholarshipsRelationManager::canViewForRecord($student, EditStudent::class))->toBeFalse();
});

it('opens everything for an SSB without a subscription', function (): void {
    enableSubscriptionBilling();
    $this->actingAs(subscriptionAdmin(Tenant::factory()->create()->getKey()));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    expect(MarketplaceProductResource::canAccess())->toBeTrue()
        ->and(TournamentResource::canAccess())->toBeTrue();
});

it('lists no dashboard task for a module outside the plan', function (): void {
    $admin = basicSsb();

    Livewire::actingAs($admin)->test(SsbOperationsSnapshot::class)
        ->assertSee('Pendaftaran siswa')
        ->assertSee('Absensi sesi tertunda')
        ->assertDontSee('Izin siswa')
        ->assertDontSee('Izin Official/pelatih');
});
