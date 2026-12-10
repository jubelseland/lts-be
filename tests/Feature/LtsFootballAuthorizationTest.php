<?php

use App\Models\Competition;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\LtsAuthorizationSynchronizer;

test('competition administrators can manage competitions and venues only in the LTS panel', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = footballUserForRole('competition-admin');

    $this->actingAs($actor, 'lts');

    foreach (['competitions', 'venues'] as $resource) {
        $this->get("/lts/{$resource}")->assertOk();
        $this->get("/lts/{$resource}/create")->assertOk();
    }

    foreach ([
        'competitions' => Competition::factory()->create(),
        'venues' => Venue::factory()->create(),
    ] as $resource => $record) {
        $this->get("/lts/{$resource}/{$record->getKey()}/edit")->assertOk();
    }

    $this->get('/platform/clubs')->assertNotFound();
    $this->get('/app/clubs')->assertNotFound();
    $this->get('/lts/clubs')->assertNotFound();
    $this->get('/lts/players')->assertNotFound();
    $this->get('/lts/player-transfers')->assertNotFound();
});

test('match operators can view competitions but cannot manage them', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = footballUserForRole('match-operator');

    $this->actingAs($actor, 'lts');

    $this->get('/lts/competitions')->assertOk();
    $this->get('/lts/competitions/create')->assertForbidden();

    $this->get('/lts/venues')->assertForbidden();
    $this->get('/lts/clubs')->assertNotFound();
    $this->get('/lts/players')->assertNotFound();
    $this->get('/lts/player-transfers')->assertNotFound();
});

test('content and finance roles cannot view competition resources', function (string $roleKey): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = footballUserForRole($roleKey);

    $this->actingAs($actor, 'lts')
        ->get('/lts/competitions')
        ->assertForbidden();
})->with(['content-admin', 'finance-admin']);

test('custom view permission is read only and management requires manage permission', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', 'competitions.view')->value('id'));
    $actor->roles()->attach($role->getKey());

    $this->actingAs($actor, 'lts')->get('/lts/competitions')->assertOk();
    $this->get('/lts/competitions/create')->assertForbidden();
});

function footballUserForRole(string $roleKey): LtsUser
{
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));

    return $actor;
}
