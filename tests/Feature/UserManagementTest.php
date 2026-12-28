<?php

use App\Filament\App\Resources\Roles\Pages\ManageRoles;
use App\Filament\App\Resources\Users\Pages\ManageUsers;
use App\Filament\App\Resources\Users\UserResource;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('user management hides the create user button', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->assertSeeHtml('user-create-button-hidden');
});

test('user management validates duplicate email within the current tenant', function (): void {
    User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'Existing@Example.com',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->callAction(CreateAction::class, [
            'email' => ' existing@example.com ',
            'password' => 'password123',
        ])
        ->assertHasFormErrors(['email' => 'Alamat email sudah digunakan oleh pengguna lain.']);

    expect(User::query()->where('tenant_id', $this->tenant->id)->whereRaw('LOWER(email) = ?', ['existing@example.com'])->count())
        ->toBe(1);
});

test('user management normalizes email before saving and validates password length', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->callAction(CreateAction::class, [
            'email' => '  New.User@Example.COM  ',
            'password' => 'short',
        ])
        ->assertHasFormErrors(['password' => 'min']);

    expect(User::query()->where('tenant_id', $this->tenant->id)->where('email', 'new.user@example.com')->exists())
        ->toBeFalse();

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->callAction(CreateAction::class, [
            'email' => '  New.User@Example.COM  ',
            'password' => 'password123',
        ])
        ->assertHasNoFormErrors();

    $user = User::query()->where('tenant_id', $this->tenant->id)->where('email', 'new.user@example.com')->first();

    expect($user)->toBeInstanceOf(User::class)
        ->and(Hash::check('password123', $user->password))->toBeTrue();
});

test('assigning a custom role without an official profile returns a handled notification', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $customRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_system' => false,
        'code' => 'custom_without_official',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->assertTableActionVisible('assignRole', $user)
        ->callAction(TestAction::make('assignRole')->table($user), [
            'role_id' => $customRole->id,
        ])
        ->assertNotified('Data Official diperlukan');

    expect($user->fresh()->roles()->whereKey($customRole->getKey())->exists())->toBeFalse();
});

test('user deletion protects the current account and allows removing another super admin', function (): void {
    $adminRole = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->firstOrFail();
    $otherSuperAdmin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherSuperAdmin->roles()->attach($adminRole);
    $seededSuperAdmin = User::query()
        ->where('tenant_id', $this->tenant->id)
        ->whereNotIn('id', [$this->admin->id, $otherSuperAdmin->id])
        ->whereHas('roles', fn (Builder $query): Builder => $query->where('roles.code', 'admin'))
        ->firstOrFail();
    $regularUser = User::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->admin);

    expect(UserResource::getEloquentQuery()->whereKey($this->admin->id)->firstOrFail()->relationLoaded('roles'))->toBeTrue();
    expect(fn (): ?bool => $this->admin->delete())
        ->toThrow(LogicException::class, 'Akun yang sedang login tidak dapat dihapus');

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->tap(function ($test) use ($otherSuperAdmin): void {
            $actions = collect($test->instance()->getTable()->getRecordActions())->keyBy(
                static fn (object $action): string => $action->getName(),
            );

            expect($actions['delete']->record($otherSuperAdmin)->getTooltip())->toBe('Hapus pengguna');
        })
        ->assertTableActionHidden('delete', $this->admin)
        ->assertTableActionVisible('delete', $otherSuperAdmin)
        ->assertTableActionEnabled('delete', $otherSuperAdmin)
        ->callAction(TestAction::make('delete')->table($otherSuperAdmin));

    expect(User::query()->find($otherSuperAdmin->id))->toBeNull();

    $seededSuperAdmin->roles()->detach($adminRole);

    $this->actingAs($regularUser);
    expect(fn (): ?bool => $this->admin->fresh()->delete())
        ->toThrow(LogicException::class, 'Super Admin terakhir tidak dapat dihapus');
});

test('user deletion removes personal notifications before deleting the account', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
    ]);

    $this->actingAs($this->admin);

    expect($user->delete())->toBeTrue()
        ->and(User::query()->find($user->id))->toBeNull()
        ->and(Notification::query()->find($notification->id))->toBeNull();
});

test('user deletion is disabled when the user owns protected business data', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $user->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->assertTableActionVisible('delete', $user)
        ->assertTableActionDisabled('delete', $user)
        ->tap(function ($test) use ($user): void {
            $actions = collect($test->instance()->getTable()->getRecordActions())->keyBy(
                static fn (object $action): string => $action->getName(),
            );

            expect($actions['delete']->record($user)->getTooltip())
                ->toContain('pembuat pengumuman');
        });

    expect($user->fresh()->deletionRestrictionMessage())
        ->toContain('pembuat pengumuman');
});

test('system roles cannot be deleted outside the dashboard action', function (): void {
    $systemRole = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_system', true)
        ->firstOrFail();

    expect(fn (): ?bool => $systemRole->delete())
        ->toThrow(LogicException::class, 'Peran sistem tidak dapat dihapus');
});

test('password recovery accepts uppercase account email', function (): void {
    $user = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'recovery@example.com',
    ]);

    NotificationFacade::fake();

    $this->postJson('/api/v1/auth/forgot-password', [
        'email' => 'RECOVERY@EXAMPLE.COM',
    ])->assertOk()->assertJsonPath('data', null);

    $code = sentPasswordResetCode('recovery@example.com');

    $accessToken = $user->createToken('before-password-reset')->plainTextToken;

    $this->withToken($accessToken)
        ->getJson('/api/v1/pwa/student/me')
        ->assertOk();

    $this->postJson('/api/v1/auth/reset-password', [
        'otp' => $code,
        'email' => 'RECOVERY@EXAMPLE.COM',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertOk();

    expect(Hash::check('newpassword123', $user->refresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);

    $this->app['auth']->forgetGuards();

    $this->withToken($accessToken)
        ->getJson('/api/v1/pwa/student/me')
        ->assertUnauthorized()
        ->assertJsonPath('error_code', 'UNAUTHENTICATED');
});

test('role list filters system type and whether roles are assigned to users', function (): void {
    $usedRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_system' => false,
        'code' => 'used_custom_role',
    ]);
    $unusedRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_system' => false,
        'code' => 'unused_custom_role',
    ]);
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $usedRole->users()->attach($user->id);

    Livewire::actingAs($this->admin)
        ->test(ManageRoles::class)
        ->assertTableFilterExists('is_system')
        ->assertTableFilterExists('usage')
        ->filterTable('is_system', '0')
        ->filterTable('usage', 'used')
        ->assertCanSeeTableRecords([$usedRole])
        ->assertCanNotSeeTableRecords([$unusedRole]);
});

test('user list filters by role, account status, and profile type', function (): void {
    $customRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_system' => false,
        'code' => 'employee_role',
    ]);
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole->users()->attach($employeeUser->id);

    $inactiveStudent = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => false,
    ]);
    $unprofiledUser = User::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->admin)
        ->test(ManageUsers::class)
        ->assertTableFilterExists('role')
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('profile_type')
        ->filterTable('role', $customRole->id)
        ->filterTable('is_active', '1')
        ->filterTable('profile_type', 'employee')
        ->assertCanSeeTableRecords([$employeeUser])
        ->assertCanNotSeeTableRecords([$inactiveStudent, $unprofiledUser]);
});
