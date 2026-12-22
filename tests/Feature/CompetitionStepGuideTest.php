<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Pages\CompetitionStandings;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\CompetitionTemplate;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchLineupService;
use App\Services\MatchResultService;
use App\Services\StandingsService;
use App\Support\CompetitionCategoryStepGuide;
use App\Support\TenantLogoStorage;
use App\Support\TenantTimezone;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function guideActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return $actor;
}

function guideCategory(CompetitionType $type, CompetitionStatus $status): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $template = CompetitionTemplate::factory()->create([
        'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function guideEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

/** @return array{CompetitionCategory, LtsUser, CompetitionMatch} */
function guideLeagueWithMatch(bool $played): array
{
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Active);
    $home = guideEntry($category, 'Garuda');
    $away = guideEntry($category, 'Elang');
    $match = CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'home_entry_id' => $home->getKey(),
        'away_entry_id' => $away->getKey(),
        'match_number' => 1,
    ]);

    if ($played) {
        CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
        $results = app(MatchResultService::class);
        $draft = $results->saveDraft($match->refresh(), [
            'home_score' => 2,
            'away_score' => 0,
            'decision_method' => 'regular_time',
            'discrepancy_reason' => 'Sesuai berita acara.',
        ], $actor);
        $results->confirm($draft, $actor);
    }

    return [$category->refresh(), $actor, $match->refresh()];
}

test('knockout guide moves from approving teams to creating the bracket', function (): void {
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');

    $guide = app(CompetitionCategoryStepGuide::class);
    $steps = $guide->steps($category);

    expect(array_column($steps, 'key'))->toBe(['approve_teams', 'create_bracket', 'lock_bracket', 'start', 'play_matches', 'champion'])
        ->and($steps[0]->state)->toBe('done')
        ->and($steps[1]->state)->toBe('current')
        ->and($steps[2]->state)->toBe('upcoming')
        ->and($guide->current($category)->key)->toBe('create_bracket')
        ->and($guide->current($category)->url)->toBe(CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts'));
});

test('knockout guide stays on approving teams while a registration awaits review', function (): void {
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');
    $pending = guideEntry($category, 'Rajawali');
    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Submitted->value]);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('approve_teams');
});

test('league guide points to finishing the league once all results are confirmed', function (): void {
    [$category] = guideLeagueWithMatch(played: true);

    $current = app(CompetitionCategoryStepGuide::class)->current($category);

    expect($current->key)->toBe('finish')
        ->and($current->actionLabel)->toBe('Tutup liga')
        ->and($current->url)->toBe(CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts'));
});

test('league guide waits on results while a match has none', function (): void {
    [$category] = guideLeagueWithMatch(played: false);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('play_matches');
});

test('the guide is complete after the champion is recorded', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    $guide = app(CompetitionCategoryStepGuide::class);

    expect($guide->current($category->refresh()))->toBeNull()
        ->and(collect($guide->steps($category))->every(fn ($step): bool => $step->state === 'done'))->toBeTrue();
});

test('the league page disables finishing with the blocking reason', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: false);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionDisabled('finishLeague')
        ->assertSee('Masih ada 1 pertandingan yang belum punya hasil resmi.');
});

test('finishing from the league page records the champion', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionEnabled('finishLeague')
        ->callAction('finishLeague')
        ->assertNotified();

    expect($category->refresh()->isFinished())->toBeTrue()
        ->and($category->champion->display_name)->toBe('Garuda');
});

test('a finished league can be reopened from the league page', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionVisible('reopenLeague')
        ->callAction('reopenLeague')
        ->assertNotified();

    expect($category->refresh()->isFinished())->toBeFalse();
});

test('the league page shows the step guide for the selected category', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Panduan langkah')
        ->assertSee('Tutup liga &amp; tetapkan juara', false);
});

test('league match cards and standings show the team and school names separately', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);
    app(StandingsService::class)->rebuildCategory($category);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSeeInOrder(['Klasemen sementara', '>Garuda U12</span>', '>Garuda</span>', 'Jadwal pertandingan', '>Garuda U12</span>', '>Garuda</span>', '>Elang U12</span>', '>Elang</span>'], false);
});

test('admin navigation uses the new page names', function (): void {
    expect(CompetitionLeague::getNavigationLabel())->toBe('Grup & Jadwal')
        ->and(CompetitionBracket::getNavigationLabel())->toBe('Bagan Knockout');
});

test('the age group table shows the next step', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');

    Livewire::actingAs($actor, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $category->competition,
            'pageClass' => EditCompetition::class,
        ])
        ->assertSee('Langkah berikutnya')
        ->assertSee('Buat bagan (undian)')
        ->assertTableActionHasUrl('nextStep', CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts'), $category);
});

test('the bracket and league pages advance the competition status', function (string $page, CompetitionType $type): void {
    $actor = guideActor();
    $category = guideCategory($type, CompetitionStatus::Draft);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test($page)
        ->assertSee(['Status kompetisi', 'Status saat ini: Draf', 'Lanjut ke Pendaftaran'])
        ->callAction('advanceCompetitionStatus')
        ->assertNotified('Status kompetisi diubah menjadi Pendaftaran');

    expect($category->competition->refresh()->status)->toBe(CompetitionStatus::Registration);
})->with([
    'bracket' => [CompetitionBracket::class, CompetitionType::Tournament],
    'league' => [CompetitionLeague::class, CompetitionType::League],
]);

test('the status stays put and explains why while a registration awaits review', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Registration);
    guideSchedule($category, $actor);
    $pending = guideEntry($category, 'Rajawali');
    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Submitted->value]);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->callAction('advanceCompetitionStatus')
        ->assertNotified('Status belum bisa diubah');

    expect($category->competition->refresh()->status)->toBe(CompetitionStatus::Registration);
});

test('the standings page shows the status flow of the chosen competition', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Registration);
    guideSchedule($category, $actor);

    Livewire::withQueryParams(['filter' => ['competition_id' => $category->competition_id]])
        ->actingAs($actor, 'lts')
        ->test(CompetitionStandings::class)
        ->assertSee('1 dari 1 kelompok usia sudah punya jadwal')
        ->callAction('advanceCompetitionStatus')
        ->assertSee('Status saat ini: Berjalan');
});

test('people who cannot manage competitions only see the status', function (): void {
    guideActor();
    $viewer = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', 'competitions.view')->value('id'));
    $viewer->roles()->attach($role);
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Registration);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($viewer, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Status saat ini: Pendaftaran')
        ->assertActionHidden('advanceCompetitionStatus');
});

test('the reopen bracket button disappears once a match is scheduled', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');
    $brackets = app(CompetitionBracketService::class);
    $bracket = $brackets->lock($brackets->generate($category, $actor), $actor);
    $page = fn () => Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionBracket::class);

    $page()->assertSee('Buka kunci bagan');

    CompetitionMatch::query()->where('competition_category_id', $category->getKey())
        ->update(['status' => CompetitionMatchStatus::Scheduled->value]);

    $page()->assertDontSee('Buka kunci bagan')->assertSee('Susunan bagan sudah final');

    expect(fn () => $brackets->reopen($bracket->refresh(), $actor))->toThrow(ValidationException::class);
});

test('locking the last bracket starts a direct knockout cup', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');
    app(CompetitionBracketService::class)->generate($category, $actor);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionBracket::class)
        ->callAction('lockBracket')
        ->assertNotified('Bagan dikunci dan kompetisi kini Berjalan');

    expect($category->competition->refresh()->status)->toBe(CompetitionStatus::Active);
});

/** @return array{CompetitionCategory, CompetitionCategory, LtsUser} */
function guideTwoAgeGroupCup(): array
{
    $actor = guideActor();
    $first = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    Competition::query()->whereKey($first->competition_id)->update(['status' => CompetitionStatus::Draft->value]);
    $second = CompetitionCategory::factory()->create([
        'competition_id' => $first->competition_id,
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 14], ['name' => 'U14', 'is_active' => true])->getKey(),
        'competition_template_id' => $first->competition_template_id,
        'team_limit' => 8,
        'sort_order' => $first->sort_order + 1,
    ]);
    Competition::query()->whereKey($first->competition_id)->update(['status' => CompetitionStatus::Registration->value]);

    foreach ([$first, $second] as $index => $category) {
        guideEntry($category, "Garuda {$index}");
        guideEntry($category, "Elang {$index}");
    }

    return [$first->refresh(), $second->refresh(), $actor];
}

function guideBracketPage(CompetitionCategory $category, LtsUser $actor): Testable
{
    return Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionBracket::class);
}

test('the status card sends the organiser to the next age group without a locked bracket', function (): void {
    [$first, $second, $actor] = guideTwoAgeGroupCup();
    $brackets = app(CompetitionBracketService::class);
    $brackets->lock($brackets->generate($first, $actor), $actor);
    $secondUrl = CompetitionBracket::getUrl(['category' => $second->getKey()], panel: 'lts');

    guideBracketPage($first, $actor)
        ->assertSee(['1 dari 2 kelompok usia sudah dikunci', 'Belum: U14', 'Buat bagan U14'])
        ->assertSeeHtml('href="' . $secondUrl . '"')
        ->assertActionHidden('advanceCompetitionStatus');

    $brackets->generate($second, $actor);

    guideBracketPage($first, $actor)->assertSee('Kunci bagan U14')->assertSeeHtml('href="' . $secondUrl . '"');

    guideBracketPage($second, $actor)
        ->assertSee('Kunci bagan U14 di bawah.')
        ->assertDontSeeHtml('href="' . $secondUrl . '"');
});

test('the start button returns when every bracket is locked but a review still holds the cup back', function (): void {
    [$first, $second, $actor] = guideTwoAgeGroupCup();
    $brackets = app(CompetitionBracketService::class);
    $brackets->lock($brackets->generate($first, $actor), $actor);
    $brackets->lock($brackets->generate($second, $actor), $actor);
    $pending = guideEntry($second, 'Rajawali');
    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Submitted->value]);

    guideBracketPage($first, $actor)
        ->assertSee(['2 dari 2 kelompok usia sudah dikunci', 'menunggu peninjauan'])
        ->assertActionVisible('advanceCompetitionStatus');

    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Rejected->value]);

    guideBracketPage($first, $actor)
        ->assertSee('Kompetisi siap dimulai.')
        ->callAction('advanceCompetitionStatus')
        ->assertNotified('Status kompetisi diubah menjadi Berjalan');
});

function guideSchedule(CompetitionCategory $category, LtsUser $actor): void
{
    guideEntry($category, 'Garuda ' . $category->getKey());
    guideEntry($category, 'Elang ' . $category->getKey());
    app(CompetitionLeagueScheduleService::class)->generate($category->refresh(), $actor);
}

test('a league offers the start button only once every age group has a schedule', function (): void {
    $actor = guideActor();
    $first = guideCategory(CompetitionType::League, CompetitionStatus::Registration);
    $second = CompetitionCategory::factory()->create([
        'competition_id' => $first->competition_id,
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 14], ['name' => 'U14', 'is_active' => true])->getKey(),
        'competition_template_id' => $first->competition_template_id,
        'sort_order' => $first->sort_order + 1,
    ]);
    guideSchedule($first, $actor);
    guideEntry($second, 'Rajawali');
    guideEntry($second, 'Merpati');
    $page = fn (CompetitionCategory $category) => Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class);

    $page($first)
        ->assertSee(['1 dari 2 kelompok usia sudah punya jadwal', 'Belum: U14 (buat jadwal)', 'Buat jadwal U14'])
        ->assertActionHidden('advanceCompetitionStatus');

    $page($second)->assertSee('Buat jadwal U14 di bawah.');

    expect(fn () => app(CompetitionLifecycleService::class)->transition($first->competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'Buat jadwal pertandingan setiap kelompok usia sebelum kompetisi dimulai: U14.');

    app(CompetitionLeagueScheduleService::class)->generate($second->refresh(), $actor);

    $page($first)
        ->assertSee('2 dari 2 kelompok usia sudah punya jadwal')
        ->assertActionVisible('advanceCompetitionStatus');
});

test('a scheduled match cannot be started from the page before the competition runs', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Registration);
    guideSchedule($category, $actor);
    CompetitionMatch::query()->where('competition_category_id', $category->getKey())
        ->update(['status' => CompetitionMatchStatus::Scheduled->value]);
    $page = fn () => Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class);

    $page()->assertSee('Menunggu kompetisi berjalan')->assertDontSee('Mulai pertandingan');

    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    $page()->assertSee('Mulai pertandingan')->assertDontSee('Menunggu kompetisi berjalan');
});

test('a scheduled match card links to the lineup and can be rescheduled like in match monitor', function (string $page): void {
    $actor = guideActor();
    $type = $page === CompetitionBracket::class ? CompetitionType::Tournament : CompetitionType::League;
    $category = guideCategory($type, CompetitionStatus::Registration);

    if ($page === CompetitionBracket::class) {
        guideEntry($category, 'Garuda');
        guideEntry($category, 'Elang');
        $brackets = app(CompetitionBracketService::class);
        $brackets->lock($brackets->generate($category->refresh(), $actor), $actor);
    } else {
        guideSchedule($category, $actor);
    }

    $match = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    $component = fn () => Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test($page);
    $lineupUrl = CompetitionMatchResource::getUrl('operations', ['record' => $match], panel: 'lts');

    $component()->assertDontSee('Atur susunan pemain')->assertDontSee('Atur ulang');

    app(CompetitionMatchService::class)->schedule($match, TenantTimezone::fromLocal('2027-01-10 15:00'), null, 1, $actor);

    $component()
        ->assertSee(['Atur susunan pemain', 'Atur ulang', 'Menunggu kompetisi berjalan'])
        ->assertSeeHtml('href="' . $lineupUrl . '"')
        ->callAction('reschedule', ['kickoff_at' => '2027-01-17 09:30', 'matchday' => 2], ['matchId' => (string) $match->getKey()])
        ->assertHasNoActionErrors()
        ->assertNotified('Jadwal pertandingan diperbarui');

    expect(TenantTimezone::local($match->refresh()->kickoff_at)->format('Y-m-d H:i'))->toBe('2027-01-17 09:30')
        ->and($match->matchday)->toBe($page === CompetitionBracket::class ? 2 : 1)
        ->and($match->status)->toBe(CompetitionMatchStatus::Scheduled);

    $this->actingAs($actor, 'lts')->get($lineupUrl)->assertOk();
})->with([
    'bracket page' => [CompetitionBracket::class],
    'league page' => [CompetitionLeague::class],
]);

test('the generated matchday cannot be changed while setting the schedule', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Registration);
    guideSchedule($category, $actor);
    $match = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    $generated = $match->matchday;

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()])
        ->assertMountedActionModalSee('Mengikuti jadwal yang sudah dibuat.')
        ->setActionData(['kickoff_date' => '2027-01-10', 'kickoff_time' => '15:00', 'matchday' => 9])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($generated)->not->toBeNull()
        ->and($match->refresh()->status)->toBe(CompetitionMatchStatus::Scheduled)
        ->and($match->matchday)->toBe($generated);
});

test('starting a match first asks about the lineup and links to the match detail', function (string $page): void {
    $actor = guideActor();
    $type = $page === CompetitionBracket::class ? CompetitionType::Tournament : CompetitionType::League;
    $category = guideCategory($type, CompetitionStatus::Registration);

    if ($page === CompetitionBracket::class) {
        guideEntry($category, 'Garuda');
        guideEntry($category, 'Elang');
        $brackets = app(CompetitionBracketService::class);
        $brackets->lock($brackets->generate($category->refresh(), $actor), $actor);
    } else {
        guideSchedule($category, $actor);
    }

    $match = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    app(CompetitionMatchService::class)->schedule($match, TenantTimezone::fromLocal('2027-01-10 15:00'), null, $match->matchday, $actor);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);
    $lineup = [TestAction::make('matchInput')->arguments(['matchId' => (string) $match->getKey()]), TestAction::make('arrangeLineup')];

    $modal = fn () => Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test($page)
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()]);

    $modal()
        ->assertMountedActionModalSee(['Susunan pemain belum siap', 'belum diisi', 'Jika pertandingan dimulai sekarang', 'Atur susunan pemain'])
        ->unmountAction()
        ->assertActionHasUrl($lineup, CompetitionMatchResource::getUrl('operations', ['record' => $match], panel: 'lts'));

    foreach (CompetitionEntry::query()->whereIn('id', [$match->home_entry_id, $match->away_entry_id])->get() as $entry) {
        $roster = CompetitionRoster::factory()->create([
            'competition_entry_id' => $entry->getKey(),
            'student_id' => Student::factory()->create(['tenant_id' => $entry->tenant_id])->getKey(),
        ]);
        CompetitionRoster::query()->whereKey($roster->getKey())->update(['status' => CompetitionRosterStatus::Verified->value]);
    }

    app(MatchLineupService::class)->autoFill($match->refresh(), $actor);

    $modal()
        ->assertMountedActionModalDontSee(['Susunan pemain belum siap', 'Atur susunan pemain'])
        ->assertActionDoesNotExist($lineup);
})->with([
    'bracket page' => [CompetitionBracket::class],
    'league page' => [CompetitionLeague::class],
]);

test('the match card updates as soon as the match starts, while the scoring modal stays open', function (string $page, string $liveLabel): void {
    $actor = guideActor();
    $type = $page === CompetitionBracket::class ? CompetitionType::Tournament : CompetitionType::League;
    $category = guideCategory($type, CompetitionStatus::Registration);

    if ($page === CompetitionBracket::class) {
        guideEntry($category, 'Garuda');
        guideEntry($category, 'Elang');
        $brackets = app(CompetitionBracketService::class);
        $brackets->lock($brackets->generate($category->refresh(), $actor), $actor);
    } else {
        guideSchedule($category, $actor);
    }

    $match = CompetitionMatch::query()->where('competition_category_id', $category->getKey())->firstOrFail();
    app(CompetitionMatchService::class)->schedule($match, TenantTimezone::fromLocal('2027-01-10 15:00'), null, $match->matchday, $actor);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test($page)
        ->assertSee('Atur ulang')
        ->mountAction('matchInput', ['matchId' => (string) $match->getKey()])
        ->callMountedAction()
        ->assertActionMounted('liveMatchInput')
        ->assertSee($liveLabel)
        ->assertDontSee('Atur ulang');
})->with([
    'bracket page' => [CompetitionBracket::class, 'Catat gol dan hasil'],
    'league page' => [CompetitionLeague::class, 'Catat gol dan kartu'],
]);

test('the bracket card loads a team logo from the same storage the upload uses', function (): void {
    Storage::fake('s3');
    $actor = guideActor();
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    $entry = guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');
    $entry->tenant->forceFill(['logo_path' => 'tenants/logos/garuda.webp'])->saveQuietly();
    app(CompetitionBracketService::class)->generate($category->refresh(), $actor);

    guideBracketPage($category, $actor)
        ->assertSeeHtml('src="' . TenantLogoStorage::url('tenants/logos/garuda.webp') . '"');
});
