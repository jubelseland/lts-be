<?php

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;

test('guest user sees masuk button linking to login on landing page', function (): void {
    $response = $this->get(route('home'))->assertSuccessful();

    $response->assertSee('Masuk')
        ->assertSee(url('/app/login'))
        ->assertDontSee('Masuk ke Dashboard');
});

test('authenticated user sees masuk ke dashboard button linking to dashboard on landing page', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    $response = $this->actingAs($user)->get(route('home'))->assertSuccessful();

    $response->assertSee('Masuk ke Dashboard')
        ->assertSee(url('/app'));
});

test('authenticated user sees lihat website button on dashboard page', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    $response = $this->actingAs($user)->get('/app/dashboard');

    $response->assertSuccessful()
        ->assertSee('Lihat Website')
        ->assertSee(url('/'));
});
