<?php

use App\Support\LtsPermissionCatalog;

test('the LTS catalog grants each default role only its intended permissions', function (): void {
    $roles = LtsPermissionCatalog::roles();

    expect($roles['competition-admin']['permissions'])->toContain('players.verify', 'results.manage')
        ->and($roles['competition-admin']['permissions'])->not->toContain('cms.view', 'competition-finance.manage', 'lts-users.manage')
        ->and($roles['match-operator']['permissions'])->toContain('matches.manage', 'match-events.manage', 'results.manage')
        ->and($roles['match-operator']['permissions'])->not->toContain('regions.manage', 'cms.view', 'competition-finance.manage')
        ->and($roles['content-admin']['permissions'])->toContain('cms.news.manage', 'cms.pages.manage')
        ->and($roles['content-admin']['permissions'])->not->toContain('competition-finance.manage', 'lts-users.manage')
        ->and($roles['finance-admin']['permissions'])->toContain('competition-finance.view', 'competition-finance.manage')
        ->and($roles['finance-admin']['permissions'])->not->toContain('cms.view', 'lts-users.manage')
        ->and($roles['superadmin']['permissions'])->toBe(['*']);
});

test('the LTS catalog exposes the specified namespaced permission keys', function (): void {
    $permissions = array_column(LtsPermissionCatalog::permissions(), 'key');

    expect($permissions)->toContain(
        'dashboard.view',
        'clubs.manage',
        'players.verify',
        'match-events.manage',
        'competition-finance.manage',
        'lts-users.manage',
        'lts-roles.manage',
    )->and($permissions)->not->toContain('cms.galleries.manage')
        ->and(count($permissions))->toBe(34);
});
