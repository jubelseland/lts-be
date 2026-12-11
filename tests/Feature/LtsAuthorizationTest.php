<?php

use App\Filament\Lts\Resources\Roles\Pages\CreateLtsRole;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\User;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\LtsUserManagementService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function ltsUserWithRole(string $key): LtsUser
{
    $synchronizer = app(LtsAuthorizationSynchronizer::class);
    $synchronizer->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', $key)->value('id'));

    return $user;
}

test('an active LTS user without a role is denied the dashboard and user route', function (): void {
    $user = LtsUser::factory()->create();

    $this->actingAs($user, 'lts')->get('/lts/dashboard')->assertForbidden();
    $this->actingAs($user, 'lts')->get('/lts/users')->assertForbidden();
});

test('the seeded Super Admin can access overview and LTS user and role management', function (): void {
    $user = ltsUserWithRole('superadmin');

    $this->actingAs($user, 'lts')->get('/lts/dashboard')->assertOk();
    $this->actingAs($user, 'lts')->get('/lts/users')->assertOk();
    $this->actingAs($user, 'lts')->get('/lts/roles')->assertOk()->assertSee('Semua izin LTS');
    $this->actingAs($user, 'lts')->get('/lts/users/create')->assertOk();
    $this->actingAs($user, 'lts')->get('/lts/roles/create')->assertOk();
    expect($user->hasPermission('future.unregistered.permission'))->toBeTrue();
});

test('a Competition Admin is denied LTS user and role routes', function (): void {
    $user = ltsUserWithRole('competition-admin');

    $this->actingAs($user, 'lts')->get('/lts')->assertRedirect('/lts/dashboard');
    $this->actingAs($user, 'lts')->get('/lts/dashboard')->assertOk();
    $this->actingAs($user, 'lts')->get('/lts/users')->assertForbidden();
    $this->actingAs($user, 'lts')->get('/lts/roles')->assertForbidden();
});

test('default LTS roles contain their intended permission boundaries', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $competitionAdmin = LtsRole::query()->where('key', 'competition-admin')->firstOrFail();
    $matchOperator = LtsRole::query()->where('key', 'match-operator')->firstOrFail();
    $contentAdmin = LtsRole::query()->where('key', 'content-admin')->firstOrFail();
    $financeAdmin = LtsRole::query()->where('key', 'finance-admin')->firstOrFail();

    expect($competitionAdmin->permissions()->pluck('key')->all())->toContain('clubs.manage', 'players.verify', 'results.manage')
        ->and($competitionAdmin->permissions()->pluck('key')->all())->not->toContain('cms.view', 'competition-finance.manage', 'lts-users.manage')
        ->and($matchOperator->permissions()->pluck('key')->all())->toContain('matches.manage', 'match-events.manage', 'results.manage')
        ->and($matchOperator->permissions()->pluck('key')->all())->not->toContain('regions.manage', 'cms.view', 'competition-finance.manage')
        ->and($contentAdmin->permissions()->pluck('key')->all())->toContain('cms.news.manage', 'cms.pages.manage')
        ->and($contentAdmin->permissions()->pluck('key')->all())->not->toContain('competition-finance.manage', 'lts-users.manage')
        ->and($financeAdmin->permissions()->pluck('key')->all())->toContain('competition-finance.manage')
        ->and($financeAdmin->permissions()->pluck('key')->all())->not->toContain('cms.view', 'lts-users.manage');
});

test('inactive LTS users fail closed from permission helper checks', function (): void {
    $user = ltsUserWithRole('competition-admin');
    $user->update(['is_active' => false]);

    expect($user->hasPermission('dashboard.view'))->toBeFalse()
        ->and($user->hasAnyPermission('clubs.view', 'matches.manage'))->toBeFalse();
});

test('LTS permissions union across assigned roles', function (): void {
    $user = LtsUser::factory()->create();
    $dashboardRole = LtsRole::factory()->create();
    $contentRole = LtsRole::factory()->create();
    $dashboard = LtsPermission::factory()->create(['key' => 'dashboard.view']);
    $news = LtsPermission::factory()->create(['key' => 'cms.news.manage']);
    $dashboardRole->permissions()->attach($dashboard->getKey());
    $contentRole->permissions()->attach($news->getKey());
    $user->roles()->attach([$dashboardRole->getKey(), $contentRole->getKey()]);

    expect($user->hasPermission('dashboard.view'))->toBeTrue()
        ->and($user->hasPermission('cms.news.manage'))->toBeTrue()
        ->and($user->hasPermission('lts-users.manage'))->toBeFalse();
});

test('catalog synchronization preserves custom roles and their user assignments', function (): void {
    $user = LtsUser::factory()->create();
    $customRole = LtsRole::factory()->create(['key' => 'regional-operator']);
    $user->roles()->attach($customRole->getKey());

    app(LtsAuthorizationSynchronizer::class)->sync();
    app(LtsAuthorizationSynchronizer::class)->sync();

    expect(LtsRole::query()->whereKey($customRole->getKey())->exists())->toBeTrue()
        ->and($user->fresh()->hasRole('regional-operator'))->toBeTrue()
        ->and(LtsRole::query()->where('is_system', true)->count())->toBe(5);
});

test('catalog synchronization refuses to convert a conflicting custom role key', function (): void {
    $customRole = LtsRole::factory()->create(['key' => 'content-admin']);
    $user = LtsUser::factory()->create();
    $user->roles()->attach($customRole->getKey());

    expect(fn () => app(LtsAuthorizationSynchronizer::class)->sync())->toThrow(LogicException::class);

    expect($customRole->fresh()->is_system)->toBeFalse()
        ->and($user->fresh()->hasRole('content-admin'))->toBeTrue();
});

test('the last active Super Admin cannot be deactivated or unassigned by user management', function (): void {
    $actor = ltsUserWithRole('superadmin');
    $roleIds = $actor->roles()->pluck('lts_roles.id')->all();

    expect(fn () => app(LtsUserManagementService::class)->update($actor, [
        'name' => $actor->name,
        'email' => $actor->email,
        'is_active' => false,
        'role_ids' => $roleIds,
    ], $actor))->toThrow(ValidationException::class);

    expect($actor->fresh()->is_active)->toBeTrue()
        ->and($actor->fresh()->hasRole('superadmin'))->toBeTrue();
});

test('only an active Super Admin may assign the protected Super Admin role', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $role = LtsRole::factory()->create(['key' => 'user-manager']);
    $role->permissions()->attach(LtsPermission::query()->where('key', 'lts-users.manage')->value('id'));
    $userManager = LtsUser::factory()->create();
    $userManager->roles()->attach($role->getKey());
    $superAdminRoleId = LtsRole::query()->where('key', 'superadmin')->value('id');

    expect(fn () => app(LtsUserManagementService::class)->create([
        'name' => 'Escalated account',
        'email' => 'escalated@lts.test',
        'password' => 'AnotherSecurePassword12',
        'is_active' => true,
        'role_ids' => [$superAdminRoleId],
    ], $userManager))->toThrow(ValidationException::class);

    expect(LtsUser::query()->where('email', 'escalated@lts.test')->exists())->toBeFalse();
});

test('LTS identities do not gain Platform or Tenant access from matching emails', function (): void {
    $email = 'shared-address@example.test';
    $ltsUser = ltsUserWithRole('superadmin');
    $ltsUser->update(['email' => $email]);
    PlatformUser::factory()->create(['email' => $email]);
    User::factory()->create(['email' => $email]);

    $this->actingAs($ltsUser, 'lts')->get('/platform')->assertRedirect('/app/login');
    $this->actingAs($ltsUser, 'lts')->get('/app')->assertRedirect('/app/login');
});

test('Platform and Tenant identities do not authenticate to the LTS realm', function (): void {
    $email = 'same-identity@example.test';
    $ltsUserWithRole = ltsUserWithRole('superadmin');
    $ltsUserWithRole->update(['email' => $email]);

    $this->actingAs(PlatformUser::factory()->create(['email' => $email]), 'platform')
        ->get('/lts')->assertRedirect('/app/login');

    $this->actingAs(User::factory()->create(['email' => $email]), 'web')
        ->get('/lts')->assertRedirect('/app/login');
});

test('a custom LTS role can only grant catalog permissions and cannot be deleted while assigned', function (): void {
    $admin = ltsUserWithRole('superadmin');
    $role = LtsRole::factory()->create(['key' => 'media-editor']);
    $permission = LtsPermission::query()->where('key', 'cms.news.manage')->firstOrFail();
    $role->permissions()->attach($permission->getKey());
    $user = LtsUser::factory()->create();
    $user->roles()->attach($role->getKey());

    expect($user->hasPermission('cms.news.manage'))->toBeTrue()
        ->and($user->hasPermission('cms.pages.manage'))->toBeFalse()
        ->and(fn () => $role->delete())->toThrow(LogicException::class);

    expect($admin->hasPermission('lts-roles.manage'))->toBeTrue();
});

test('a Super Admin can create a custom role using only selected catalog permissions', function (): void {
    $admin = ltsUserWithRole('superadmin');
    $permission = LtsPermission::query()->where('key', 'dashboard.view')->firstOrFail();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($admin, 'lts')
        ->test(CreateLtsRole::class)
        ->fillForm([
            'name' => 'Competition Viewer',
            'key' => 'competition-viewer',
            'permission_groups' => [
                'dashboard' => [$permission->getKey()],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $role = LtsRole::query()->where('key', 'competition-viewer')->firstOrFail();

    expect($role->is_system)->toBeFalse()
        ->and($role->permissions()->pluck('key')->all())->toBe(['dashboard.view']);
});

test('the protected Super Admin system role cannot be deleted', function (): void {
    ltsUserWithRole('superadmin');
    $role = LtsRole::query()->where('key', 'superadmin')->firstOrFail();

    expect(fn () => $role->delete())->toThrow(LogicException::class);
});

test('bootstrap refuses to create a second active Super Admin', function (): void {
    ltsUserWithRole('superadmin');

    $this->artisan('lts:bootstrap-superadmin')
        ->expectsOutputToContain('An active LTS Super Admin already exists.')
        ->assertExitCode(1);

    expect(LtsUser::query()->whereHas('roles', fn ($query) => $query->where('lts_roles.key', 'superadmin'))->count())->toBe(1);
});

test('bootstrap creates the first LTS Super Admin through hidden password prompts', function (): void {
    $this->artisan('lts:bootstrap-superadmin')
        ->expectsQuestion('Super Admin name', 'First LTS Admin')
        ->expectsQuestion('Super Admin email', 'first-admin@lts.test')
        ->expectsQuestion('Password (minimum 12 characters)', 'CorrectHorseBattery12')
        ->expectsQuestion('Confirm password', 'CorrectHorseBattery12')
        ->expectsConfirmation('Create or attach the active LTS Super Admin account?', 'yes')
        ->expectsOutputToContain('Active LTS Super Admin provisioned.')
        ->doesntExpectOutputToContain('CorrectHorseBattery12')
        ->assertExitCode(0);

    $user = LtsUser::query()->where('email', 'first-admin@lts.test')->firstOrFail();
    $credentialsAccepted = Auth::guard('lts')->attempt([
        'email' => 'first-admin@lts.test',
        'password' => 'CorrectHorseBattery12',
    ]);

    expect($user->is_active)->toBeTrue()
        ->and($user->hasRole('superadmin'))->toBeTrue()
        ->and($user->password)->not->toBe('CorrectHorseBattery12')
        ->and($credentialsAccepted)->toBeTrue();
});

test('bootstrap can explicitly attach the protected role to an existing inactive LTS account', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->inactive()->create(['email' => 'existing-lts@lts.test']);

    $this->artisan('lts:bootstrap-superadmin')
        ->expectsQuestion('Super Admin name', 'Existing Operator')
        ->expectsQuestion('Super Admin email', 'existing-lts@lts.test')
        ->expectsConfirmation('Attach the protected Super Admin role to this existing LTS account and activate it?', 'yes')
        ->expectsQuestion('Password (minimum 12 characters)', 'CorrectHorseBattery12')
        ->expectsQuestion('Confirm password', 'CorrectHorseBattery12')
        ->expectsConfirmation('Create or attach the active LTS Super Admin account?', 'yes')
        ->expectsOutputToContain('Active LTS Super Admin provisioned.')
        ->assertExitCode(0);

    expect(LtsUser::query()->count())->toBe(1)
        ->and($user->fresh()->is_active)->toBeTrue()
        ->and($user->fresh()->hasRole('superadmin'))->toBeTrue();
});
