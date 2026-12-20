<?php

namespace Database\Seeders\Concerns;

use App\Models\AgeClass;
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
use App\Support\DemoSeedingGuard;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the 20 demo SSBs with an admin, U12 and U14 squads, tournament teams and 12 accepted players per age group.
 */
trait SeedsDemoSsbs
{
    /**
     * @param  int|null  $limit  Seeds only the first SSBs of the list when given.
     * @param  list<int>  $ages  Age groups to create a squad, team and 12 players for.
     * @return array<string, array{slug: string, teams: array<int, array{team: TournamentTeam, students: list<Student>}>}>
     */
    private function seedSsbs(?int $limit = null, array $ages = [12, 14]): array
    {
        $ssbs = [
            ['slug' => 'development', 'name' => 'SSB Garuda Muda Jakarta', 'brand' => 'Garuda Muda', 'city' => 'Jakarta', 'nisn_offset' => 10, 'nik_offset' => 10],
            ['slug' => 'development-alt', 'name' => 'SSB Tunas Cakrawala Bandung', 'brand' => 'Tunas Cakrawala', 'city' => 'Bandung', 'nisn_offset' => 20, 'nik_offset' => 20],
            ['slug' => 'development-bintang-surabaya', 'name' => 'SSB Bintang Surabaya', 'brand' => 'Bintang', 'city' => 'Surabaya', 'nisn_offset' => 30, 'nik_offset' => 30],
            ['slug' => 'development-pelita-yogyakarta', 'name' => 'SSB Pelita Nusantara Yogyakarta', 'brand' => 'Pelita Nusantara', 'city' => 'Yogyakarta', 'nisn_offset' => 40, 'nik_offset' => 40],
            ['slug' => 'development-satria-semarang', 'name' => 'SSB Satria Muda Semarang', 'brand' => 'Satria Muda', 'city' => 'Semarang', 'nisn_offset' => 50, 'nik_offset' => 50],
            ['slug' => 'development-pusaka-samarinda', 'name' => 'SSB Pusaka Samarinda', 'brand' => 'Pusaka', 'city' => 'Samarinda', 'nisn_offset' => 60, 'nik_offset' => 60],
            ['slug' => 'development-mutiara-makassar', 'name' => 'SSB Mutiara Makassar', 'brand' => 'Mutiara', 'city' => 'Makassar', 'nisn_offset' => 70, 'nik_offset' => 70],
            ['slug' => 'development-medan-united', 'name' => 'SSB Medan United', 'brand' => 'Medan United', 'city' => 'Medan', 'nisn_offset' => 80, 'nik_offset' => 80],
            ['slug' => 'development-rajawali-bekasi', 'name' => 'SSB Rajawali Bekasi', 'brand' => 'Rajawali', 'city' => 'Bekasi', 'nisn_offset' => 90, 'nik_offset' => 90],
            ['slug' => 'development-elang-tangerang', 'name' => 'SSB Elang Putra Tangerang', 'brand' => 'Elang Putra', 'city' => 'Tangerang', 'nisn_offset' => 100, 'nik_offset' => 100],
            ['slug' => 'development-panser-depok', 'name' => 'SSB Panser Junior Depok', 'brand' => 'Panser Junior', 'city' => 'Depok', 'nisn_offset' => 110, 'nik_offset' => 110],
            ['slug' => 'development-kencana-bogor', 'name' => 'SSB Kencana Muda Bogor', 'brand' => 'Kencana Muda', 'city' => 'Bogor', 'nisn_offset' => 120, 'nik_offset' => 120],
            ['slug' => 'development-persada-malang', 'name' => 'SSB Persada Malang', 'brand' => 'Persada', 'city' => 'Malang', 'nisn_offset' => 130, 'nik_offset' => 130],
            ['slug' => 'development-andalas-padang', 'name' => 'SSB Andalas Muda Padang', 'brand' => 'Andalas Muda', 'city' => 'Padang', 'nisn_offset' => 140, 'nik_offset' => 140],
            ['slug' => 'development-sriwijaya-palembang', 'name' => 'SSB Sriwijaya Putra Palembang', 'brand' => 'Sriwijaya Putra', 'city' => 'Palembang', 'nisn_offset' => 150, 'nik_offset' => 150],
            ['slug' => 'development-khatulistiwa-pontianak', 'name' => 'SSB Khatulistiwa Pontianak', 'brand' => 'Khatulistiwa', 'city' => 'Pontianak', 'nisn_offset' => 160, 'nik_offset' => 160],
            ['slug' => 'development-dewata-denpasar', 'name' => 'SSB Dewata United Denpasar', 'brand' => 'Dewata United', 'city' => 'Denpasar', 'nisn_offset' => 170, 'nik_offset' => 170],
            ['slug' => 'development-cendrawasih-jayapura', 'name' => 'SSB Cendrawasih Jayapura', 'brand' => 'Cendrawasih', 'city' => 'Jayapura', 'nisn_offset' => 180, 'nik_offset' => 180],
            ['slug' => 'development-samudra-balikpapan', 'name' => 'SSB Samudra Balikpapan', 'brand' => 'Samudra', 'city' => 'Balikpapan', 'nisn_offset' => 190, 'nik_offset' => 190],
            ['slug' => 'development-cahaya-solo', 'name' => 'SSB Cahaya Putra Solo', 'brand' => 'Cahaya Putra', 'city' => 'Solo', 'nisn_offset' => 200, 'nik_offset' => 200],
        ];
        $firstNames = ['Raka', 'Fikri', 'Dimas', 'Naufal', 'Reza', 'Rafi', 'Daffa', 'Rizwan', 'Arkan', 'Fauzan', 'Bima', 'Ilham', 'Farhan', 'Aldi', 'Rizky', 'Aditya', 'Rangga', 'Bagas', 'Farel', 'Yusuf'];
        $familyNames = ['Pratama', 'Ramadhan', 'Saputra', 'Akbar', 'Maulana', 'Alfarizi', 'Prakoso', 'Hakim', 'Hidayat', 'Firmansyah', 'Setiawan', 'Nugraha', 'Kurniawan', 'Permana', 'Santoso', 'Wijaya', 'Putra', 'Herlambang', 'Pangestu', 'Wicaksono'];
        if ($limit !== null) {
            $ssbs = array_slice($ssbs, 0, $limit);
        }

        $adminPermissionIds = Permission::query()->pluck('id')->all();
        $adminPassword = Hash::make(DemoSeedingGuard::password('ssb_admin_password'));

        $result = [];

        foreach ($ssbs as $ssbIndex => $ssb) {
            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => $ssb['slug']],
                ['name' => $ssb['name'], 'short_name' => $ssb['brand'], 'main_city' => $ssb['city'], 'status' => 'active'],
            );
            $tenant->forceFill([
                'name' => $ssb['name'],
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
                ['password' => $adminPassword, 'is_active' => true],
            );
            $assignedBy->forceFill(['is_active' => true])->save();
            $assignedBy->roles()->syncWithoutDetaching([$adminRole->getKey()]);

            $result[$ssb['slug']] = ['slug' => $ssb['slug'], 'teams' => []];

            foreach ($ages as $age) {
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
}
