<?php

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
});

test('scholarship management uses the Indonesian create label', function (): void {
    $this->get('/app/scholarships')
        ->assertOk()
        ->assertSee('Buat Beasiswa')
        ->assertDontSee('New Beasiswa');
});
