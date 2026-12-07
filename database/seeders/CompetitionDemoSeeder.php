<?php

namespace Database\Seeders;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class CompetitionDemoSeeder extends Seeder
{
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

    /**
     * @return array<string, array{slug: string, teams: array<int, array{team: TournamentTeam, students: list<Student>}>}>
     */
    private function seedSsbs(): array
    {
        $ssbs = [
            ['slug' => 'development', 'subdomain' => 'development', 'name' => 'SSB Garuda Muda Jakarta', 'brand' => 'Garuda Muda', 'city' => 'Jakarta', 'nisn_offset' => 10, 'nik_offset' => 10],
            ['slug' => 'development-alt', 'subdomain' => 'tunas-cakrawala', 'name' => 'SSB Tunas Cakrawala Bandung', 'brand' => 'Tunas Cakrawala', 'city' => 'Bandung', 'nisn_offset' => 20, 'nik_offset' => 20],
            ['slug' => 'development-bintang-surabaya', 'subdomain' => 'bintang-surabaya', 'name' => 'SSB Bintang Surabaya', 'brand' => 'Bintang', 'city' => 'Surabaya', 'nisn_offset' => 30, 'nik_offset' => 30],
            ['slug' => 'development-pelita-yogyakarta', 'subdomain' => 'pelita-nusantara', 'name' => 'SSB Pelita Nusantara Yogyakarta', 'brand' => 'Pelita Nusantara', 'city' => 'Yogyakarta', 'nisn_offset' => 40, 'nik_offset' => 40],
            ['slug' => 'development-satria-semarang', 'subdomain' => 'satria-muda', 'name' => 'SSB Satria Muda Semarang', 'brand' => 'Satria Muda', 'city' => 'Semarang', 'nisn_offset' => 50, 'nik_offset' => 50],
            ['slug' => 'development-pusaka-samarinda', 'subdomain' => 'pusaka-samarinda', 'name' => 'SSB Pusaka Samarinda', 'brand' => 'Pusaka', 'city' => 'Samarinda', 'nisn_offset' => 60, 'nik_offset' => 60],
            ['slug' => 'development-mutiara-makassar', 'subdomain' => 'mutiara-makassar', 'name' => 'SSB Mutiara Makassar', 'brand' => 'Mutiara', 'city' => 'Makassar', 'nisn_offset' => 70, 'nik_offset' => 70],
            ['slug' => 'development-medan-united', 'subdomain' => 'medan-united', 'name' => 'SSB Medan United', 'brand' => 'Medan United', 'city' => 'Medan', 'nisn_offset' => 80, 'nik_offset' => 80],
            ['slug' => 'development-rajawali-bekasi', 'subdomain' => 'rajawali-bekasi', 'name' => 'SSB Rajawali Bekasi', 'brand' => 'Rajawali', 'city' => 'Bekasi', 'nisn_offset' => 90, 'nik_offset' => 90],
            ['slug' => 'development-elang-tangerang', 'subdomain' => 'elang-tangerang', 'name' => 'SSB Elang Putra Tangerang', 'brand' => 'Elang Putra', 'city' => 'Tangerang', 'nisn_offset' => 100, 'nik_offset' => 100],
            ['slug' => 'development-panser-depok', 'subdomain' => 'panser-depok', 'name' => 'SSB Panser Junior Depok', 'brand' => 'Panser Junior', 'city' => 'Depok', 'nisn_offset' => 110, 'nik_offset' => 110],
            ['slug' => 'development-kencana-bogor', 'subdomain' => 'kencana-bogor', 'name' => 'SSB Kencana Muda Bogor', 'brand' => 'Kencana Muda', 'city' => 'Bogor', 'nisn_offset' => 120, 'nik_offset' => 120],
            ['slug' => 'development-persada-malang', 'subdomain' => 'persada-malang', 'name' => 'SSB Persada Malang', 'brand' => 'Persada', 'city' => 'Malang', 'nisn_offset' => 130, 'nik_offset' => 130],
            ['slug' => 'development-andalas-padang', 'subdomain' => 'andalas-padang', 'name' => 'SSB Andalas Muda Padang', 'brand' => 'Andalas Muda', 'city' => 'Padang', 'nisn_offset' => 140, 'nik_offset' => 140],
            ['slug' => 'development-sriwijaya-palembang', 'subdomain' => 'sriwijaya-palembang', 'name' => 'SSB Sriwijaya Putra Palembang', 'brand' => 'Sriwijaya Putra', 'city' => 'Palembang', 'nisn_offset' => 150, 'nik_offset' => 150],
            ['slug' => 'development-khatulistiwa-pontianak', 'subdomain' => 'khatulistiwa-pontianak', 'name' => 'SSB Khatulistiwa Pontianak', 'brand' => 'Khatulistiwa', 'city' => 'Pontianak', 'nisn_offset' => 160, 'nik_offset' => 160],
            ['slug' => 'development-dewata-denpasar', 'subdomain' => 'dewata-denpasar', 'name' => 'SSB Dewata United Denpasar', 'brand' => 'Dewata United', 'city' => 'Denpasar', 'nisn_offset' => 170, 'nik_offset' => 170],
            ['slug' => 'development-cendrawasih-jayapura', 'subdomain' => 'cendrawasih-jayapura', 'name' => 'SSB Cendrawasih Jayapura', 'brand' => 'Cendrawasih', 'city' => 'Jayapura', 'nisn_offset' => 180, 'nik_offset' => 180],
            ['slug' => 'development-samudra-balikpapan', 'subdomain' => 'samudra-balikpapan', 'name' => 'SSB Samudra Balikpapan', 'brand' => 'Samudra', 'city' => 'Balikpapan', 'nisn_offset' => 190, 'nik_offset' => 190],
            ['slug' => 'development-cahaya-solo', 'subdomain' => 'cahaya-solo', 'name' => 'SSB Cahaya Putra Solo', 'brand' => 'Cahaya Putra', 'city' => 'Solo', 'nisn_offset' => 200, 'nik_offset' => 200],
        ];
        $firstNames = ['Raka', 'Fikri', 'Dimas', 'Naufal', 'Reza', 'Rafi', 'Daffa', 'Rizwan', 'Arkan', 'Fauzan', 'Bima', 'Ilham', 'Farhan', 'Aldi', 'Rizky', 'Aditya', 'Rangga', 'Bagas', 'Farel', 'Yusuf'];
        $familyNames = ['Pratama', 'Ramadhan', 'Saputra', 'Akbar', 'Maulana', 'Alfarizi', 'Prakoso', 'Hakim', 'Hidayat', 'Firmansyah', 'Setiawan', 'Nugraha', 'Kurniawan', 'Permana', 'Santoso', 'Wijaya', 'Putra', 'Herlambang', 'Pangestu', 'Wicaksono'];
        $adminPermissionIds = Permission::query()->pluck('id')->all();

        $result = [];

        foreach ($ssbs as $ssbIndex => $ssb) {
            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => $ssb['slug']],
                ['name' => $ssb['name'], 'short_name' => $ssb['brand'], 'main_city' => $ssb['city'], 'status' => 'active'],
            );
            $tenant->forceFill([
                'name' => $ssb['name'],
                'subdomain' => $ssb['subdomain'],
                'short_name' => $ssb['brand'],
                'main_city' => $ssb['city'],
                'status' => 'active',
            ])->save();
            $adminRole = Role::query()->updateOrCreate(
                ['tenant_id' => $tenant->getKey(), 'code' => 'admin'],
                ['name' => 'Administrator', 'is_system' => true],
            );
            $adminRole->permissions()->sync($adminPermissionIds);
            $assignedBy = User::query()->firstOrCreate(
                ['tenant_id' => $tenant->getKey(), 'email' => 'admin@' . $ssb['slug'] . '.test'],
                ['password' => Hash::make('password'), 'is_active' => true],
            );
            $assignedBy->forceFill(['is_active' => true])->save();
            $assignedBy->roles()->syncWithoutDetaching([$adminRole->getKey()]);

            $result[$ssb['slug']] = ['slug' => $ssb['slug'], 'teams' => []];

            foreach ([12, 14] as $age) {
                $ageCode = 'U' . $age;
                $ageClass = AgeClass::query()->firstOrCreate(
                    ['tenant_id' => $tenant->getKey(), 'code' => $ageCode],
                    ['name' => 'Kelompok Usia ' . $ageCode, 'age' => $age, 'is_active' => true],
                );
                $squad = Squad::query()->firstOrCreate(
                    ['tenant_id' => $tenant->getKey(), 'code' => 'DEMO-' . $ageCode],
                    ['age_class_id' => $ageClass->getKey(), 'name' => 'Skuad ' . $ageCode, 'is_active' => true],
                );
                $tournament = Tournament::query()->firstOrCreate(
                    ['tenant_id' => $tenant->getKey(), 'name' => 'Liga TopSkor Demo ' . $ageCode],
                    [
                        'age_class_id' => $ageClass->getKey(),
                        'location' => 'Jakarta dan Bandung',
                        'start_date' => now()->subDay()->toDateString(),
                        'end_date' => now()->addDays(30)->toDateString(),
                        'status' => 'ongoing',
                        'notes' => 'Data contoh untuk mencoba pendaftaran tim turnamen dan roster siswa.',
                    ],
                );
                $team = TournamentTeam::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->getKey(),
                        'tournament_id' => $tournament->getKey(),
                        'squad_id' => $squad->getKey(),
                    ],
                    [
                        'age_class_id' => $ageClass->getKey(),
                        'name' => $ssb['brand'] . ' ' . $ageCode,
                    ],
                );

                if ($team->age_class_id === null) {
                    $team->forceFill(['age_class_id' => $ageClass->getKey()])->save();
                }

                $birthYear = (int) now()->year - $age;
                $agePlayers = [];
                $positions = [
                    'goalkeeper',
                    'defender', 'defender', 'defender', 'defender',
                    'midfielder', 'midfielder', 'midfielder', 'midfielder',
                    'forward', 'forward', 'forward',
                ];
                $extraJerseyNumbers = ['1', '3', '5', '7', '9', '11', '12'];

                foreach (range(0, 11) as $playerIndex) {
                    $givenNameIndex = ($ssbIndex * 7 + $playerIndex + ($age === 14 ? 9 : 0)) % count($firstNames);
                    $familyNameIndex = ($ssbIndex * 5 + $playerIndex + ($age === 14 ? 7 : 0)) % count($familyNames);
                    $agePlayers[] = $firstNames[$givenNameIndex] . ' ' . $familyNames[$familyNameIndex];
                }

                $students = [];

                foreach ($agePlayers as $playerIndex => $playerName) {
                    $serial = ($ssbIndex * 100) + ($age * 10) + $playerIndex + 1;
                    $nisn = (string) (9700000000 + ($ssb['nisn_offset'] * 100) + $serial);
                    $nik = (string) (3200000000000000 + ($ssb['nik_offset'] * 100) + $serial);
                    $birthDate = sprintf('%d-%02d-%02d', $birthYear, ($playerIndex % 12) + 1, (($playerIndex * 3) % 28) + 1);
                    $student = Student::query()->firstOrCreate(
                        ['tenant_id' => $tenant->getKey(), 'nisn' => $nisn],
                        [
                            'nik' => $nik,
                            'nationality' => Student::NATIONALITY_WNI,
                            'name' => $playerName,
                            'birth_date' => $birthDate,
                            'birth_place' => $tenant->main_city ?? ($ssbIndex === 0 ? 'Jakarta' : 'Bandung'),
                            'gender' => 'male',
                            'religion' => 'islam',
                            'address' => $tenant->address,
                            'join_date' => now()->subMonths(8)->toDateString(),
                            'registration_status' => 'accepted',
                            'registration_submitted_at' => now()->subMonths(8),
                            'registration_reviewed_at' => now()->subMonths(8),
                            'registration_notes' => 'Siswa contoh untuk data pengembangan Liga TopSkor.',
                            'player_status' => 'active',
                        ],
                    );

                    if ($student->registration_status !== 'accepted'
                        || $student->player_status !== 'active'
                        || $student->birth_date?->toDateString() !== $birthDate) {
                        $student->forceFill([
                            'birth_date' => $birthDate,
                            'registration_status' => 'accepted',
                            'registration_reviewed_at' => now()->subMonths(8),
                            'player_status' => 'active',
                        ])->save();
                    }

                    StudentSquadMembership::query()->firstOrCreate(
                        [
                            'tenant_id' => $tenant->getKey(),
                            'student_id' => $student->getKey(),
                            'squad_id' => $squad->getKey(),
                            'status' => StudentSquadMembership::STATUS_ACTIVE,
                        ],
                        [
                            'starts_at' => now()->subMonths(8)->toDateString(),
                            'ends_at' => null,
                            'source' => StudentSquadMembership::SOURCE_MANUAL,
                            'notes' => 'Keanggotaan skuad contoh.',
                        ],
                    );

                    $jerseyNumber = $playerIndex < 5
                        ? (string) (($playerIndex + 1) * 2)
                        : $extraJerseyNumbers[$playerIndex - 5];

                    TournamentRoster::query()->firstOrCreate(
                        ['tournament_team_id' => $team->getKey(), 'student_id' => $student->getKey()],
                        [
                            'tenant_id' => $tenant->getKey(),
                            'jersey_number' => $jerseyNumber,
                            'position' => $positions[$playerIndex],
                            'assigned_by' => $assignedBy->getKey(),
                            'assigned_at' => now()->subDays(10),
                            'notes' => 'Pemain contoh skuad ' . $ageCode . '.',
                        ],
                    );

                    $students[] = $student;
                }

                $result[$ssb['slug']]['teams'][$age] = ['team' => $team, 'students' => $students];
            }
        }

        return $result;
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

    private function approvedEntry(
        Competition $competition,
        CompetitionCategory $category,
        TournamentTeam $team,
        CompetitionEntryLifecycleService $lifecycle,
        LtsUser $actor,
    ): CompetitionEntry {
        $entry = CompetitionEntry::query()
            ->where('competition_category_id', $category->getKey())
            ->where('tournament_team_id', $team->getKey())
            ->first();

        $entry ??= $lifecycle->createTeamDraft($competition, $category, $team, 'Pendaftaran tim contoh dari SSB.');

        if ($entry->status === CompetitionEntryStatus::Draft) {
            $entry = $lifecycle->submit($entry, $actor);
        }

        if ($entry->status === CompetitionEntryStatus::Submitted) {
            $entry = $lifecycle->startReview($entry);
        }

        if ($entry->status === CompetitionEntryStatus::UnderReview) {
            $entry = $lifecycle->approve($entry, $actor);
        }

        if ($entry->status !== CompetitionEntryStatus::Approved) {
            throw new RuntimeException("Demo team [{$team->name}] does not have an approved competition entry.");
        }

        return $entry;
    }

    /**
     * @param  list<Student>  $students
     * @return list<CompetitionRoster>
     */
    private function verifiedCompetitionRoster(
        CompetitionEntry $entry,
        array $students,
        CompetitionRosterService $service,
        LtsUser $actor,
    ): array {
        $rosters = [];

        foreach ($students as $index => $student) {
            $roster = CompetitionRoster::query()
                ->where('competition_entry_id', $entry->getKey())
                ->where('student_id', $student->getKey())
                ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                ->first();

            $roster ??= $service->addStudent($entry, $student, $actor, $index + 1);

            if ($roster->status === CompetitionRosterStatus::Pending) {
                $roster = $service->verify($roster, $actor, 'Verifikasi data pemain contoh.');
            }

            if ($roster->status !== CompetitionRosterStatus::Verified) {
                throw new RuntimeException("Student [{$student->getKey()}] does not have a verified competition roster.");
            }

            $rosters[] = $roster;
        }

        return $rosters;
    }
}
