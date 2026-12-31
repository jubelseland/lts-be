<?php

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use App\Filament\Lts\Resources\Competitions\Rounds\CompetitionRoundResource;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function makeLeagueWithApprovedTeams(int $teamCount): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $competition = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $template = CompetitionTemplate::query()->create([
        'name' => 'Liga Satu Putaran',
        'key' => CompetitionTemplate::LEAGUE_SINGLE_ROUND,
        'format' => CompetitionTemplateFormat::LeagueSingleRound,
        'description' => 'Template liga satu putaran.',
        'is_active' => true,
    ]);
    $ageGroup = CompetitionAgeGroup::factory()->create([
        'age' => 14,
        'name' => 'U14',
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'competition_template_id' => $template->getKey(),
    ]);
    $competition = app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);

    $entryLifecycle = app(CompetitionEntryLifecycleService::class);
    $entries = [];

    for ($i = 1; $i <= $teamCount; $i++) {
        $tenant = Tenant::factory()->create();
        $ageClass = AgeClass::factory()->for($tenant)->create([
            'age' => 14,
            'code' => 'U14',
            'name' => 'U14',
        ]);
        $squad = Squad::factory()->for($tenant)->create([
            'age_class_id' => $ageClass->getKey(),
        ]);
        $team = TournamentTeam::factory()->for($tenant)->create([
            'squad_id' => $squad->getKey(),
            'name' => sprintf('Tim %02d', $i),
        ]);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'display_name' => sprintf('Tim %02d', $i),
        ]);
        $entryLifecycle->submit($entry);
        $entryLifecycle->startReview($entry);
        $entryLifecycle->approve($entry, $actor);
        $entries[] = $entry->fresh();
    }

    return [$actor, $competition, $category, $entries];
}

test('standalone round and group menus are hidden from the lts panel navigation', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $panel = Filament::getPanel('lts');

    expect($panel->getResources())->not->toContain(CompetitionRoundResource::class)
        ->and(CompetitionGroupResource::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs($actor, 'lts')
        ->get('/lts/competition-league')
        ->assertOk()
        ->assertDontSee('/lts/groups')
        ->assertDontSee('/lts/rounds');
});

test('league board auto-generates groups, supports moving teams between groups, clears groups, and generates group schedules', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(6);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $livewire = Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Buat & acak grup otomatis')
        ->callAction('generateGroups', data: [
            'group_count' => '2',
            'shuffle' => false,
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Pembagian Grup Liga')
        ->assertSee('Grup A')
        ->assertSee('Grup B')
        ->assertSee('draggable="true"', false);

    $groups = CompetitionGroup::query()
        ->where('competition_category_id', $category->getKey())
        ->orderBy('sort_order')
        ->with(['groupEntries.entry'])
        ->get();

    expect($groups)->toHaveCount(2);

    $groupA = $groups[0];
    $groupB = $groups[1];

    expect($groupA->name)->toBe('Grup A')
        ->and($groupA->groupEntries)->toHaveCount(3)
        ->and($groupB->name)->toBe('Grup B')
        ->and($groupB->groupEntries)->toHaveCount(3);

    $movedEntry = $groupA->groupEntries->first()->entry;

    $livewire->assertSeeHtml('wire:key="group-' . $groupA->getKey() . '-entry-' . $movedEntry->getKey() . '"');

    $livewire->call('moveTeamToGroup', (string) $movedEntry->getKey(), (string) $groupB->getKey(), 0)
        ->assertSeeHtml('wire:key="group-' . $groupB->getKey() . '-entry-' . $movedEntry->getKey() . '"')
        ->assertDontSeeHtml('wire:key="group-' . $groupA->getKey() . '-entry-' . $movedEntry->getKey() . '"');

    $groupA->refresh();
    $groupB->refresh();

    expect($groupA->groupEntries()->count())->toBe(2)
        ->and($groupB->groupEntries()->count())->toBe(4)
        ->and((string) $groupB->groupEntries()->orderBy('sort_order')->first()->competition_entry_id)
        ->toBe((string) $movedEntry->getKey());

    $livewire->call('clearGroups');

    expect(CompetitionGroup::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);

    $livewire->callAction('generateGroups', data: [
        'group_count' => '2',
        'shuffle' => true,
    ])->assertHasNoActionErrors();

    $livewire->call('generateSchedule')
        ->assertDontSee('Pembagian Grup Liga');

    expect($category->matches()->count())->toBe(6)
        ->and($category->matches()->whereNull('competition_group_id')->count())->toBe(0);

    $groupService = app(CompetitionGroupService::class);
    $freshGroup = CompetitionGroup::query()->where('competition_category_id', $category->getKey())->firstOrFail();

    expect(fn () => $groupService->autoGenerateGroups($category, 2, true, $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $groupService->moveEntryToGroup($movedEntry, $freshGroup, 0, $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $groupService->clearGroups($category, $actor))
        ->toThrow(ValidationException::class);
});

test('league schedule generation and group removal confirm through Filament modals', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(4);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $livewire = Livewire::actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->call('selectCategory', (string) $category->getKey())
        ->callAction('generateGroups', data: ['group_count' => '2', 'shuffle' => true]);

    $livewire->mountAction('clearGroups')
        ->assertActionMounted('clearGroups');

    expect($livewire->instance()->getMountedAction()->getModalDescription())->toContain('Semua grup akan dihapus');

    expect(CompetitionGroup::query()->where('competition_category_id', $category->getKey())->count())->toBe(2);

    $livewire->callMountedAction()->assertNotified('Grup dihapus');

    expect(CompetitionGroup::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);

    $livewire->mountAction('generateSchedule')
        ->assertActionMounted('generateSchedule');

    expect($livewire->instance()->getMountedAction()->getModalDescription())->toContain('tidak dapat dibuat ulang');

    expect($category->matches()->count())->toBe(0);

    $livewire->callMountedAction()->assertNotified('Jadwal Liga berhasil dibuat');

    expect($category->matches()->count())->toBeGreaterThan(0);
});

test('auto-generating groups rejects counts that cannot place at least two teams in every group', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(5);

    expect(fn () => app(CompetitionGroupService::class)->autoGenerateGroups($category, 3, true, $actor))
        ->toThrow(ValidationException::class);
});

test('league page lists quick-pick categories and shows the full standings columns after selecting one', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(4);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Pilih cepat')
        ->assertSee($category->competition->name)
        ->assertSee('4 tim disetujui')
        ->call('selectCategory', (string) $category->getKey())
        ->assertSet('categoryId', (string) $category->getKey())
        ->assertDontSee('Pilih cepat')
        ->call('generateSchedule')
        ->assertSee('Gol memasukkan')
        ->assertSee('Selisih gol');
});

test('league page rejects selecting a category that is not a league category', function (): void {
    [$actor] = makeLeagueWithApprovedTeams(2);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::actingAs($actor, 'lts')->test(CompetitionLeague::class);

    $page->call('selectCategory', (string) Str::uuid())->assertNotFound();

    expect($page->get('categoryId'))->toBeNull();
});

test('a league plus playoff age group hides every group button and blocks the group actions', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(8);
    CompetitionCategory::query()->whereKey($category->getKey())->update([
        'knockout_qualifier_count' => 4,
        'phase_template_id' => CompetitionTemplate::factory()->create([
            'format' => CompetitionTemplateFormat::SingleMatch,
            'is_active' => true,
        ])->getKey(),
    ]);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Jadwal liga siap dibuat')
        ->assertSee('Buat jadwal otomatis')
        ->assertDontSee('Buat & acak grup otomatis')
        ->assertDontSee('Jadwal & grup siap dibuat')
        ->assertActionHidden('generateGroups')
        ->assertActionHidden('clearGroups');

    expect(CompetitionGroup::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});

test('a plain league age group still offers the group buttons', function (): void {
    [$actor, , $category] = makeLeagueWithApprovedTeams(4);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Jadwal & grup siap dibuat')
        ->assertSee('Buat & acak grup otomatis')
        ->assertActionVisible('generateGroups');
});

test('auto-generating groups shows the service error as a notification instead of failing silently', function (): void {
    [$actor, $competition, $category] = makeLeagueWithApprovedTeams(4);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $livewire = Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->mountAction('generateGroups');

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);

    $livewire->setActionData(['group_count' => '2', 'shuffle' => true])
        ->callMountedAction()
        ->assertNotified('Grup tidak dapat dibuat');

    expect(CompetitionGroup::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});
