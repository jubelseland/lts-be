<?php

use App\Filament\Lts\Widgets\LtsDashboardInsights;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('the LTS panel redirects unauthenticated visitors to the unified login', function (): void {
    $this->get('/lts')
        ->assertRedirect('/app/login');
});

test('platform identities do not authenticate to the LTS panel', function (): void {
    $platformUser = PlatformUser::factory()->create();

    $this->actingAs($platformUser, 'platform')
        ->get('/lts')
        ->assertRedirect('/app/login');
});

test('tenant identities do not authenticate to the LTS panel', function (): void {
    $tenantUser = new User;
    $this->actingAs($tenantUser, 'web')
        ->get('/lts')
        ->assertRedirect('/app/login');
});

test('an active LTS identity can see the truthful LTS overview', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $ltsUser = LtsUser::query()->create([
        'name' => 'LTS Operator',
        'email' => 'operator@lts.test',
        'password' => 'temporary-test-password',
        'is_active' => true,
    ]);
    $ltsUser->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));

    $this->actingAs($ltsUser, 'lts');

    expect(auth('lts')->user())->toBeInstanceOf(LtsUser::class)
        ->and($ltsUser->is_active)->toBeTrue()
        ->and(auth('lts')->user()->hasPermission('dashboard.view'))->toBeTrue();

    $this->get('/lts/dashboard')
        ->assertOk()
        ->assertSee('Liga Top Skor')
        ->assertSee('Ringkasan ekosistem, kompetisi, dan hal yang perlu ditindaklanjuti.')
        ->assertDontSee('Siswa aktif')
        ->assertDontSee('Turnamen aktif');

    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(LtsDashboardInsights::class)
        ->assertSee('Belum ada kompetisi untuk ditampilkan.')
        ->assertSee('Belum ada pertandingan terjadwal dalam tujuh hari ke depan.');
});

test('inactive LTS identities cannot access the LTS panel', function (): void {
    $ltsUser = LtsUser::query()->create([
        'name' => 'Inactive LTS Operator',
        'email' => 'inactive@lts.test',
        'password' => 'temporary-test-password',
        'is_active' => false,
    ]);

    $this->actingAs($ltsUser, 'lts')
        ->get('/lts')
        ->assertForbidden();
});

test('the Platform dashboard keeps Jubelse identity and no LTS empty state', function (): void {
    $platformUser = PlatformUser::factory()->create();

    $this->actingAs($platformUser, 'platform')
        ->get('/platform')
        ->assertOk()
        ->assertSee('Jubelse Platform')
        ->assertDontSee('Belum ada data kompetisi Liga Top Skor.');
});

test('the Tenant login route is available when a Tenant context exists', function (): void {
    Tenant::factory()->create();

    $this->get('/app/login')->assertOk();
});
