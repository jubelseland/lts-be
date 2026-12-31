<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionPhaseService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\StandingsService;
use App\Support\CompetitionCategoryStepGuide;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function playoffAdminActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/**
 * @return array{CompetitionCategory, list<CompetitionEntry>}
 */
function playoffAdminLeague(CompetitionStatus $status = CompetitionStatus::Active, bool $withMatches = true, bool $played = true): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => 4,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'standings_tie_breakers' => ['goal_difference', 'goals_for'],
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    foreach (['A', 'B', 'C', 'D'] as $name) {
        $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'display_name' => $name,
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
        $entries[] = $entry->refresh();
    }

    if ($withMatches) {
        for ($home = 0; $home < 4; $home++) {
            for ($away = $home + 1; $away < 4; $away++) {
                $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($entries[$home], $entries[$away])->create();

                if (! $played) {
                    continue;
                }

                DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
                DB::table('match_results')->insert([
                    'id' => (string) Str::uuid(),
                    'competition_match_id' => $match->getKey(),
                    'status' => 'confirmed',
                    'home_score' => 1,
                    'away_score' => 0,
                    'decision_method' => 'regular_time',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);
    app(StandingsService::class)->rebuildCategory($category);

    return [$category->refresh(), $entries];
}

function playoffAdminBracketPage(?CompetitionCategory $category = null): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $livewire = $category === null ? Livewire::new() : Livewire::withQueryParams(['category' => $category->getKey()]);

    return $livewire->actingAs(playoffAdminActor(), 'lts')->test(CompetitionBracket::class);
}

test('the bracket page lists league plus playoff age groups', function (): void {
    [$playoff] = playoffAdminLeague();
    $plain = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::League]))->create();

    $page = playoffAdminBracketPage($playoff);
    $categories = $page->instance()->getViewData()['categories'];

    expect($categories->pluck('id')->all())->toContain($playoff->getKey())
        ->not->toContain($plain->getKey());
});

test('an open league phase shows an explanation instead of the generate button', function (): void {
    [$category] = playoffAdminLeague();

    playoffAdminBracketPage($category)
        ->assertSee('Bagan playoff dibuat otomatis saat fase liga ditutup.')
        ->assertSee('Buka Grup & Jadwal')
        ->assertDontSee('Buat bagan otomatis');
});

test('a closed league phase shows the playoff bracket and lets it be locked', function (): void {
    [$category] = playoffAdminLeague();
    app(CompetitionPhaseService::class)->closePhase($category, playoffAdminActor());

    playoffAdminBracketPage($category->refresh())
        ->assertSee('Semifinal')
        ->assertSee('Perebutan Juara 3')
        ->assertSee('Liga lalu playoff')
        ->callAction('lockBracket');

    expect($category->bracket()->firstOrFail()->status->value)->toBe('locked');
});

test('a pure cup still offers the generate button', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = CompetitionCategory::factory()->for($cup)->create();

    playoffAdminBracketPage($category)->assertSee('Buat bagan otomatis');
});

test('the generate action refuses a league plus playoff', function (): void {
    [$category] = playoffAdminLeague();

    playoffAdminBracketPage($category)->call('generate')->assertNotified('Bagan belum dapat dibuat');

    expect($category->bracket()->exists())->toBeFalse();
});

test('league plus playoff guide runs from the schedule to the champion', function (): void {
    [$category] = playoffAdminLeague(CompetitionStatus::Registration, withMatches: false);

    $steps = app(CompetitionCategoryStepGuide::class)->steps($category);

    expect(array_map(fn ($step): string => $step->key, $steps))->toBe([
        'approve_teams', 'create_schedule', 'start', 'play_league', 'close_phase', 'lock_bracket', 'play_playoff', 'champion',
    ])->and(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('create_schedule');
});

test('league plus playoff guide asks to close the phase once every result is official', function (): void {
    [$category] = playoffAdminLeague();

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('close_phase');
});

test('league plus playoff guide waits on results while a match has none', function (): void {
    [$category] = playoffAdminLeague(played: false);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('play_league');
});

test('league plus playoff guide asks to lock the bracket after the phase is closed', function (): void {
    [$category] = playoffAdminLeague();
    app(CompetitionPhaseService::class)->closePhase($category, playoffAdminActor());

    expect(app(CompetitionCategoryStepGuide::class)->current($category->refresh())->key)->toBe('lock_bracket');
});

test('league plus playoff guide moves on to the playoff matches once locked', function (): void {
    [$category] = playoffAdminLeague();
    $actor = playoffAdminActor();
    $bracket = app(CompetitionPhaseService::class)->closePhase($category, $actor);
    app(CompetitionBracketService::class)->lock($bracket, $actor);

    expect(app(CompetitionCategoryStepGuide::class)->current($category->refresh())->key)->toBe('play_playoff');
});
