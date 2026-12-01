<?php

use App\Filament\Lts\Resources\Players\PlayerResource;
use App\Filament\Lts\Resources\Players\RelationManagers\DocumentsRelationManager;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;

test('roster resource is registered only in the LTS panel', function (): void {
    $manager = rosterFilamentUser('rosters.manage');
    $this->actingAs($manager, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertOk();
    $this->get('/platform/rosters')->assertNotFound();
    $this->get('/app/rosters')->assertNotFound();

    expect(CompetitionRosterResource::getSlug())->toBe('rosters');
});

test('roster viewers can read the queue but cannot add players', function (): void {
    $viewer = rosterFilamentUser('rosters.view');
    $this->actingAs($viewer, 'lts');
    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertForbidden();
});

test('verification-only users can access the queue but cannot add players', function (): void {
    $verifier = rosterFilamentUser('rosters.verify');
    $this->actingAs($verifier, 'lts');
    expect(CompetitionRosterResource::canViewAny())->toBeTrue();
    $response = $this->get('/lts/rosters');
    expect($verifier->permissionNames())->toContain('rosters.verify')
        ->and($response->status())->toBe(200, (string) $response->headers->get('Location'));
    $this->get('/lts/rosters/create')->assertForbidden();
});

test('Task 04 Competition Admin bundle can manage the roster resource', function (): void {
    $admin = rosterFilamentSystemRoleUser('competition-admin');
    $this->actingAs($admin, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertOk();
});

test('Task 04 Match Operator bundle can view but cannot manage rosters', function (): void {
    $operator = rosterFilamentSystemRoleUser('match-operator');
    $this->actingAs($operator, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertForbidden();
});

test('Task 04 Content and Finance bundles cannot access rosters', function (string $roleKey): void {
    $user = rosterFilamentSystemRoleUser($roleKey);
    $this->actingAs($user, 'lts')->get('/lts/rosters')->assertForbidden();
})->with(['content-admin', 'finance-admin']);

test('player viewers do not see document metadata but roster verifiers can see supporting evidence', function (): void {
    $viewer = rosterFilamentUser('players.view');
    $this->actingAs($viewer, 'lts');

    expect(PlayerResource::getRelations())->not->toContain(DocumentsRelationManager::class);

    $verifier = rosterFilamentUser('rosters.verify');
    $this->actingAs($verifier, 'lts');

    expect(PlayerResource::getRelations())->toContain(DocumentsRelationManager::class);
});

function rosterFilamentUser(string $permissionKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permissionKey)->value('id'));
    $user->roles()->attach($role->getKey());

    return $user;
}

function rosterFilamentSystemRoleUser(string $roleKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::query()->where('key', $roleKey)->firstOrFail();
    $user->roles()->attach($role->getKey());

    return $user;
}
