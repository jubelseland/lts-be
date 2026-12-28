<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionPhaseService;
use Database\Seeders\CompetitionFormatScenarioSeeder;
use Database\Seeders\CompetitionTemplateSeeder;
use Database\Seeders\CompletedCompetitionScenarioSeeder;
use Database\Seeders\LtsAuthorizationSeeder;
use Database\Seeders\LtsDevelopmentAccountSeeder;
use Database\Seeders\PermissionSeeder;

function scenarioSeedLocally(string $seeder = CompetitionFormatScenarioSeeder::class): void
{
    $previousEnv = app()->environment();

    try {
        app()->detectEnvironment(static fn (): string => 'local');

        test()->seed([
            PermissionSeeder::class,
            CompetitionTemplateSeeder::class,
            LtsAuthorizationSeeder::class,
            LtsDevelopmentAccountSeeder::class,
            $seeder,
        ]);
    } finally {
        app()->detectEnvironment(static fn () => $previousEnv);
    }
}

test('the scenario seeder prepares one open competition per format with two ready age groups', function (): void {
    scenarioSeedLocally();

    expect(Competition::query()->count())->toBe(4)
        ->and(Tenant::query()->count())->toBe(12);

    foreach (CompetitionFormatScenarioSeeder::scenarios() as $scenario) {
        $competition = Competition::query()->where('slug', $scenario['slug'])->firstOrFail();
        $categories = $competition->categories()->orderBy('sort_order')->get();

        expect($competition->status)->toBe(CompetitionStatus::Registration, $scenario['slug'])
            ->and($categories->pluck('name')->all())->toBe(['U12', 'U14'], $scenario['slug']);

        foreach ($categories as $category) {
            expect($category->matches()->count())->toBe(0, $scenario['slug'])
                ->and($category->bracket()->count())->toBe(0, $scenario['slug'])
                ->and($category->groups()->count())->toBe(0, $scenario['slug'])
                ->and($category->format())->toBe($scenario['format'], $scenario['slug'])
                ->and($category->entries()->where('status', CompetitionEntryStatus::Approved->value)->count())->toBe($scenario['teams'], $scenario['slug'])
                ->and(CompetitionRoster::query()->whereIn('competition_entry_id', $category->entries()->pluck('id'))->where('status', CompetitionRosterStatus::Verified->value)->count())->toBe($scenario['teams'] * 12, $scenario['slug']);
        }
    }
});

test('the finished competitions have results, goals, standings and a champion for every format', function (): void {
    scenarioSeedLocally(CompletedCompetitionScenarioSeeder::class);

    foreach (CompetitionFormatScenarioSeeder::completedScenarios() as $scenario) {
        $competition = Competition::query()->where('slug', $scenario['slug'])->firstOrFail();
        $category = $competition->categories()->firstOrFail();

        expect($competition->status)->toBe(CompetitionStatus::Completed, $scenario['slug'])
            ->and($category->format())->toBe($scenario['format'], $scenario['slug'])
            ->and($category->isFinished())->toBeTrue($scenario['slug'])
            ->and($category->champion)->not->toBeNull($scenario['slug'])
            ->and($category->matches()->count())->toBeGreaterThan(0, $scenario['slug'])
            ->and($category->matches()->where('status', '!=', CompetitionMatchStatus::Completed->value)->count())->toBe(0, $scenario['slug'])
            ->and(MatchEvent::query()->whereIn('competition_match_id', $category->matches()->pluck('id'))->where('type', 'goal')->count())->toBeGreaterThan(0, $scenario['slug']);

        $pages = ['show', 'matches', 'results', 'top-scorers', 'teams'];

        if ($scenario['format']->showsStandings()) {
            $pages[] = 'standings';
        }

        if ($scenario['format']->showsBracket()) {
            $pages[] = 'bracket';
        }

        foreach ($pages as $page) {
            $this->get(route('public.competitions.' . $page, $competition))->assertSuccessful();
        }
    }
});

test('every seeded competition can be run by hand from the admin services', function (): void {
    scenarioSeedLocally();
    $actor = LtsUser::query()->where('email', 'lts@gmail.com')->firstOrFail();
    $category = fn (string $slug) => Competition::query()->where('slug', $slug)->firstOrFail()->categories()->orderBy('sort_order')->firstOrFail();

    $knockout = $category('skenario-knockout-langsung');
    expect(app(CompetitionBracketService::class)->generate($knockout, $actor)->ties()->count())->toBeGreaterThan(0);

    $league = $category('skenario-liga-saja');
    expect(app(CompetitionLeagueScheduleService::class)->generate($league, $actor))->toBe(15);

    $playoff = $category('skenario-liga-lalu-playoff');
    expect(app(CompetitionLeagueScheduleService::class)->generate($playoff, $actor))->toBe(28)
        ->and(app(CompetitionPhaseService::class)->closeBlocker($playoff))->toBe('Kompetisi harus sudah berjalan untuk menutup fase liga.');

    $group = $category('skenario-fase-grup-lalu-knockout');
    app(CompetitionGroupService::class)->autoGenerateGroups($group, 3, false, $actor);
    expect(app(CompetitionLeagueScheduleService::class)->generate($group, $actor))->toBe(18);
});

test('the scenario seeder can run again without duplicating anything', function (): void {
    scenarioSeedLocally();
    $competitions = Competition::query()->count();
    $entries = Competition::query()->withCount('categories')->get()->sum('categories_count');

    scenarioSeedLocally();

    expect(Competition::query()->count())->toBe($competitions)
        ->and(Competition::query()->withCount('categories')->get()->sum('categories_count'))->toBe($entries);
});

test('the scenario seeder registers only the demo team of each SSB, never another team the SSB made', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'development']);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $tenant->getKey(), 'code' => 'U12', 'age' => 12]);
    $extraTeam = TournamentTeam::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'tournament_id' => Tournament::factory()->create(['tenant_id' => $tenant->getKey()])->getKey(),
        'age_class_id' => $ageClass->getKey(),
        'name' => 'Aaa Tim Tambahan U12',
    ]);

    scenarioSeedLocally();

    expect(CompetitionEntry::query()->where('tournament_team_id', $extraTeam->getKey())->exists())->toBeFalse();

    CompetitionCategory::query()->with('entries.tournamentTeam')->get()->each(function (CompetitionCategory $category): void {
        $tenantIds = $category->entries->map(fn (CompetitionEntry $entry): string => (string) $entry->tournamentTeam->tenant_id);

        expect($tenantIds->unique()->count())->toBe($tenantIds->count());
    });
});

test('the scenario seeder refuses to run outside local and opted-in staging', function (): void {
    expect(fn () => $this->seed(CompetitionFormatScenarioSeeder::class))
        ->toThrow(RuntimeException::class, 'The competition scenario seeder may only run in [local] or on staging with SEED_DEMO_DATA=true.');
});
