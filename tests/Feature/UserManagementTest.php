<?php

use App\Filament\App\Resources\Users\Pages\ManageUsers;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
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

test('password recovery accepts uppercase account email', function (): void {
    $user = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'recovery@example.com',
    ]);

    $token = $this->postJson('/api/v1/auth/forgot-password', [
        'email' => 'RECOVERY@EXAMPLE.COM',
    ])->assertOk()->json('data.token');

    expect($token)->toBeString()->not->toBeEmpty();

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => 'RECOVERY@EXAMPLE.COM',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertOk();

    expect(Hash::check('newpassword123', $user->refresh()->password))->toBeTrue();
});
