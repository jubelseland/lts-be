<?php

namespace Database\Seeders;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use Database\Seeders\Concerns\RegistersApprovedDemoEntries;
use Database\Seeders\Concerns\SeedsDemoSsbs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CompetitionDemoSeeder extends Seeder
{
    use RegistersApprovedDemoEntries;
    use SeedsDemoSsbs;

    private const CUP_TEAM_LIMIT = 16;

    public function run(
        CompetitionEntryLifecycleService $entries,
        CompetitionLifecycleService $competitionLifecycle,
        CompetitionRosterService $rosterService,
    ): void {
        if (! app()->environment('local')) {
            throw new RuntimeException('Competition demo data may only be seeded in the local environment.');
        }

        $this->call(CompetitionTemplateSeeder::class);

        DB::transaction(function () use (
            $entries,
            $competitionLifecycle,
            $rosterService,
        ): void {
            $ltsActor = LtsUser::query()->where('email', 'lts@gmail.com')->first();

            if (! $ltsActor instanceof LtsUser) {
                throw new RuntimeException('Run the LTS development account seeder before the competition demo seeder.');
            }

            $ssbData = $this->seedSsbs();

            $cupSpecs = [
                [
                    'slug' => 'liga-topskor-development-cup-2027',
                    'name' => 'Liga TopSkor Development Cup 2027',
                    'season' => '2027',
                    'starts_on' => now()->addDays(30)->toDateString(),
                    'ends_on' => now()->addDays(60)->toDateString(),
                    'ssb_offset' => 0,
                ],
                [
                    'slug' => 'liga-topskor-nusantara-cup-2027',
                    'name' => 'Liga TopSkor Nusantara Cup 2027',
                    'season' => '2027',
                    'starts_on' => now()->addDays(75)->toDateString(),
                    'ends_on' => now()->addDays(105)->toDateString(),
                    'ssb_offset' => 4,
                ],
            ];

            $entryCount = 0;

            foreach ($cupSpecs as $cupSpec) {
                $competition = $this->competition(
                    slug: $cupSpec['slug'],
                    name: $cupSpec['name'],
                    season: $cupSpec['season'],
                    startsOn: $cupSpec['starts_on'],
                    endsOn: $cupSpec['ends_on'],
                );

                $categories = $this->categories($competition);

                if ($competition->status === CompetitionStatus::Draft) {
                    $competition = $competitionLifecycle->transition($competition, CompetitionStatus::Registration);
                }

                $cupSsbs = array_slice($ssbData, $cupSpec['ssb_offset'], self::CUP_TEAM_LIMIT, true);

                foreach ([12, 14] as $age) {
                    $category = $categories[$age];

                    foreach ($cupSsbs as $ssb) {
                        $teamData = $ssb['teams'][$age];
                        $entry = $this->approvedEntry($competition, $category, $teamData['team'], $entries, $ltsActor);
                        $this->verifiedCompetitionRoster($entry, $teamData['students'], $rosterService, $ltsActor);
                        $entryCount++;
                    }
                }
            }

            $leagueSpecs = [
                [
                    'slug' => 'liga-topskor-development-league-2027',
                    'name' => 'Liga TopSkor Development League 2027',
                    'season' => '2027',
                    'starts_on' => now()->addDays(30)->toDateString(),
                    'ends_on' => now()->addDays(90)->toDateString(),
                    'age' => 14,
                    'description' => 'Kompetisi Liga contoh dengan dua puluh tim SSB U14 yang sudah disetujui. Jadwal satu putaran dibuat manual dari modul Bagan Liga.',
                ],
                [
                    'slug' => 'liga-topskor-nusantara-league-2027',
                    'name' => 'Liga TopSkor Nusantara League 2027',
                    'season' => '2027',
                    'starts_on' => now()->addDays(100)->toDateString(),
                    'ends_on' => now()->addDays(160)->toDateString(),
                    'age' => 12,
                    'description' => 'Kompetisi Liga kedua dengan dua puluh tim SSB U12 yang sudah disetujui. Jadwal satu putaran dibuat manual dari modul Bagan Liga.',
                ],
            ];

            $leagueEntryCount = 0;

            foreach ($leagueSpecs as $leagueSpec) {
                $leagueCompetition = $this->competition(
                    slug: $leagueSpec['slug'],
                    name: $leagueSpec['name'],
                    season: $leagueSpec['season'],
                    startsOn: $leagueSpec['starts_on'],
                    endsOn: $leagueSpec['ends_on'],
                    type: CompetitionType::League,
                    description: $leagueSpec['description'],
                );
                $leagueCategory = $this->leagueCategory($leagueCompetition, $leagueSpec['age']);

                if ($leagueCompetition->status === CompetitionStatus::Draft) {
                    $leagueCompetition = $competitionLifecycle->transition($leagueCompetition, CompetitionStatus::Registration);
                }

                foreach ($ssbData as $ssb) {
                    $teamData = $ssb['teams'][$leagueSpec['age']];
                    $entry = $this->approvedEntry($leagueCompetition, $leagueCategory, $teamData['team'], $entries, $ltsActor);
                    $this->verifiedCompetitionRoster($entry, $teamData['students'], $rosterService, $ltsActor);
                    $leagueEntryCount++;
                }
            }

            $this->command?->info(
                'Competition demo data seeded: ' . count($ssbData) . ' SSB; '
                . count($cupSpecs) . ' kompetisi CUP (' . $entryCount . ' pendaftaran disetujui) dan '
                . count($leagueSpecs) . ' kompetisi Liga (' . $leagueEntryCount . ' pendaftaran disetujui). '
                . 'Grup, babak, pertandingan, hasil, dan klasemen belum dibuat.',
            );
        }, 3);
    }

    private function competition(
        string $slug,
        string $name,
        string $season,
        string $startsOn,
        string $endsOn,
        CompetitionType $type = CompetitionType::Tournament,
        ?string $description = null,
    ): Competition {
        $competition = Competition::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'type' => $type,
                'season_label' => $season,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'description' => $description ?? 'Kompetisi CUP contoh untuk mencoba pendaftaran tim SSB dan persetujuan admin. Bagan dibuat manual dari modul Bagan CUP.',
            ],
        );

        if ($competition->type !== $type) {
            $competition->forceFill(['type' => $type])->save();
        }

        return $competition;
    }

    /**
     * @return array<int, CompetitionCategory>
     */
    private function categories(Competition $competition): array
    {
        $categories = [];

        foreach ([12, 14] as $age) {
            $code = 'U' . $age;
            $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(
                ['age' => $age],
                ['name' => $code, 'is_active' => true],
            );
            $templateId = CompetitionTemplate::query()
                ->where('key', CompetitionTemplate::CUP_SINGLE_MATCH)
                ->valueOrFail('id');

            $categories[$age] = CompetitionCategory::query()->firstOrCreate(
                ['competition_id' => $competition->getKey(), 'slug' => strtolower($code)],
                [
                    'name' => $ageGroup->name,
                    'competition_age_group_id' => $ageGroup->getKey(),
                    'competition_template_id' => $templateId,
                    'code' => $code,
                    'sort_order' => $age,
                    'is_active' => true,
                    'notes' => 'Kategori untuk tim berusia ' . $age . ' tahun.',
                    'max_roster_size' => 16,
                    'team_limit' => self::CUP_TEAM_LIMIT,
                    'points_for_win' => 3,
                    'points_for_draw' => 1,
                    'points_for_loss' => 0,
                    'standings_tie_breakers' => [
                        'goal_difference',
                        'goals_for',
                        'head_to_head_points',
                        'head_to_head_goal_difference',
                        'head_to_head_goals_for',
                    ],
                    'registration_fee' => 0,
                ],
            );

            if ((string) $categories[$age]->competition_template_id !== (string) $templateId
                || $categories[$age]->team_limit !== self::CUP_TEAM_LIMIT) {
                $categories[$age]->forceFill([
                    'competition_template_id' => $templateId,
                    'team_limit' => self::CUP_TEAM_LIMIT,
                ])->save();
            }
        }

        return $categories;
    }

    private function leagueCategory(Competition $competition, int $age = 14): CompetitionCategory
    {
        $code = 'U' . $age;
        $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(
            ['age' => $age],
            ['name' => $code, 'is_active' => true],
        );
        if (! $ageGroup->is_active) {
            $ageGroup->forceFill(['is_active' => true])->save();
        }
        $category = CompetitionCategory::query()->firstOrCreate(
            ['competition_id' => $competition->getKey(), 'slug' => strtolower($code)],
            [
                'name' => $ageGroup->name,
                'competition_age_group_id' => $ageGroup->getKey(),
                'code' => $code,
                'sort_order' => $age,
                'is_active' => true,
                'notes' => 'Liga satu putaran untuk tim ' . $code . ' dari SSB peserta demo.',
                'max_roster_size' => 16,
                'points_for_win' => 3,
                'points_for_draw' => 1,
                'points_for_loss' => 0,
                'standings_tie_breakers' => [
                    'goal_difference',
                    'goals_for',
                    'head_to_head_points',
                    'head_to_head_goal_difference',
                    'head_to_head_goals_for',
                ],
                'registration_fee' => 0,
            ],
        );

        $templateId = CompetitionTemplate::query()
            ->where('key', CompetitionTemplate::LEAGUE_SINGLE_ROUND)
            ->valueOrFail('id');

        if (($category->competition_template_id !== $templateId || $category->team_limit !== null || ! $category->is_active)
            && ! $category->matches()->exists()) {
            $category->forceFill([
                'competition_template_id' => $templateId,
                'team_limit' => null,
                'is_active' => true,
            ])->save();
        }

        return $category;
    }
}
