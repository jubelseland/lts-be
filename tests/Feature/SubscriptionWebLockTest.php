<?php

use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Testing\TestResponse;

function lockedSubscription(): TenantSubscription
{
    enableSubscriptionBilling();

    return TenantSubscription::factory()->create([
        'period_starts_on' => '2020-01-01',
        'active_until' => '2020-01-31',
    ]);
}

function expireSubscription(TenantSubscription $subscription): void
{
    $subscription->update(['period_starts_on' => '2020-01-01', 'active_until' => '2020-01-31']);
}

/**
 * The test client reuses one application and one signed-in user, so drop what a real next request
 * would load again.
 */
function startNextRequest(): void
{
    auth('web')->user()?->unsetRelation('tenant');
    app('livewire')->flushState();
}

/**
 * Send the request a page already open in the browser would send when the user clicks something on it.
 */
function actOnOpenPage(string $html, string $componentNameFragment): TestResponse
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    $snapshot = collect($matches[1])
        ->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES))
        ->first(fn (string $json): bool => str_contains((string) data_get(json_decode($json, true), 'memo.name'), $componentNameFragment));

    expect($snapshot)->not->toBeNull('Tidak ada komponen ' . $componentNameFragment . ': ' . implode(', ', array_map(
        fn (string $encoded): string => (string) data_get(json_decode(html_entity_decode($encoded, ENT_QUOTES), true), 'memo.name'),
        $matches[1],
    )));

    return test()->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => []]]]],
    ]);
}

it('sends a locked SSB to the Paket page', function (string $routeName, string $role): void {
    $subscription = lockedSubscription();

    $this->actingAs(subscriptionAdmin($subscription->tenant_id, $role))
        ->get(route($routeName))
        ->assertRedirect(route('filament.ssb.pages.paket'));
})->with([
    'dashboard' => ['filament.ssb.pages.dashboard', 'admin'],
    'data siswa' => ['filament.ssb.resources.students.index', 'admin'],
    'ekspor siswa' => ['students.export', 'admin'],
    'template impor siswa' => ['students.import-template', 'admin'],
    'dashboard staf' => ['filament.ssb.pages.dashboard', 'pelatih'],
    'dompet untuk staf' => ['filament.ssb.resources.ssb-wallet-entries.index', 'pelatih'],
]);

it('padlocks the menu of a locked SSB and leaves billing and wallet clickable', function (): void {
    $subscription = lockedSubscription();
    $this->actingAs(subscriptionAdmin($subscription->tenant_id));

    $this->get(route('filament.ssb.pages.paket'))->assertOk();
    $items = collect(Filament::getNavigation())
        ->flatMap(fn (NavigationGroup $group): array => collect($group->getItems())->all())
        ->keyBy(fn (NavigationItem $item): string => $item->getLabel());

    foreach (['Dashboard', 'Data Siswa', 'Data Pengguna'] as $label) {
        expect($items[$label]->getUrl())->toBeNull()
            ->and($items[$label]->getExtraAttributes()['class'])->toBe('ssb-nav-locked');
    }

    foreach (['Beranda', 'Paket', 'Dompet Digital', 'Rekening Pencairan'] as $label) {
        expect($items[$label]->getUrl())->not->toBeNull()
            ->and($items[$label]->getExtraAttributes())->toBe([]);
    }
});

it('removes the padlocks once the SSB is active', function (): void {
    enableSubscriptionBilling();
    $subscription = TenantSubscription::factory()->create();

    $this->actingAs(subscriptionAdmin($subscription->tenant_id))
        ->get(route('filament.ssb.pages.dashboard'))
        ->assertOk()
        ->assertDontSee('ssb-nav-locked', false);
});

it('keeps billing, wallet and sign-out open for a locked SSB', function (): void {
    $subscription = lockedSubscription();
    $admin = subscriptionAdmin($subscription->tenant_id);
    $this->actingAs($admin);

    foreach (['filament.ssb.pages.paket', 'filament.ssb.resources.ssb-wallet-entries.index', 'filament.ssb.resources.ssb-payout-accounts.index'] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }

    $this->get(route('app.ssb-withdrawal-proofs.download', ['withdrawal' => (string) str()->uuid()]))->assertNotFound();
    $this->post(route('filament.ssb.auth.logout'))->assertRedirect();
    $this->assertGuest('web');
});

it('tells staff of a locked SSB to contact the admin', function (): void {
    $subscription = lockedSubscription();

    $this->actingAs(subscriptionAdmin($subscription->tenant_id, 'pelatih'))
        ->get(route('filament.ssb.pages.paket'))
        ->assertOk()
        ->assertSee('Hubungi admin SSB');
});

it('refuses actions on a page that was open before the SSB was locked', function (): void {
    enableSubscriptionBilling();
    $subscription = TenantSubscription::factory()->create();
    $this->actingAs(subscriptionAdmin($subscription->tenant_id));
    $html = $this->get(route('filament.ssb.resources.students.index'))->assertOk()->getContent();

    actOnOpenPage($html, 'ManageStudents')->assertOk();

    expireSubscription($subscription);
    startNextRequest();

    actOnOpenPage($html, 'ManageStudents')->assertRedirect(route('filament.ssb.pages.paket'));
});

it('treats an LTS operator impersonating a locked SSB the same way', function (): void {
    $subscription = lockedSubscription();
    subscriptionAdmin($subscription->tenant_id);
    app(LtsAuthorizationSynchronizer::class)->sync();
    $operator = LtsUser::factory()->create();
    $operator->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $this->actingAs($operator, 'lts')->post(route('lts.tenant.switch', $subscription->tenant_id));

    expect(auth('web')->user())->toBeInstanceOf(User::class);
    $this->get(route('filament.ssb.pages.dashboard'))->assertRedirect(route('filament.ssb.pages.paket'));
});

it('opens the dashboard again as soon as the payment is approved', function (): void {
    enableSubscriptionBilling();
    $subscription = TenantSubscription::factory()->create([
        'period_starts_on' => '2020-01-01',
        'active_until' => '2020-01-31',
    ]);
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create();
    $this->actingAs(subscriptionAdmin($subscription->tenant_id));

    $this->get(route('filament.ssb.pages.dashboard'))->assertRedirect(route('filament.ssb.pages.paket'));

    app(SubscriptionPaymentService::class)->approve($proof, PlatformUser::factory()->create());
    startNextRequest();

    expect(SubscriptionInvoice::query()->sole()->period_starts_on->toDateString())
        ->toBe(app(SubscriptionService::class)->today()->toDateString());
    $this->get(route('filament.ssb.pages.dashboard'))->assertOk();
});

it('leaves a dedicated deployment open even with an expired subscription', function (): void {
    $subscription = TenantSubscription::factory()->create(['active_until' => '2020-01-31']);

    $this->actingAs(subscriptionAdmin($subscription->tenant_id))
        ->get(route('filament.ssb.pages.dashboard'))
        ->assertOk();
});

it('leaves an SSB without a subscription open', function (): void {
    enableSubscriptionBilling();

    $this->actingAs(subscriptionAdmin(Tenant::factory()->create()->getKey()))
        ->get(route('filament.ssb.pages.dashboard'))
        ->assertOk();
});
