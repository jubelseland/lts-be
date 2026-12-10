<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\CompetitionAgeGroups\CompetitionAgeGroupResource;
use App\Filament\Lts\Resources\CompetitionAgeGroups\Pages\ListCompetitionAgeGroups;
use App\Filament\Lts\Resources\Competitions\Pages\CreateCompetition;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CompetitionEntriesRelationManager;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionTemplate;
use App\Models\LtsRegion;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionCategoryEntryCapacity;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('LTS admins create and edit a competition by selecting only its zone', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $firstRegion = LtsRegion::query()->create(['name' => 'Bandung Raya', 'is_active' => true]);
    $secondRegion = LtsRegion::query()->create(['name' => 'Jakarta Raya', 'is_active' => true]);
    $firstZone = LtsZone::query()->create([
        'lts_region_id' => $firstRegion->getKey(),
        'name' => 'Zona Bandung',
        'is_active' => true,
    ]);
    $secondZone = LtsZone::query()->create([
        'lts_region_id' => $secondRegion->getKey(),
        'name' => 'Zona Jakarta',
        'is_active' => true,
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CreateCompetition::class)
        ->assertFormFieldExists('lts_zone_id')
        ->assertFormFieldDoesNotExist('lts_region_id')
        ->fillForm([
            'name' => 'Liga Zona Bandung',
            'season_label' => '2026',
            'type' => CompetitionType::League->value,
            'lts_zone_id' => $firstZone->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $competition = Competition::query()->where('name', 'Liga Zona Bandung')->firstOrFail();

    expect($competition->lts_zone_id)->toBe($firstZone->getKey())
        ->and($competition->lts_region_id)->toBe($firstRegion->getKey());

    Livewire::actingAs($user, 'lts')
        ->test(EditCompetition::class, ['record' => $competition->getKey()])
        ->assertFormSet(['lts_zone_id' => $firstZone->getKey()])
        ->assertSee('Zona Bandung — Bandung Raya')
        ->fillForm(['lts_zone_id' => $secondZone->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    $competition->refresh();

    expect($competition->lts_zone_id)->toBe($secondZone->getKey())
        ->and($competition->lts_region_id)->toBe($secondRegion->getKey());

    $secondZone->update(['is_active' => false]);

    Livewire::actingAs($user, 'lts')
        ->test(EditCompetition::class, ['record' => $competition->getKey()])
        ->assertFormSet(['lts_zone_id' => $secondZone->getKey()])
        ->assertSee('Zona Jakarta — Jakarta Raya')
        ->assertSee('Kompetisi Zona Nasional')
        ->fillForm(['lts_zone_id' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    $competition->refresh();

    expect($competition->lts_zone_id)->toBeNull()
        ->and($competition->lts_region_id)->toBeNull();
});

test('competition categories relation manager does not expose create group or create round actions', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12']);
    CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'code' => 'U12',
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->assertTableActionDoesNotExist('createGroup')
        ->assertTableActionDoesNotExist('createRound')
        ->assertDontSee('Buat grup')
        ->assertDontSee('Buat babak');
});

test('competition category roster size supports presets, manual input, and empty or zero as unlimited', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $u10 = CompetitionAgeGroup::factory()->create(['age' => 10, 'name' => 'U10', 'is_active' => true]);
    $u12 = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $u14 = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);

    $manager = Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ]);

    $manager->callTableAction('create', data: [
        'competition_age_group_ids' => [$u10->getKey(), $u12->getKey()],
        'sort_order' => 1,
        'max_roster_size_preset' => '18',
    ])->assertHasNoTableActionErrors();

    $u10Category = CompetitionCategory::query()
        ->where('competition_id', $competition->getKey())
        ->where('competition_age_group_id', $u10->getKey())
        ->firstOrFail();
    $u12Category = CompetitionCategory::query()
        ->where('competition_id', $competition->getKey())
        ->where('competition_age_group_id', $u12->getKey())
        ->firstOrFail();

    expect($u10Category->code)->toBe('U10')
        ->and($u10Category->sort_order)->toBe(1)
        ->and($u10Category->max_roster_size)->toBe(18)
        ->and($u12Category->code)->toBe('U12')
        ->and($u12Category->sort_order)->toBe(2)
        ->and($u12Category->max_roster_size)->toBe(18);

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->callTableAction('create', data: [
            'competition_age_group_ids' => [$u12->getKey()],
        ])
        ->assertHasTableActionErrors(['competition_age_group_ids']);

    $manager->mountTableAction('edit', $u12Category)
        ->assertTableActionDataSet([
            'max_roster_size_preset' => '18',
            'max_roster_size' => 18,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $manager->callTableAction('edit', $u12Category, data: [
        'max_roster_size_preset' => 'custom',
        'max_roster_size' => 28,
    ])->assertHasNoTableActionErrors();

    expect($u12Category->fresh()->max_roster_size)->toBe(28);

    $manager->mountTableAction('edit', $u12Category)
        ->assertTableActionDataSet([
            'max_roster_size_preset' => 'custom',
            'max_roster_size' => 28,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $manager->callTableAction('edit', $u12Category, data: [
        'max_roster_size_preset' => 'custom',
        'max_roster_size' => 0,
    ])->assertHasNoTableActionErrors();

    expect($u12Category->fresh()->max_roster_size)->toBeNull();

    $manager->callTableAction('create', data: [
        'competition_age_group_ids' => [$u14->getKey()],
        'max_roster_size_preset' => 'custom',
        'max_roster_size' => '',
    ])->assertHasNoTableActionErrors();

    $u14Category = CompetitionCategory::query()
        ->where('competition_id', $competition->getKey())
        ->where('competition_age_group_id', $u14->getKey())
        ->firstOrFail();

    expect($u14Category->max_roster_size)->toBeNull();

    $manager->mountTableAction('edit', $u14Category)
        ->assertTableActionDataSet([
            'max_roster_size_preset' => 'unlimited',
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();
});

test('league category supports optional team limit presets, manual input, and unlimited capacity while cup preserves power-of-two requirement', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $league = Competition::factory()->create(['type' => CompetitionType::League]);
    $u12 = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $u14 = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);

    $leagueManager = Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $league,
            'pageClass' => EditCompetition::class,
        ]);

    $leagueManager->callTableAction('create', data: [
        'competition_age_group_ids' => [$u12->getKey()],
        'team_limit_preset' => '12',
    ])->assertHasNoTableActionErrors();

    $u12Category = CompetitionCategory::query()
        ->where('competition_id', $league->getKey())
        ->where('competition_age_group_id', $u12->getKey())
        ->firstOrFail();

    expect($u12Category->team_limit)->toBe(12);

    $leagueManager->mountTableAction('edit', $u12Category)
        ->assertTableActionDataSet([
            'team_limit_preset' => '12',
            'team_limit' => 12,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $leagueManager->callTableAction('edit', $u12Category, data: [
        'team_limit_preset' => 'custom',
        'team_limit' => 24,
    ])->assertHasNoTableActionErrors();

    expect($u12Category->fresh()->team_limit)->toBe(24);

    $leagueManager->mountTableAction('edit', $u12Category)
        ->assertTableActionDataSet([
            'team_limit_preset' => 'custom',
            'team_limit' => 24,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $leagueManager->callTableAction('edit', $u12Category, data: [
        'team_limit_preset' => 'custom',
        'team_limit' => 0,
    ])->assertHasNoTableActionErrors();

    expect($u12Category->fresh()->team_limit)->toBeNull();

    $leagueManager->callTableAction('create', data: [
        'competition_age_group_ids' => [$u14->getKey()],
        'team_limit_preset' => 'custom',
        'team_limit' => '',
    ])->assertHasNoTableActionErrors();

    $u14Category = CompetitionCategory::query()
        ->where('competition_id', $league->getKey())
        ->where('competition_age_group_id', $u14->getKey())
        ->firstOrFail();

    expect($u14Category->team_limit)->toBeNull();

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $league,
            'pageClass' => EditCompetition::class,
        ])
        ->callTableAction('edit', $u14Category, data: [
            'team_limit_preset' => 'custom',
            'team_limit' => 1,
        ])
        ->assertHasTableActionErrors(['team_limit']);

    expect(fn () => $u14Category->update(['team_limit' => 1]))->toThrow(ValidationException::class);
    $u14Category->refresh();

    $capacity = app(CompetitionCategoryEntryCapacity::class);

    $createEntry = function (CompetitionCategory $category): void {
        $tenant = Tenant::factory()->create();
        $team = TournamentTeam::factory()->for($tenant)->create();

        CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
    };

    foreach (range(1, 9) as $index) {
        $createEntry($u14Category);
    }

    expect($capacity->limitFor($u14Category))->toBeNull()
        ->and($capacity->hasAvailableSlots($u14Category))->toBeTrue();

    $u12Category->update(['team_limit' => 10]);

    foreach (range(1, 9) as $index) {
        $createEntry($u12Category);
    }

    expect($capacity->limitFor($u12Category))->toBe(10)
        ->and($capacity->hasAvailableSlots($u12Category))->toBeTrue();

    $createEntry($u12Category);

    expect($capacity->hasAvailableSlots($u12Category))->toBeFalse();
    expect(fn () => $capacity->assertSsbCanBeAssigned($u12Category, Tenant::factory()->create()->getKey()))
        ->toThrow(ValidationException::class);

    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $cupTemplate = CompetitionTemplate::query()->create([
        'name' => 'Knockout Single',
        'key' => CompetitionTemplate::CUP_SINGLE_MATCH,
        'format' => CompetitionTemplateFormat::SingleMatch,
        'description' => 'Template knockout satu pertandingan.',
        'is_active' => true,
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $cup,
            'pageClass' => EditCompetition::class,
        ])
        ->callTableAction('create', data: [
            'competition_age_group_ids' => [$u12->getKey()],
            'competition_template_id' => $cupTemplate->getKey(),
        ])
        ->assertHasTableActionErrors(['team_limit_preset']);

    $cupManager = Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $cup,
            'pageClass' => EditCompetition::class,
        ]);

    $cupManager->callTableAction('create', data: [
        'competition_age_group_ids' => [$u12->getKey()],
        'competition_template_id' => $cupTemplate->getKey(),
        'team_limit_preset' => '16',
    ])->assertHasNoTableActionErrors();

    $cupCategory = CompetitionCategory::query()
        ->where('competition_id', $cup->getKey())
        ->where('competition_age_group_id', $u12->getKey())
        ->firstOrFail();

    expect($cupCategory->team_limit)->toBe(16);

    $cupManager->mountTableAction('edit', $cupCategory)
        ->assertTableActionDataSet([
            'team_limit_preset' => '16',
            'team_limit' => 16,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();
});

test('assign SSB modal preloads all eligible SSBs and teams while keeping search enabled', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
        'lts_zone_id' => null,
        'lts_region_id' => null,
    ]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'code' => 'U14',
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $createEligibleTenantTeam = function (string $tenantName, string $teamName): array {
        $tenant = Tenant::factory()->create(['name' => $tenantName, 'status' => 'active']);
        $admin = User::factory()->create(['tenant_id' => $tenant->getKey()]);
        $role = Role::query()->create(['tenant_id' => $tenant->getKey(), 'code' => 'admin', 'name' => 'Admin', 'is_system' => true]);
        $admin->roles()->attach($role->getKey());

        $ageClass = AgeClass::query()->create([
            'tenant_id' => $tenant->getKey(),
            'code' => 'U14',
            'name' => 'U14',
            'age' => 14,
            'is_active' => true,
        ]);
        $squad = Squad::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Skuad U14']);
        $student = Student::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'birth_date' => now()->subYears(14)->toDateString(),
            'registration_status' => 'accepted',
            'player_status' => 'active',
        ]);
        StudentSquadMembership::query()->create([
            'tenant_id' => $tenant->getKey(),
            'student_id' => $student->getKey(),
            'squad_id' => $squad->getKey(),
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => null,
            'status' => StudentSquadMembership::STATUS_ACTIVE,
            'source' => 'manual',
        ]);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'squad_id' => $squad->getKey(), 'name' => $teamName]);
        TournamentRoster::query()->create([
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'student_id' => $student->getKey(),
            'assigned_by' => $admin->getKey(),
            'assigned_at' => now(),
        ]);

        return [$tenant, $team];
    };

    [$firstTenant, $firstTeam] = $createEligibleTenantTeam('SSB Nusantara Muda', 'Nusantara U14');
    [$secondTenant, $secondTeam] = $createEligibleTenantTeam('SSB Garuda Sakti', 'Garuda U14');
    $createEligibleTenantTeam('SSB Tanpa Roster Cocok', 'Cadangan U14');
    TournamentRoster::query()->where('tournament_team_id', TournamentTeam::query()->where('name', 'Cadangan U14')->value('id'))->delete();

    $manager = Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->mountTableAction('assignSsb')
        ->set('mountedActions.0.data.competition_category_id', $category->getKey());

    $partialHtml = implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
    expect($partialHtml)
        ->toContain('SSB Nusantara Muda')
        ->toContain('SSB Garuda Sakti')
        ->toContain('Nusantara U14')
        ->toContain('Garuda U14')
        ->not->toContain('Cadangan U14');

    $manager
        ->set('mountedActions.0.data.tournament_team_ids', [$firstTeam->getKey(), $secondTeam->getKey()])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertNotified('2 SSB berhasil didaftarkan ke kategori');

    expect(CompetitionEntry::query()
        ->where('competition_category_id', $category->getKey())
        ->whereIn('tenant_id', [$firstTenant->getKey(), $secondTenant->getKey()])
        ->whereIn('tournament_team_id', [$firstTeam->getKey(), $secondTeam->getKey()])
        ->count())->toBe(2);
});

test('assign SSB can select every eligible SSB at once but never beyond the category quota', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'lts_zone_id' => null, 'lts_region_id' => null]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'code' => 'U14',
        'is_active' => true,
        'registration_fee' => 0,
        'team_limit' => 2,
    ]);

    $teams = collect(['Alfa', 'Bravo', 'Charlie'])->map(function (string $name) use ($ageGroup): TournamentTeam {
        $tenant = Tenant::factory()->create(['name' => 'SSB ' . $name, 'status' => 'active']);
        $ageClass = AgeClass::query()->create(['tenant_id' => $tenant->getKey(), 'code' => 'U14', 'name' => 'U14', 'age' => $ageGroup->age, 'is_active' => true]);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => $name . ' U14']);
        $student = Student::factory()->create(['tenant_id' => $tenant->getKey(), 'birth_date' => now()->subYears(14)->toDateString(), 'registration_status' => 'accepted', 'player_status' => 'active']);
        TournamentRoster::query()->create([
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'student_id' => $student->getKey(),
            'assigned_by' => User::factory()->create(['tenant_id' => $tenant->getKey()])->getKey(),
            'assigned_at' => now(),
        ]);

        return $team;
    });

    $manager = Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->mountTableAction('assignSsb')
        ->set('mountedActions.0.data.competition_category_id', $category->getKey())
        ->set('mountedActions.0.data.select_all', true);

    expect($manager->get('mountedActions.0.data.tournament_team_ids'))->toHaveCount(2);

    $manager
        ->set('mountedActions.0.data.tournament_team_ids', $teams->pluck('id')->all())
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['tournament_team_ids']);

    expect(CompetitionEntry::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});

test('assign SSB shows the category quota and blocks a stale selection that exceeds the remaining quota', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'lts_zone_id' => null, 'lts_region_id' => null]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'code' => 'U14',
        'is_active' => true,
        'registration_fee' => 0,
        'team_limit' => 2,
    ]);

    $teams = collect(['Alfa', 'Bravo', 'Charlie'])->map(function (string $name) use ($ageGroup): TournamentTeam {
        $tenant = Tenant::factory()->create(['name' => 'SSB ' . $name, 'status' => 'active']);
        $ageClass = AgeClass::query()->create(['tenant_id' => $tenant->getKey(), 'code' => 'U14', 'name' => 'U14', 'age' => $ageGroup->age, 'is_active' => true]);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => $name . ' U14']);
        $student = Student::factory()->create(['tenant_id' => $tenant->getKey(), 'birth_date' => now()->subYears(14)->toDateString(), 'registration_status' => 'accepted', 'player_status' => 'active']);
        TournamentRoster::query()->create([
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'student_id' => $student->getKey(),
            'assigned_by' => User::factory()->create(['tenant_id' => $tenant->getKey()])->getKey(),
            'assigned_at' => now(),
        ]);

        return $team;
    });

    $manager = Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->mountTableAction('assignSsb')
        ->set('mountedActions.0.data.competition_category_id', $category->getKey())
        ->assertMountedActionModalSee('Batas kategori 2 SSB: terdaftar 0, sisa 2.')
        ->set('mountedActions.0.data.tournament_team_ids', $teams->take(2)->pluck('id')->all());

    $otherTenant = Tenant::factory()->create(['status' => 'active']);
    CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $otherTenant->getKey(),
        'tournament_team_id' => TournamentTeam::factory()->create(['tenant_id' => $otherTenant->getKey()])->getKey(),
    ]);

    $manager->callMountedTableAction()->assertHasTableActionErrors(['tournament_team_ids']);

    expect(CompetitionEntry::query()->where('competition_category_id', $category->getKey())->count())->toBe(1);
});

test('assign SSB registers the valid teams and reports the ones that fail', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'lts_zone_id' => null, 'lts_region_id' => null]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'code' => 'U14',
        'is_active' => true,
        'registration_fee' => 0,
    ]);

    $makeTeam = function (string $name, bool $matchingStudent) use ($ageGroup): TournamentTeam {
        $tenant = Tenant::factory()->create(['name' => 'SSB ' . $name, 'status' => 'active']);
        $ageClass = AgeClass::query()->create(['tenant_id' => $tenant->getKey(), 'code' => 'U14', 'name' => 'U14', 'age' => $ageGroup->age, 'is_active' => true]);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => $name . ' U14']);
        $student = Student::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'birth_date' => now()->subYears($matchingStudent ? 14 : 9)->toDateString(),
            'registration_status' => 'accepted',
            'player_status' => 'active',
        ]);
        TournamentRoster::query()->create([
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'student_id' => $student->getKey(),
            'assigned_by' => User::factory()->create(['tenant_id' => $tenant->getKey()])->getKey(),
            'assigned_at' => now(),
        ]);

        return $team;
    };

    $good = $makeTeam('Baik', true);
    $bad = $makeTeam('Salah Usia', false);

    Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->mountTableAction('assignSsb')
        ->set('mountedActions.0.data.competition_category_id', $category->getKey())
        ->set('mountedActions.0.data.tournament_team_ids', [$good->getKey(), $bad->getKey()])
        ->callMountedTableAction()
        ->assertNotified('1 SSB berhasil didaftarkan, 1 gagal');

    expect(CompetitionEntry::query()->where('competition_category_id', $category->getKey())->pluck('tournament_team_id')->all())
        ->toBe([$good->getKey()]);
});

test('competition age groups use modal actions and inactive age groups are excluded from category dropdowns', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    expect(array_keys(CompetitionAgeGroupResource::getPages()))->toBe(['index']);

    Livewire::actingAs($user, 'lts')
        ->test(ListCompetitionAgeGroups::class)
        ->callAction('create', data: [
            'name' => 'U-18',
            'age' => 18,
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $inactiveAgeGroup = CompetitionAgeGroup::query()->where('name', 'U-18')->firstOrFail();

    Livewire::actingAs($user, 'lts')
        ->test(ListCompetitionAgeGroups::class)
        ->callTableAction('edit', record: $inactiveAgeGroup, data: [
            'name' => 'U-18',
            'age' => 18,
            'is_active' => false,
        ])
        ->assertHasNoTableActionErrors();

    expect($inactiveAgeGroup->fresh()->is_active)->toBeFalse();

    $activeAgeGroup = CompetitionAgeGroup::factory()->create([
        'name' => 'U-12',
        'age' => 12,
        'is_active' => true,
    ]);

    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $template = CompetitionTemplate::factory()->create([
        'format' => CompetitionTemplateFormat::LeagueSingleRound,
    ]);

    $categoriesManager = Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->mountTableAction('create');

    $modalHtml = implode("\n", $categoriesManager->effects['partials'] ?? []) . "\n" . $categoriesManager->html();
    expect($modalHtml)
        ->toContain('U-12')
        ->not->toContain('U-18');

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->callTableAction('create', data: [
            'competition_age_group_ids' => [$inactiveAgeGroup->getKey()],
            'competition_template_id' => $template->getKey(),
        ])
        ->assertHasTableActionErrors(['competition_age_group_ids.0']);

    Livewire::actingAs($user, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $competition,
            'pageClass' => EditCompetition::class,
        ])
        ->callTableAction('create', data: [
            'competition_age_group_ids' => [$activeAgeGroup->getKey()],
            'competition_template_id' => $template->getKey(),
        ])
        ->assertHasNoTableActionErrors();

    expect(CompetitionCategory::query()
        ->where('competition_id', $competition->getKey())
        ->where('competition_age_group_id', $activeAgeGroup->getKey())
        ->exists())->toBeTrue();
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});

test('assign SSB is only offered for free categories and can accept the entries right away', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'lts_zone_id' => null, 'lts_region_id' => null]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $paidAgeGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    $freeAgeGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $paid = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $paidAgeGroup->getKey(), 'code' => 'U12', 'is_active' => true, 'registration_fee' => 250000, 'team_limit' => null,
    ]);
    $free = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $freeAgeGroup->getKey(), 'code' => 'U14', 'is_active' => true, 'registration_fee' => 0, 'team_limit' => null,
    ]);

    $tenant = Tenant::factory()->create(['name' => 'SSB Delta', 'status' => 'active']);
    $ageClass = AgeClass::query()->create(['tenant_id' => $tenant->getKey(), 'code' => 'U14', 'name' => 'U14', 'age' => 14, 'is_active' => true]);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'age_class_id' => $ageClass->getKey(), 'name' => 'Delta U14']);
    $student = Student::factory()->create(['tenant_id' => $tenant->getKey(), 'birth_date' => now()->subYears(14)->toDateString(), 'registration_status' => 'accepted', 'player_status' => 'active']);
    TournamentRoster::query()->create([
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'student_id' => $student->getKey(),
        'assigned_by' => User::factory()->create(['tenant_id' => $tenant->getKey()])->getKey(),
        'assigned_at' => now(),
    ]);

    $manager = Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->assertTableActionVisible('assignSsb')
        ->mountTableAction('assignSsb')
        ->assertSet('mountedActions.0.data.auto_approve', true)
        ->fillForm(['competition_category_id' => $paid->getKey(), 'tournament_team_ids' => [$team->getKey()]])
        ->callMountedTableAction()
        ->assertHasTableActionErrors(['competition_category_id']);

    expect(CompetitionEntry::query()->count())->toBe(0);

    $manager
        ->fillForm(['competition_category_id' => $free->getKey(), 'tournament_team_ids' => [$team->getKey()]])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect(CompetitionEntry::query()->where('tournament_team_id', $team->getKey())->firstOrFail()->status)->toBe(CompetitionEntryStatus::Approved);
});

test('assign SSB is hidden for a competition whose categories are all paid', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'lts_zone_id' => null, 'lts_region_id' => null]);
    $competition->authorizeLifecycleTransition();
    $competition->update(['status' => CompetitionStatus::Registration]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);
    CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(), 'code' => 'U12', 'is_active' => true, 'registration_fee' => 250000, 'team_limit' => null,
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CompetitionEntriesRelationManager::class, ['ownerRecord' => $competition, 'pageClass' => EditCompetition::class])
        ->assertTableActionHidden('assignSsb');
});
