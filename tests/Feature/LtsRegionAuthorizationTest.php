<?php

use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;

function ltsRegionUserWithRole(string $roleKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));

    return $user;
}

test('an LTS viewer can read region pages but cannot create or edit them', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $viewerRole = LtsRole::factory()->create(['key' => 'region-viewer']);
    $viewerRole->permissions()->attach(LtsPermission::query()->where('key', 'regions.view')->value('id'));
    $viewer = LtsUser::factory()->create();
    $viewer->roles()->attach($viewerRole->getKey());

    $this->actingAs($viewer, 'lts')->get('/lts/regions')->assertOk();
    $this->actingAs($viewer, 'lts')->get('/lts/regions/create')->assertForbidden();
    $this->actingAs($viewer, 'lts')->get('/lts/zones/create')->assertForbidden();
});

test('Competition Admin can manage LTS regions and zones', function (): void {
    $manager = ltsRegionUserWithRole('competition-admin');
    $this->actingAs($manager, 'lts')->get('/lts/regions/create')->assertOk();

    $this->get('/lts/zones/create')->assertOk();
});

test('LTS Super Admin can manage LTS regions and zones', function (): void {
    $admin = ltsRegionUserWithRole('superadmin');
    $this->actingAs($admin, 'lts')->get('/lts/regions/create')->assertOk();
    $this->get('/lts/zones/create')->assertOk();
});

test('Match Operator cannot read or manage LTS regions and zones', function (): void {
    $operator = ltsRegionUserWithRole('match-operator');
    $this->actingAs($operator, 'lts')->get('/lts/regions')->assertForbidden();

    $this->get('/lts/zones')->assertForbidden();
});

test('Content Admin cannot read or manage LTS regions and zones', function (): void {
    $this->actingAs(ltsRegionUserWithRole('content-admin'), 'lts')
        ->get('/lts/zones')->assertForbidden();
});

test('Finance Admin cannot read or manage LTS regions and zones', function (): void {
    $this->actingAs(ltsRegionUserWithRole('finance-admin'), 'lts')
        ->get('/lts/regions')->assertForbidden();
});
