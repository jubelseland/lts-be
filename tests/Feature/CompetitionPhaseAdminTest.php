<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionLeague;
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
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function phaseAdminActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/** @return array{CompetitionCategory, list<CompetitionEntry>} */
function phaseAdminLeague(int $teams, ?int $qualifiers, bool $played = true): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => $qualifiers === null ? null : CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'standings_tie_breakers' => ['goal_difference', 'goals_for'],
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    foreach (array_slice(range('A', 'L'), 0, $teams) as $name) {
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

    for ($home = 0; $home < $teams; $home++) {
        for ($away = $home + 1; $away < $teams; $away++) {
            $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($entries[$home], $entries[$away])->create();

            if (! $played && $home === $teams - 2 && $away === $teams - 1) {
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

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);
    app(StandingsService::class)->rebuildCategory($category);

    return [$category->refresh(), $entries];
}

function phaseAdminPage(CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs(phaseAdminActor(), 'lts')
        ->test(CompetitionLeague::class);
}

test('the league page offers closing the phase for a league plus playoff', function (): void {
    [$category] = phaseAdminLeague(4, 4);

    phaseAdminPage($category)
        ->assertActionVisible('closePhase')
        ->assertActionHidden('finishLeague')
        ->assertActionHidden('finishLeagueManually')
        ->assertActionHidden('reopenPhase');
});

test('a plain league does not offer closing the phase', function (): void {
    [$category] = phaseAdminLeague(4, null);

    phaseAdminPage($category)
        ->assertActionHidden('closePhase')
        ->assertActionHidden('reopenPhase')
        ->assertActionVisible('finishLeague');
});

test('closing the phase explains what is blocking it', function (): void {
    [$category] = phaseAdminLeague(4, 4, played: false);

    phaseAdminPage($category)
        ->assertActionDisabled('closePhase')
        ->assertSee('Masih ada 1 pertandingan yang belum punya hasil resmi.');
});

test('closing the phase previews the qualifiers', function (): void {
    [$category] = phaseAdminLeague(8, 6);

    $page = phaseAdminPage($category)->mountAction('closePhase');
    $html = implode("\n", $page->effects['partials'] ?? []) . "\n" . $page->html();

    expect($html)->toContain('1. A U12 - A (unggulan 1, lolos langsung)')
        ->toContain('2. B U12 - B (unggulan 2, lolos langsung)')
        ->toContain('3. C U12 - C')
        ->toContain('unggulan 1 dan 2 baru bertemu di final');
});

test('closing the phase builds the playoff and reports it', function (): void {
    [$category] = phaseAdminLeague(6, 4);

    phaseAdminPage($category)
        ->callAction('closePhase')
        ->assertNotified('Fase liga ditutup');

    expect($category->refresh()->isFirstPhaseClosed())->toBeTrue()
        ->and($category->bracket()->exists())->toBeTrue();
});

test('the phase can be reopened while the bracket is a draft', function (): void {
    [$category] = phaseAdminLeague(6, 4);
    app(CompetitionPhaseService::class)->closePhase($category, phaseAdminActor());

    phaseAdminPage($category->refresh())
        ->assertActionHidden('closePhase')
        ->assertActionVisible('reopenPhase')
        ->callAction('reopenPhase')
        ->assertNotified('Fase liga dibuka kembali');

    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse()
        ->and($category->bracket()->exists())->toBeFalse();
});

test('the reopen action is disabled with a reason once the bracket is locked', function (): void {
    [$category] = phaseAdminLeague(6, 4);
    $actor = phaseAdminActor();
    $bracket = app(CompetitionPhaseService::class)->closePhase($category, $actor);
    app(CompetitionBracketService::class)->lock($bracket, $actor);

    phaseAdminPage($category->refresh())->assertActionDisabled('reopenPhase')->assertSee('Bagan playoff sudah dikunci. Buka kunci bagan di menu Bagan Knockout dulu.');
});

test('the playoff matches stay out of the league schedule', function (): void {
    [$category] = phaseAdminLeague(6, 4);
    app(CompetitionPhaseService::class)->closePhase($category, phaseAdminActor());

    $page = phaseAdminPage($category->refresh());

    expect($page->instance()->getViewData()['unassignedMatches'])->toHaveCount(15);
});

test('the phase status badge follows the phase', function (): void {
    [$category] = phaseAdminLeague(6, 4);

    phaseAdminPage($category)->assertSee('Fase liga berjalan');

    app(CompetitionPhaseService::class)->closePhase($category, phaseAdminActor());

    phaseAdminPage($category->refresh())->assertSee('Fase liga ditutup');
});
