<?php

use App\Filament\Pages\Auth\SsbLogin;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('unified login page on /app/login authenticates platform user and redirects to /platform', function (): void {
    $platformUser = PlatformUser::factory()->create([
        'email' => 'platform-admin@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);

    $this->get('/app/login')->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbLogin::class)
        ->fillForm([
            'email' => 'platform-admin@example.test',
            'password' => 'secret-pass-123',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/platform'));

    expect(auth('platform')->id())->toBe($platformUser->getKey())
        ->and(auth('lts')->check())->toBeFalse()
        ->and(auth('web')->check())->toBeFalse();
});

test('unified login page on /app/login authenticates lts user and redirects to /lts', function (): void {
    $ltsUser = LtsUser::factory()->create([
        'email' => 'lts-admin@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbLogin::class)
        ->fillForm([
            'email' => 'lts-admin@example.test',
            'password' => 'secret-pass-123',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/lts'));

    expect(auth('lts')->id())->toBe($ltsUser->getKey())
        ->and(auth('platform')->check())->toBeFalse()
        ->and(auth('web')->check())->toBeFalse();
});

test('unified login page on /app/login authenticates ssb user and redirects to /app', function (): void {
    $tenant = Tenant::factory()->create();
    $ssbUser = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'email' => 'ssb-admin@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $ssbUser->roles()->attach($adminRole->getKey());

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbLogin::class)
        ->fillForm([
            'email' => 'ssb-admin@example.test',
            'password' => 'secret-pass-123',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/app'));

    expect(auth('web')->id())->toBe($ssbUser->getKey())
        ->and(auth('lts')->check())->toBeFalse()
        ->and(auth('platform')->check())->toBeFalse();
});

test('unified login redirects ssb user to /app and clears cross-panel intended url', function (): void {
    $tenant = Tenant::factory()->create();
    $ssbUser = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'email' => 'ssb-via-lts@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $ssbUser->roles()->attach($adminRole->getKey());

    session()->put('url.intended', url('/lts/competitions'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbLogin::class)
        ->fillForm([
            'email' => 'ssb-via-lts@example.test',
            'password' => 'secret-pass-123',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(url('/app'));

    expect(auth('web')->id())->toBe($ssbUser->getKey())
        ->and(auth('lts')->check())->toBeFalse();
});

test('unified login rejects inactive accounts across all guards and wrong credentials', function (): void {
    PlatformUser::factory()->create([
        'email' => 'inactive-platform@example.test',
        'password' => 'secret-pass-123',
        'is_active' => false,
    ]);
    LtsUser::factory()->create([
        'email' => 'inactive-lts@example.test',
        'password' => 'secret-pass-123',
        'is_active' => false,
    ]);
    $tenant = Tenant::factory()->create();
    $studentRole = Role::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'siswa',
        'name' => 'Siswa',
        'is_system' => true,
    ]);
    $studentUser = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'email' => 'student-no-panel@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);
    $studentUser->roles()->attach($studentRole->getKey());

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    foreach (['inactive-platform@example.test', 'inactive-lts@example.test', 'student-no-panel@example.test', 'missing@example.test'] as $email) {
        Livewire::test(SsbLogin::class)
            ->fillForm([
                'email' => $email,
                'password' => 'secret-pass-123',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
    }

    expect(auth('web')->check())->toBeFalse()
        ->and(auth('lts')->check())->toBeFalse()
        ->and(auth('platform')->check())->toBeFalse();
});

test('marketing header shows Dashboard button targeting the active session panel and Masuk for guests', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('SSB Resmi Terverifikasi')
        ->assertSee('href="' . url('/app/login') . '"', false)
        ->assertSee('Masuk');

    $tenant = Tenant::factory()->create();
    $ssbUser = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'is_active' => true,
    ]);
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $ssbUser->roles()->attach($adminRole->getKey());

    $this->actingAs($ssbUser, 'web')
        ->get('/')
        ->assertOk()
        ->assertSee('href="' . url('/app') . '"', false)
        ->assertSee('Dashboard');

    auth('web')->logout();

    $ltsUser = LtsUser::factory()->create(['is_active' => true]);
    $this->actingAs($ltsUser, 'lts')
        ->get('/')
        ->assertOk()
        ->assertSee('href="' . url('/lts') . '"', false)
        ->assertSee('Dashboard');

    auth('lts')->logout();

    $platformUser = PlatformUser::factory()->create(['is_active' => true]);
    $this->actingAs($platformUser, 'platform')
        ->get('/')
        ->assertOk()
        ->assertSee('href="' . url('/platform') . '"', false)
        ->assertSee('Dashboard');
});

test('lts and platform panels no longer expose their own login pages', function (string $path): void {
    $this->get($path)->assertNotFound();
})->with(['/lts/login', '/platform/login']);

test('guests of every panel are sent to the unified login page', function (string $path): void {
    Tenant::factory()->create();

    $this->get($path)->assertRedirect(url('/app/login'));
})->with(['/app', '/lts', '/platform']);

test('logging out from every panel lands on the unified login page', function (string $panelId, string $guard, LtsUser | PlatformUser $user): void {
    $this->actingAs($user, $guard)
        ->post(route("filament.{$panelId}.auth.logout"))
        ->assertRedirect(url('/app/login'));

    expect(auth($guard)->check())->toBeFalse();
})->with([
    'lts' => ['lts', 'lts', fn (): LtsUser => LtsUser::factory()->create(['is_active' => true])],
    'platform' => ['platform', 'platform', fn (): PlatformUser => PlatformUser::factory()->create(['is_active' => true])],
]);

test('unified login returns an lts user to the lts page they originally requested', function (): void {
    LtsUser::factory()->create([
        'email' => 'lts-deeplink@example.test',
        'password' => 'secret-pass-123',
        'is_active' => true,
    ]);

    $this->get('/lts/competitions')->assertRedirect(url('/app/login'));

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbLogin::class)
        ->fillForm([
            'email' => 'lts-deeplink@example.test',
            'password' => 'secret-pass-123',
        ])
        ->call('authenticate')
        ->assertRedirect(url('/lts/competitions'));
});
