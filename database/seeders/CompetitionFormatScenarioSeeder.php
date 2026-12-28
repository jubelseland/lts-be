<?php

namespace Database\Seeders;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\Student;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use App\Support\DemoSeedingGuard;
use Database\Seeders\Concerns\PlaysScenarioMatches;
use Database\Seeders\Concerns\RegistersApprovedDemoEntries;
use Database\Seeders\Concerns\SeedsDemoSsbs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Seeds one competition per format, each with a U12 and a U14 age group.
 *
 * Every competition stays in the registration stage with all teams approved and their rosters verified.
 * No groups, bracket, schedule or match exists, so the organiser builds and plays everything from the admin screens.
 *
 * Finished examples are seeded only by CompletedCompetitionScenarioSeeder.
 */
class CompetitionFormatScenarioSeeder extends Seeder
{
    use PlaysScenarioMatches;
    use RegistersApprovedDemoEntries;
    use SeedsDemoSsbs;

    private const AGES = [12, 14];

    protected bool $includesCompletedExamples = false;

    private LtsUser $actor;

    private CompetitionLifecycleService $lifecycle;

    /**
     * @return list<array{slug: string, name: string, format: CompetitionCategoryFormat, teams: int, description: string}>
     */
    public static function scenarios(): array
    {
        return [
            [
                'slug' => 'skenario-knockout-langsung',
                'name' => 'Skenario CUP: Knockout Langsung',
                'format' => CompetitionCategoryFormat::Knockout,
                'teams' => 8,
                'description' => '8 tim disetujui per kelompok usia. Buat bagan otomatis, tukar susunan bila perlu, kunci bagan, mulai kompetisi, lalu isi pertandingan satu per satu sampai juara.',
            ],
            [
                'slug' => 'skenario-liga-saja',
                'name' => 'Skenario Liga: Liga Saja',
                'format' => CompetitionCategoryFormat::League,
                'teams' => 6,
                'description' => '6 tim disetujui per kelompok usia, satu putaran. Buat jadwal otomatis, mulai kompetisi, isi hasil, lalu tutup liga dan tetapkan juara.',
            ],
            [
                'slug' => 'skenario-liga-lalu-playoff',
                'name' => 'Skenario Liga: Liga lalu Playoff',
                'format' => CompetitionCategoryFormat::LeaguePlayoff,
                'teams' => 8,
                'description' => '8 tim disetujui per kelompok usia, 4 tim teratas lolos ke playoff. Buat jadwal liga, mulai, isi hasil, tutup fase liga, kunci bagan playoff, lalu mainkan sampai juara.',
            ],
            [
                'slug' => 'skenario-fase-grup-lalu-knockout',
                'name' => 'Skenario CUP: Fase Grup lalu Knockout',
                'format' => CompetitionCategoryFormat::GroupKnockout,
                'teams' => 12,
                'description' => '12 tim disetujui per kelompok usia, 8 tim lolos ke knockout. Buat 3 grup dan jadwalnya, mulai, isi hasil grup, tutup fase grup, kunci bagan knockout, lalu mainkan sampai juara.',
            ],
        ];
    }

    /**
     * @return list<array{slug: string, name: string, format: CompetitionCategoryFormat, teams: int, description: string}>
     */
    public static function completedScenarios(): array
    {
        $description = 'Kompetisi contoh yang sudah selesai lengkap dengan hasil, klasemen, dan juara, untuk melihat tampilan halaman publik.';

        return [
            ['slug' => 'contoh-selesai-knockout-langsung', 'name' => 'Contoh Selesai CUP: Knockout Langsung', 'format' => CompetitionCategoryFormat::Knockout, 'teams' => 8, 'description' => $description],
            ['slug' => 'contoh-selesai-liga-saja', 'name' => 'Contoh Selesai Liga: Liga Saja', 'format' => CompetitionCategoryFormat::League, 'teams' => 6, 'description' => $description],
            ['slug' => 'contoh-selesai-liga-lalu-playoff', 'name' => 'Contoh Selesai Liga: Liga lalu Playoff', 'format' => CompetitionCategoryFormat::LeaguePlayoff, 'teams' => 8, 'description' => $description],
            ['slug' => 'contoh-selesai-fase-grup-lalu-knockout', 'name' => 'Contoh Selesai CUP: Fase Grup lalu Knockout', 'format' => CompetitionCategoryFormat::GroupKnockout, 'teams' => 12, 'description' => $description],
        ];
    }

    public function run(
        CompetitionEntryLifecycleService $entries,
        CompetitionLifecycleService $competitionLifecycle,
        CompetitionRosterService $rosterService,
    ): void {
        DemoSeedingGuard::assertAllowed('The competition scenario seeder', ['local']);

        $this->call(CompetitionTemplateSeeder::class);

        $actor = LtsUser::query()->where('email', 'lts@gmail.com')->first();

        if (! $actor instanceof LtsUser) {
            throw new RuntimeException('Run the LTS development account seeder before the competition scenario seeder.');
        }

        $this->actor = $actor;
        $this->lifecycle = $competitionLifecycle;
        $largest = max(array_column(self::scenarios(), 'teams'));
        $ssbs = $this->seedSsbs($largest, self::AGES);
        $pools = collect(self::AGES)->mapWithKeys(fn (int $age): array => [$age => $this->teamPool($ssbs, $age)]);
        $created = 0;

        $plans = array_map(fn (array $scenario): array => [...$scenario, 'completed' => false, 'ages' => self::AGES], self::scenarios());

        if ($this->includesCompletedExamples) {
            array_push($plans, ...array_map(fn (array $scenario): array => [...$scenario, 'completed' => true, 'ages' => [self::AGES[0]]], self::completedScenarios()));
        }

        foreach ($plans as $scenario) {
            if (Competition::query()->where('slug', $scenario['slug'])->exists()) {
                continue;
            }

            $competition = $this->competition($scenario);
            $categories = [];

            foreach ($scenario['ages'] as $age) {
                $categories[$age] = $this->category($competition, $scenario['format'], $scenario['teams'], $age);
            }

            $competition = $competitionLifecycle->transition($competition, CompetitionStatus::Registration);

            foreach ($categories as $age => $category) {
                $registered = $this->registerTeams($competition, $category, $pools[$age]->take($scenario['teams']), $entries, $rosterService);

                if ($scenario['completed']) {
                    $this->complete($scenario['format'], $competition, $category->refresh(), $this->strengthByRegistration($registered));
                }
            }

            $created++;
        }

        $this->command?->info("Skenario format kompetisi dibuat: {$created} kompetisi baru dari " . count($plans) . ' skenario.');
    }

    /**
     * @param  array<string, int>  $strength
     */
    private function complete(CompetitionCategoryFormat $format, Competition $competition, CompetitionCategory $category, array $strength): void
    {
        match ($format) {
            CompetitionCategoryFormat::Knockout => $this->completeKnockout($competition, $category, $strength),
            CompetitionCategoryFormat::League => $this->completeLeague($competition, $category, $strength),
            CompetitionCategoryFormat::LeaguePlayoff => $this->completeTwoPhase($competition, $category, $strength, groups: false),
            CompetitionCategoryFormat::GroupKnockout => $this->completeTwoPhase($competition, $category, $strength, groups: true),
        };
    }

    /**
     * Takes only the team the seeder made for each demo SSB, so another team an SSB created itself never joins a scenario.
     *
     * @param  array<string, array{slug: string, teams: array<int, array{team: TournamentTeam, students: list<Student>}>}>  $ssbs
     * @return Collection<int, TournamentTeam>
     */
    private function teamPool(array $ssbs, int $age): Collection
    {
        return collect($ssbs)
            ->map(fn (array $ssb): TournamentTeam => $ssb['teams'][$age]['team'])
            ->sortBy('name')
            ->values();
    }

    /**
     * @param  array{slug: string, name: string, format: CompetitionCategoryFormat, description: string, completed: bool}  $scenario
     */
    private function competition(array $scenario): Competition
    {
        return Competition::query()->create([
            'slug' => $scenario['slug'],
            'name' => $scenario['name'],
            'type' => in_array($scenario['format'], [CompetitionCategoryFormat::League, CompetitionCategoryFormat::LeaguePlayoff], true)
                ? CompetitionType::League
                : CompetitionType::Tournament,
            'season_label' => '2027',
            'starts_on' => $scenario['completed'] ? now()->subDays(60)->toDateString() : now()->addDays(14)->toDateString(),
            'ends_on' => $scenario['completed'] ? now()->subDays(10)->toDateString() : now()->addDays(60)->toDateString(),
            'description' => $scenario['description'],
        ]);
    }

    private function category(Competition $competition, CompetitionCategoryFormat $format, int $teamLimit, int $age): CompetitionCategory
    {
        $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(['age' => $age], ['name' => 'U' . $age, 'is_active' => true]);
        $template = fn (string $key): string => (string) CompetitionTemplate::query()->where('key', $key)->valueOrFail('id');

        $attributes = [
            'name' => $ageGroup->name,
            'competition_age_group_id' => $ageGroup->getKey(),
            'code' => 'U' . $age,
            'slug' => 'u' . $age,
            'sort_order' => $age,
            'is_active' => true,
            'max_roster_size' => 16,
            'points_for_win' => 3,
            'points_for_draw' => 1,
            'points_for_loss' => 0,
            'registration_fee' => 0,
            'standings_tie_breakers' => ['goal_difference', 'goals_for', 'head_to_head_points', 'head_to_head_goal_difference', 'head_to_head_goals_for'],
        ];

        $attributes += match ($format) {
            CompetitionCategoryFormat::Knockout => [
                'competition_template_id' => $template(CompetitionTemplate::CUP_SINGLE_MATCH),
                'team_limit' => $teamLimit,
            ],
            CompetitionCategoryFormat::GroupKnockout => [
                'competition_template_id' => $template(CompetitionTemplate::CUP_SINGLE_MATCH),
                'uses_group_stage' => true,
                'phase_template_id' => $template(CompetitionTemplate::LEAGUE_SINGLE_ROUND),
                'knockout_qualifier_count' => 8,
                'team_limit' => $teamLimit,
            ],
            CompetitionCategoryFormat::League => [
                'competition_template_id' => $template(CompetitionTemplate::LEAGUE_SINGLE_ROUND),
            ],
            CompetitionCategoryFormat::LeaguePlayoff => [
                'competition_template_id' => $template(CompetitionTemplate::LEAGUE_SINGLE_ROUND),
                'phase_template_id' => $template(CompetitionTemplate::CUP_SINGLE_MATCH),
                'knockout_qualifier_count' => 4,
            ],
        };

        return $competition->categories()->create($attributes);
    }

    /**
     * @param  Collection<int, TournamentTeam>  $teams
     * @return list<CompetitionEntry>
     */
    private function registerTeams(
        Competition $competition,
        CompetitionCategory $category,
        Collection $teams,
        CompetitionEntryLifecycleService $entries,
        CompetitionRosterService $rosterService,
    ): array {
        $registered = [];

        foreach ($teams->values() as $team) {
            $entry = $this->approvedEntry($competition, $category, $team, $entries, $this->actor);
            $students = Student::query()
                ->whereIn('id', TournamentRoster::query()->where('tournament_team_id', $team->getKey())->pluck('student_id'))
                ->orderBy('name')
                ->get()
                ->all();
            $this->verifiedCompetitionRoster($entry, $students, $rosterService, $this->actor);
            $registered[] = $entry;
        }

        return $registered;
    }
}
