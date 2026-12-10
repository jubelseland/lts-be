<?php

use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Services\LtsAuthorizationSynchronizer;

it('searches tenants without caring about letter case', function (string $keyword): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $operator = LtsUser::factory()->create();
    $operator->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $match = Tenant::factory()->create(['name' => 'SSB Garuda Muda Jakarta', 'status' => 'active']);
    $other = Tenant::factory()->create(['name' => 'SSB Sriwijaya Putra', 'status' => 'active']);

    $this->actingAs($operator, 'lts')
        ->getJson(route('lts.tenant.switch-search', ['search' => $keyword]))
        ->assertOk()
        ->assertJsonFragment(['name' => $match->name])
        ->assertJsonMissing(['name' => $other->name]);
})->with(['Garuda', 'garuda', 'GARUDA', 'gArUdA muda']);
