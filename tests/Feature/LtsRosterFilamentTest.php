<?php

use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Players\PlayerResource;
use App\Filament\Lts\Resources\Players\RelationManagers\DocumentsRelationManager;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource\Widgets\CompetitionRosterSummaryStats;
use App\Filament\Lts\Resources\Rosters\Pages\ListCompetitionRosters;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionRosterService;
use App\Services\LtsAuthorizationSynchronizer;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('roster resource is registered only in the LTS panel and exposes no create page', function (): void {
    $manager = rosterFilamentUser('rosters.manage');
    $this->actingAs($manager, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertNotFound();
    $this->get('/platform/rosters')->assertNotFound();
    $this->get('/app/rosters')->assertNotFound();

    expect(CompetitionRosterResource::getSlug())->toBe('rosters');
});

test('roster viewers can read the queue but cannot add players', function (): void {
    $viewer = rosterFilamentUser('rosters.view');
    $this->actingAs($viewer, 'lts');
    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertNotFound();

    expect(CompetitionRosterResource::canCreate())->toBeFalse();
});

test('verification-only users can access the queue but cannot add players', function (): void {
    $verifier = rosterFilamentUser('rosters.verify');
    $this->actingAs($verifier, 'lts');
    expect(CompetitionRosterResource::canViewAny())->toBeTrue();
    $response = $this->get('/lts/rosters');
    expect($verifier->permissionNames())->toContain('rosters.verify')
        ->and($response->status())->toBe(200, (string) $response->headers->get('Location'));
    $this->get('/lts/rosters/create')->assertNotFound();

    expect(CompetitionRosterResource::canCreate())->toBeFalse();
});

test('Task 04 Competition Admin bundle can manage the roster resource', function (): void {
    $admin = rosterFilamentSystemRoleUser('competition-admin');
    $this->actingAs($admin, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertNotFound();

    expect(CompetitionRosterResource::canCreate())->toBeTrue();
});

test('Task 04 Match Operator bundle can view but cannot manage rosters', function (): void {
    $operator = rosterFilamentSystemRoleUser('match-operator');
    $this->actingAs($operator, 'lts');

    $this->get('/lts/rosters')->assertOk();
    $this->get('/lts/rosters/create')->assertNotFound();

    expect(CompetitionRosterResource::canCreate())->toBeFalse();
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

test('roster table defaults to the current month, supports year and date range filtering, and auto-applies filters', function (): void {
    $now = CarbonImmutable::create(2026, 12, 6, 10, 0, 0);
    CarbonImmutable::setTestNow($now);

    try {
        $admin = rosterFilamentSystemRoleUser('competition-admin');
        $this->actingAs($admin, 'lts');
        Filament::setCurrentPanel(Filament::getPanel('lts'));

        $entry = rosterFilamentEntry();
        $olderReviewedCurrentMonthRoster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'created_at' => $now->subDays(3),
        ]);
        $olderReviewedCurrentMonthRoster->authorizeLifecycleTransition();
        $olderReviewedCurrentMonthRoster->forceFill([
            'status' => CompetitionRosterStatus::Verified,
            'reviewed_at' => $now->subDays(2),
        ])->save();

        $currentMonthRoster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'created_at' => $now->subHour(),
        ]);
        $previousMonthRoster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'created_at' => $now->subMonth()->startOfMonth()->addDays(10),
        ]);
        $previousMonthRoster->authorizeLifecycleTransition();
        $previousMonthRoster->forceFill([
            'status' => CompetitionRosterStatus::Verified,
            'reviewed_at' => CarbonImmutable::create(2026, 11, 30, 15, 38, 0),
        ])->save();

        $previousYearRoster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'created_at' => CarbonImmutable::create(2025, 8, 15, 9, 0, 0),
        ]);
        $previousYearRoster->authorizeLifecycleTransition();
        $previousYearRoster->forceFill([
            'status' => CompetitionRosterStatus::Verified,
            'reviewed_at' => CarbonImmutable::create(2025, 8, 15, 10, 0, 0),
        ])->save();

        $component = Livewire::actingAs($admin, 'lts')
            ->test(ListCompetitionRosters::class)
            ->assertDontSee('Terapkan filter')
            ->assertSee('SSB')
            ->assertSee('Ringkasan roster kompetisi')
            ->assertCanSeeTableRecords([$currentMonthRoster, $olderReviewedCurrentMonthRoster], inOrder: true)
            ->assertCanNotSeeTableRecords([$previousMonthRoster, $previousYearRoster]);

        $html = $component->html();
        expect(mb_strpos($html, 'Filter periode'))->toBeLessThan(mb_strpos($html, 'Ringkasan roster kompetisi'))
            ->and(mb_strpos($html, 'Ringkasan roster kompetisi'))->toBeLessThan(mb_strpos($html, '<table'));

        $table = $component->instance()->getTable();

        expect($table->hasDeferredFilters())->toBeFalse()
            ->and($table->getFilter('tenant')?->getLabel())->toBe('SSB');

        // Default current-month summary stats show 2 rosters in December 2026
        expect($html)->toContain('2');

        $component
            ->set('tableFilters.period', [
                'mode' => 'month',
                'month' => '11',
                'year' => '2026',
            ])
            ->assertCanSeeTableRecords([$previousMonthRoster])
            ->assertCanNotSeeTableRecords([$currentMonthRoster, $previousYearRoster]);

        // Switching to November 2026 narrows summary cards to 1 roster
        $novemberStats = Livewire::actingAs($admin, 'lts')
            ->test(CompetitionRosterSummaryStats::class, [
                'tableFilters' => [
                    'period' => [
                        'mode' => 'month',
                        'month' => '11',
                        'year' => '2026',
                    ],
                ],
            ]);
        expect($novemberStats->html())->not->toContain('>2<')
            ->and($novemberStats->html())->toContain('1');

        $component
            ->set('tableFilters.period', [
                'mode' => 'year',
                'year' => '2026',
            ])
            ->assertCanSeeTableRecords([$currentMonthRoster, $previousMonthRoster])
            ->assertCanNotSeeTableRecords([$previousYearRoster]);

        $component
            ->set('tableFilters.period', [
                'mode' => 'custom',
                'date_from' => '2025-08-01',
                'date_until' => '2025-08-31',
            ])
            ->assertCanSeeTableRecords([$previousYearRoster])
            ->assertCanNotSeeTableRecords([$currentMonthRoster, $previousMonthRoster]);

        $component
            ->set('tableFilters.period', [
                'mode' => 'all',
            ])
            ->assertCanSeeTableRecords([$currentMonthRoster, $previousMonthRoster, $previousYearRoster]);
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('withdraw and eligibility actions render as icon buttons with informative tooltips', function (): void {
    $admin = rosterFilamentSystemRoleUser('competition-admin');
    $this->actingAs($admin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $roster = CompetitionRoster::factory()->create([
        'competition_entry_id' => rosterFilamentEntry()->getKey(),
    ]);

    $component = Livewire::actingAs($admin, 'lts')
        ->test(ListCompetitionRosters::class);

    $table = $component->instance()->getTable();
    $withdrawAction = $table->getAction('withdraw')->record($roster);
    $eligibilityAction = $table->getAction('eligibility')->record($roster);

    expect($withdrawAction->isIconButton())->toBeTrue()
        ->and($withdrawAction->getIcon())->toBe(Heroicon::OutlinedArrowUturnLeft)
        ->and($withdrawAction->getTooltip())->toContain('Tarik roster')
        ->and($eligibilityAction->isIconButton())->toBeTrue()
        ->and($eligibilityAction->getIcon())->toBe(Heroicon::OutlinedShieldCheck)
        ->and($eligibilityAction->getTooltip())->toContain('Cek kelayakan');
});

test('verifying, rejecting and withdrawing a roster confirm success', function (string $action, array $data, string $title): void {
    $admin = rosterFilamentSystemRoleUser('superadmin');
    $this->actingAs($admin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $roster = CompetitionRoster::factory()->create(['competition_entry_id' => rosterFilamentEntry()->getKey()]);
    $this->mock(CompetitionRosterService::class)->shouldReceive($action)->once()->andReturn($roster);

    Livewire::actingAs($admin, 'lts')->test(ListCompetitionRosters::class)
        ->callAction(TestAction::make($action)->table($roster), $data)
        ->assertHasNoActionErrors()
        ->assertNotified($title);
})->with([
    'verify' => ['verify', [], 'Roster diverifikasi'],
    'reject' => ['reject', ['rejection_reason' => 'Dokumen tidak sesuai'], 'Roster ditolak'],
    'withdraw' => ['withdraw', ['withdrawal_reason' => 'Pemain cedera'], 'Roster ditarik'],
]);

test('a roster action the service refuses is explained instead of doing nothing', function (string $action, array $data, string $title): void {
    $admin = rosterFilamentSystemRoleUser('superadmin');
    $this->actingAs($admin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $roster = CompetitionRoster::factory()->create(['competition_entry_id' => rosterFilamentEntry()->getKey()]);
    $this->mock(CompetitionRosterService::class)->shouldReceive($action)->once()
        ->andThrow(ValidationException::withMessages(['status' => 'Roster ini sudah diproses admin lain.']));

    Livewire::actingAs($admin, 'lts')->test(ListCompetitionRosters::class)
        ->callAction(TestAction::make($action)->table($roster), $data)
        ->assertNotified($title);
})->with([
    'verify' => ['verify', [], 'Roster tidak dapat diverifikasi'],
    'reject' => ['reject', ['rejection_reason' => 'Dokumen tidak sesuai'], 'Roster tidak dapat ditolak'],
    'withdraw' => ['withdraw', ['withdrawal_reason' => 'Pemain cedera'], 'Roster tidak dapat ditarik'],
]);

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

function rosterFilamentEntry(): CompetitionEntry
{
    $tenant = Tenant::factory()->create();
    $team = TournamentTeam::factory()->create([
        'tenant_id' => $tenant->getKey(),
    ]);
    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $category = CompetitionCategory::factory()->create([
        'competition_id' => $competition->getKey(),
    ]);

    return CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]);
}
