<?php

namespace Database\Seeders;

use App\Enums\MarketplaceCategoryType;
use App\Models\AchievementType;
use App\Models\AgeClass;
use App\Models\Announcement;
use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\HealthPartner;
use App\Models\HomeBanner;
use App\Models\Injury;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\PaymentMethod;
use App\Models\PlayerAchievement;
use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentGuardian;
use App\Models\StudentLeaveRequest;
use App\Models\StudentScholarship;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\UsernameGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DevelopmentFeatureDataSeeder extends Seeder
{
    public function run(): void
    {
        $tenants = Tenant::query()
            ->whereIn('slug', ['development', 'development-alt'])
            ->get();

        if ($tenants->isEmpty()) {
            $tenants = Tenant::query()->where('status', 'active')->get();
        }

        foreach ($tenants as $tenant) {
            $this->seedTenantFeatures($tenant);
        }
    }

    private function seedTenantFeatures(Tenant $tenant): void
    {
        $adminUser = User::query()
            ->where('tenant_id', $tenant->id)
            ->whereHas('roles', fn ($q) => $q->where('code', 'admin'))
            ->first() ?? User::query()->where('tenant_id', $tenant->id)->first();

        // 1. KELOMPOK USIA (Age Classes)
        $ageClasses = $this->seedAgeClasses($tenant);

        // 2. TIM / KELOMPOK LATIHAN (Squads)
        $squads = $this->seedSquads($tenant, $ageClasses);

        // 3. STAFF & PELATIH (Coaches & Staff)
        $coaches = $this->seedCoaches($tenant, $squads);

        // 4. SISWA & WALI (Students, Guardians & Squad Memberships)
        $students = $this->seedStudents($tenant, $squads);

        // 5. PERIODE & JADWAL LATIHAN (Training Periods & Sessions)
        $sessions = $this->seedTrainingSessions($tenant, $squads, $coaches, $adminUser);

        // 6. ABSENSI (Attendance for Sessions)
        $this->seedAttendance($tenant, $sessions, $students, $coaches, $adminUser);

        // 7. PERMOHONAN IZIN (Leave Requests)
        $this->seedLeaveRequests($tenant, $students, $coaches, $adminUser);

        // 8. KEUANGAN & TAGIHAN (Finance Bills, Payments & Scholarships)
        $this->seedFinance($tenant, $students);

        // 9. KESEHATAN & CEDERA (Health Partner & Injuries)
        $this->seedHealthAndInjuries($tenant, $students, $adminUser);

        // 10. TURNAMEN & PERTANDINGAN (Tournaments, Teams & Matches)
        $this->seedTournaments($tenant, $ageClasses, $squads, $students, $adminUser);

        // 11. PRESTASI & RAPOR SISWA (Achievements & Player Reports)
        $this->seedAchievementsAndReports($tenant, $students, $squads, $sessions['period'], $adminUser);

        // 12. MARKETPLACE / TOKO SSB (Categories, Products, Banners & Orders)
        $this->seedMarketplace($tenant, $adminUser);

        // 13. PENGUMUMAN (Announcements)
        $this->seedAnnouncements($tenant, $adminUser);
    }

    /** @return array<string, AgeClass> */
    private function seedAgeClasses(Tenant $tenant): array
    {
        $defs = [
            'U-10' => ['name' => 'Kelompok Usia U-10', 'age' => 10],
            'U-12' => ['name' => 'Kelompok Usia U-12', 'age' => 12],
            'U-14' => ['name' => 'Kelompok Usia U-14', 'age' => 14],
            'U-16' => ['name' => 'Kelompok Usia U-16', 'age' => 16],
        ];

        $results = [];
        foreach ($defs as $code => $data) {
            $results[$code] = AgeClass::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                [
                    'name' => $data['name'],
                    'age' => $data['age'],
                    'is_active' => true,
                ],
            );
        }

        return $results;
    }

    /**
     * @param  array<string, AgeClass>  $ageClasses
     * @return array<string, Squad>
     */
    private function seedSquads(Tenant $tenant, array $ageClasses): array
    {
        $defs = [
            'SQ-U10' => ['name' => 'Garuda Muda U-10', 'age_class' => 'U-10'],
            'SQ-U12' => ['name' => 'Rajawali U-12', 'age_class' => 'U-12'],
            'SQ-U14' => ['name' => 'Elang Emas U-14', 'age_class' => 'U-14'],
            'SQ-U16' => ['name' => 'Harimau U-16', 'age_class' => 'U-16'],
        ];

        $results = [];
        foreach ($defs as $code => $data) {
            $ageClass = $ageClasses[$data['age_class']] ?? null;
            if (! $ageClass) {
                continue;
            }

            $results[$code] = Squad::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                [
                    'age_class_id' => $ageClass->id,
                    'name' => $data['name'],
                    'is_active' => true,
                ],
            );
        }

        return $results;
    }

    /**
     * @param  array<string, Squad>  $squads
     * @return array<int, CoachProfile>
     */
    private function seedCoaches(Tenant $tenant, array $squads): array
    {
        $coachRole = Role::query()->where('tenant_id', $tenant->id)->where('code', 'pelatih')->first();

        $coachData = [
            [
                'name' => 'Coach Budi Santoso',
                'email' => 'coach.budi.' . $tenant->slug . '@ssb.test',
                'license' => 'LIC-AFC-B-001',
                'number' => 'EMP-COACH-01',
                'phone' => '081234567891',
                'squad' => 'SQ-U12',
                'role_type' => 'head_coach',
            ],
            [
                'name' => 'Coach Hendra Wijaya',
                'email' => 'coach.hendra.' . $tenant->slug . '@ssb.test',
                'license' => 'LIC-PSSI-C-002',
                'number' => 'EMP-COACH-02',
                'phone' => '081234567892',
                'squad' => 'SQ-U10',
                'role_type' => 'head_coach',
            ],
            [
                'name' => 'Coach Doni Prasetyo',
                'email' => 'coach.doni.' . $tenant->slug . '@ssb.test',
                'license' => 'LIC-GK-003',
                'number' => 'EMP-COACH-03',
                'phone' => '081234567893',
                'squad' => 'SQ-U14',
                'role_type' => 'assistant_coach',
            ],
        ];

        $profiles = [];
        foreach ($coachData as $data) {
            $user = User::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'email' => $data['email']],
                [
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ],
            );

            if ($coachRole) {
                $user->roles()->syncWithoutDetaching([$coachRole->id]);
            }

            $employee = Employee::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'employee_number' => $data['number']],
                [
                    'user_id' => $user->id,
                    'full_name' => $data['name'],
                    'phone' => $data['phone'],
                    'employment_status' => 'active',
                    'is_active' => true,
                    'join_date' => now()->subYears(2)->toDateString(),
                ],
            );

            $profile = CoachProfile::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'employee_id' => $employee->id],
                [
                    'license_number' => $data['license'],
                ],
            );

            $profiles[] = $profile;

            if (isset($squads[$data['squad']])) {
                $assignmentType = $data['role_type'] === 'head_coach' ? CoachSquadAssignment::TYPE_HEAD : CoachSquadAssignment::TYPE_ASSISTANT;

                if ($assignmentType === CoachSquadAssignment::TYPE_HEAD) {
                    CoachSquadAssignment::query()
                        ->where('tenant_id', $tenant->id)
                        ->where('squad_id', $squads[$data['squad']]->id)
                        ->where('assignment_type', CoachSquadAssignment::TYPE_HEAD)
                        ->where('coach_profile_id', '!=', $profile->id)
                        ->update(['is_active' => false]);
                }

                CoachSquadAssignment::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'coach_profile_id' => $profile->id,
                        'squad_id' => $squads[$data['squad']]->id,
                    ],
                    [
                        'assignment_type' => $assignmentType,
                        'starts_at' => now()->subYear()->toDateString(),
                        'is_active' => true,
                    ],
                );
            }
        }

        return $profiles;
    }

    /**
     * @param  array<string, Squad>  $squads
     * @return array<int, Student>
     */
    private function seedStudents(Tenant $tenant, array $squads): array
    {
        $studentRole = Role::query()->where('tenant_id', $tenant->id)->where('code', 'siswa')->first();

        $studentsInfo = [
            ['name' => 'Rizky Pratama', 'birth_date' => '2016-04-12', 'gender' => 'male', 'squad' => 'SQ-U10', 'parent' => 'Bambang Pratama', 'parent_phone' => '082111110001'],
            ['name' => 'Muhammad Fajar', 'birth_date' => '2016-08-20', 'gender' => 'male', 'squad' => 'SQ-U10', 'parent' => 'Agus Setiawan', 'parent_phone' => '082111110002'],
            ['name' => 'Dimas Anggara', 'birth_date' => '2014-02-15', 'gender' => 'male', 'squad' => 'SQ-U12', 'parent' => 'Surya Anggara', 'parent_phone' => '082111110003'],
            ['name' => 'Kevin Maulana', 'birth_date' => '2014-06-10', 'gender' => 'male', 'squad' => 'SQ-U12', 'parent' => 'Irwan Maulana', 'parent_phone' => '082111110004'],
            ['name' => 'Aldy Firmansyah', 'birth_date' => '2014-11-25', 'gender' => 'male', 'squad' => 'SQ-U12', 'parent' => 'Firmansyah', 'parent_phone' => '082111110005'],
            ['name' => 'Bagas Saputra', 'birth_date' => '2012-03-18', 'gender' => 'male', 'squad' => 'SQ-U14', 'parent' => 'Hadi Saputra', 'parent_phone' => '082111110006'],
            ['name' => 'Daffa Arkan', 'birth_date' => '2012-09-05', 'gender' => 'male', 'squad' => 'SQ-U14', 'parent' => 'Arkan Sulaeman', 'parent_phone' => '082111110007'],
            ['name' => 'Rayhan Kurniawan', 'birth_date' => '2010-01-30', 'gender' => 'male', 'squad' => 'SQ-U16', 'parent' => 'Kurniawan Dwi', 'parent_phone' => '082111110008'],
        ];

        $createdStudents = [];

        foreach ($studentsInfo as $idx => $info) {
            $email = 'siswa.' . ($idx + 1) . '.' . $tenant->slug . '@ssb.test';
            $password = Carbon::parse($info['birth_date'])->format('dmy');

            $user = User::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'email' => $email],
                [
                    'password' => Hash::make($password),
                    'is_active' => true,
                    'username' => app(UsernameGenerator::class)->generate($tenant->id, $info['name']),
                ],
            );

            if ($studentRole) {
                $user->roles()->syncWithoutDetaching([$studentRole->id]);
            }

            $student = Student::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $user->id],
                [
                    'name' => $info['name'],
                    'nik' => '3273' . str_pad((string) ($idx + 100), 12, '0', STR_PAD_LEFT),
                    'nisn' => '00' . str_pad((string) ($idx + 10000000), 8, '0', STR_PAD_LEFT),
                    'birth_date' => $info['birth_date'],
                    'birth_place' => 'Bandung',
                    'gender' => $info['gender'],
                    'religion' => 'islam',
                    'nationality' => Student::NATIONALITY_WNI,
                    'address' => 'Jl. Cisaranten No. ' . ($idx + 12) . ', Bandung',
                    'phone' => $info['parent_phone'],
                    'join_date' => now()->subMonths(6)->toDateString(),
                    'registration_status' => 'accepted',
                    'registration_submitted_at' => now()->subMonths(6),
                    'player_status' => 'active',
                ],
            );

            StudentGuardian::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'student_id' => $student->id],
                [
                    'name' => $info['parent'],
                    'relation' => 'Ayah',
                    'phone' => $info['parent_phone'],
                    'is_primary_contact' => true,
                    'is_emergency_contact' => true,
                ],
            );

            if (isset($squads[$info['squad']])) {
                StudentSquadMembership::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'student_id' => $student->id,
                    ],
                    [
                        'squad_id' => $squads[$info['squad']]->id,
                        'starts_at' => now()->subMonths(6)->toDateString(),
                        'status' => StudentSquadMembership::STATUS_ACTIVE,
                        'source' => StudentSquadMembership::SOURCE_MANUAL,
                    ],
                );
            }

            $createdStudents[] = $student;
        }

        return $createdStudents;
    }

    /**
     * @param  array<string, Squad>  $squads
     * @param  array<int, CoachProfile>  $coaches
     * @return array{period: TrainingPeriod, sessions: array<int, TrainingSession>}
     */
    private function seedTrainingSessions(Tenant $tenant, array $squads, array $coaches, ?User $adminUser): array
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->first();

        if ($period) {
            $period->update([
                'start_date' => $period->start_date ?: now()->startOfYear()->toDateString(),
                'end_date' => $period->end_date ?: now()->endOfYear()->toDateString(),
            ]);
        } else {
            $period = TrainingPeriod::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Periode Akademik 2026/2027'],
                [
                    'start_date' => now()->startOfYear()->toDateString(),
                    'end_date' => now()->endOfYear()->toDateString(),
                    'is_active' => true,
                ],
            );
        }

        $primarySquad = $squads['SQ-U12'] ?? reset($squads);
        $primaryCoach = $coaches[0] ?? null;

        $sessionTemplates = [
            ['offset' => -7, 'focus' => 'Passing & Ball Control', 'status' => 'completed'],
            ['offset' => -4, 'focus' => 'Tactical Formation & Attacking', 'status' => 'completed'],
            ['offset' => -2, 'focus' => 'Defending & Small Sided Game', 'status' => 'completed'],
            ['offset' => 0, 'focus' => 'Shooting & Finishing Drills', 'status' => 'completed'],
            ['offset' => 2, 'focus' => 'Speed & Agility Conditioning', 'status' => 'scheduled'],
            ['offset' => 5, 'focus' => 'Match Simulation & Set Pieces', 'status' => 'scheduled'],
        ];

        $sessions = [];
        foreach ($sessionTemplates as $tpl) {
            $sessionDate = now()->addDays($tpl['offset'])->toDateString();
            $isDone = $tpl['status'] === 'completed';

            $session = TrainingSession::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'training_period_id' => $period->id,
                    'squad_id' => $primarySquad?->id,
                    'session_date' => $sessionDate,
                ],
                [
                    'coach_profile_id' => $primaryCoach?->id,
                    'start_time' => '15:30:00',
                    'end_time' => '17:30:00',
                    'location' => 'Lapangan Utama SSB TopSkor',
                    'training_focus' => $tpl['focus'],
                    'status' => $tpl['status'],
                    'attendance_opened_at' => $isDone ? now()->addDays($tpl['offset'])->setTime(15, 20) : null,
                    'attendance_opened_by' => $isDone ? $adminUser?->id : null,
                    'attendance_closed_at' => $isDone ? now()->addDays($tpl['offset'])->setTime(17, 45) : null,
                ],
            );

            $sessions[] = $session;
        }

        return ['period' => $period, 'sessions' => $sessions];
    }

    /**
     * @param  array{period: TrainingPeriod, sessions: array<int, TrainingSession>}  $sessionData
     * @param  array<int, Student>  $students
     * @param  array<int, CoachProfile>  $coaches
     */
    private function seedAttendance(Tenant $tenant, array $sessionData, array $students, array $coaches, ?User $adminUser): void
    {
        $completedSessions = array_filter($sessionData['sessions'], fn (TrainingSession $s) => $s->status === 'completed');

        foreach ($completedSessions as $session) {
            // Coach Attendance
            if ($session->coach_profile_id) {
                CoachAttendanceEntry::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'training_session_id' => $session->id,
                        'coach_profile_id' => $session->coach_profile_id,
                    ],
                    [
                        'status' => 'present',
                        'check_in_at' => Carbon::parse($session->session_date)->setTime(15, 25),
                        'check_out_at' => Carbon::parse($session->session_date)->setTime(17, 35),
                    ],
                );
            }

            // Student Attendance for U-12 squad students
            foreach ($students as $studentIdx => $student) {
                $status = match ($studentIdx % 5) {
                    0, 1, 2 => 'hadir',
                    3 => 'terlambat',
                    4 => 'izin',
                };

                StudentAttendanceEntry::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'training_session_id' => $session->id,
                        'student_id' => $student->id,
                    ],
                    [
                        'status' => $status,
                        'source' => StudentAttendanceEntry::SOURCE_MANUAL,
                        'checked_at' => Carbon::parse($session->session_date)->setTime(15, 30),
                        'recorded_by' => $adminUser?->id,
                        'notes' => $status === 'terlambat' ? 'Terlambat 10 menit karena hujan' : null,
                    ],
                );
            }
        }
    }

    /**
     * @param  array<int, Student>  $students
     * @param  array<int, CoachProfile>  $coaches
     */
    private function seedLeaveRequests(Tenant $tenant, array $students, array $coaches, ?User $adminUser): void
    {
        if (isset($students[0])) {
            StudentLeaveRequest::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $students[0]->id,
                    'start_date' => now()->addDays(1)->toDateString(),
                ],
                [
                    'end_date' => now()->addDays(2)->toDateString(),
                    'reason' => 'Ada acara keluarga di luar kota.',
                    'status' => 'approved',
                    'approval_source' => 'admin',
                    'admin_reviewed_by' => $adminUser?->id,
                    'admin_reviewed_at' => now(),
                    'admin_review_notes' => 'Disetujui. Tetap jaga kebugaran mandiri.',
                ],
            );
        }

        if (isset($students[1])) {
            StudentLeaveRequest::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $students[1]->id,
                    'start_date' => now()->addDays(4)->toDateString(),
                ],
                [
                    'end_date' => now()->addDays(5)->toDateString(),
                    'reason' => 'Mengikuti ujian akhir semester di sekolah formal.',
                    'status' => 'submitted',
                ],
            );
        }

        if (isset($coaches[0])) {
            $employee = Employee::query()->find($coaches[0]->employee_id);
            if ($employee) {
                EmployeeLeaveRequest::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'employee_id' => $employee->id,
                        'start_date' => now()->addWeeks(2)->toDateString(),
                    ],
                    [
                        'end_date' => now()->addWeeks(2)->addDays(2)->toDateString(),
                        'leave_type' => EmployeeLeaveRequest::TYPE_ANNUAL_LEAVE,
                        'reason' => 'Cuti tahunan.',
                        'status' => 'approved',
                        'reviewed_by' => $adminUser?->id,
                        'reviewed_at' => now(),
                        'review_notes' => 'Disetujui. Sesi latihan diampu Coach Pengganti.',
                    ],
                );
            }
        }
    }

    /** @param array<int, Student> $students */
    private function seedFinance(Tenant $tenant, array $students): void
    {
        $monthlyFee = BillType::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'SPP-BULANAN'],
            [
                'name' => 'SPP Bulanan SSB',
                'default_amount' => 500000,
                'billing_cycle' => 'monthly',
                'description' => 'Iuran pembinaan dan fasilitas lapangan bulanan.',
                'is_active' => true,
            ],
        );

        $registrationFee = BillType::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'REG-KIT'],
            [
                'name' => 'Uang Pendaftaran & Kit Jersey',
                'default_amount' => 1500000,
                'billing_cycle' => 'one_time',
                'description' => 'Paket seragam home, away, kaos kaki, dan tas bola.',
                'is_active' => true,
            ],
        );

        BillingRule::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'bill_type_id' => $monthlyFee->id],
            [
                'amount' => 500000,
                'starts_on' => now()->startOfYear()->toDateString(),
                'is_active' => true,
            ],
        );

        $scholarship = Scholarship::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Beasiswa Atlet Berprestasi'],
            [
                'discount_type' => 'percentage',
                'discount_value' => 50,
                'notes' => 'Potongan 50% SPP bulanan untuk atlet dengan prestasi kejuaraan.',
                'is_active' => true,
            ],
        );

        foreach ($students as $idx => $student) {
            if ($idx === 0) {
                StudentScholarship::query()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'student_id' => $student->id, 'scholarship_id' => $scholarship->id],
                    [
                        'starts_on' => now()->startOfYear()->toDateString(),
                        'ends_on' => now()->endOfYear()->toDateString(),
                        'is_active' => true,
                    ],
                );
            }

            $discount = ($idx === 0) ? 250000 : 0;
            $amountDue = 500000 - $discount;
            $isPaid = $idx < 4;

            $bill = FinanceBill::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $student->id,
                    'bill_type_id' => $monthlyFee->id,
                    'due_date' => now()->setDay(10)->toDateString(),
                ],
                [
                    'title' => 'SPP Bulan ' . now()->translatedFormat('F Y'),
                    'original_amount' => 500000,
                    'discount_amount' => $discount,
                    'amount_due' => $amountDue,
                    'issued_at' => now()->startOfMonth(),
                    'status' => $isPaid ? 'paid' : 'issued',
                ],
            );

            if ($isPaid) {
                $paymentMethod = PaymentMethod::query()->where('is_active', true)->first();

                $attempt = FinancePaymentAttempt::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'finance_bill_id' => $bill->id,
                    ],
                    [
                        'payment_method_id' => $paymentMethod?->id,
                        'provider' => 'manual',
                        'amount' => $amountDue,
                        'status' => 'paid',
                    ],
                );

                FinancePayment::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'finance_bill_id' => $bill->id,
                    ],
                    [
                        'payment_attempt_id' => $attempt->id,
                        'amount_paid' => $amountDue,
                        'fee_amount' => 0,
                        'paid_at' => now()->subDays(rand(1, 5)),
                        'settled_at' => now()->subDays(rand(1, 5)),
                    ],
                );
            }
        }
    }

    /** @param array<int, Student> $students */
    private function seedHealthAndInjuries(Tenant $tenant, array $students, ?User $adminUser): void
    {
        $partner = HealthPartner::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Klinik Fisioterapi Olahraga Sehat'],
            [
                'facility_type' => 'clinic',
                'address' => 'Jl. Riau No. 45, Kota Bandung',
                'phone' => '022-7201234',
                'operating_hours' => '08:00 - 20:00 WIB',
                'is_active' => true,
            ],
        );

        if (isset($students[2])) {
            Injury::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $students[2]->id,
                    'category' => 'sprain',
                ],
                [
                    'detail' => 'Keseleo pergelangan kaki kanan ringan saat mendarat usai duel udara.',
                    'status' => Injury::STATUS_APPROVED,
                    'reviewed_by' => $adminUser?->id,
                    'reviewed_at' => now()->subDays(3),
                    'review_note' => 'Istirahat latihan berat 1 pekan, lakukan kompres es dan terapi mandiri.',
                ],
            );
        }
    }

    /**
     * @param  array<string, AgeClass>  $ageClasses
     * @param  array<string, Squad>  $squads
     * @param  array<int, Student>  $students
     */
    private function seedTournaments(Tenant $tenant, array $ageClasses, array $squads, array $students, ?User $adminUser): void
    {
        $ageU12 = $ageClasses['U-12'] ?? reset($ageClasses);
        $squadU12 = $squads['SQ-U12'] ?? reset($squads);

        $tournament = Tournament::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Liga TopSkor U-12 Regional'],
            [
                'age_class_id' => $ageU12?->id,
                'location' => 'Stadion Siliwangi, Bandung',
                'start_date' => now()->subWeeks(2)->toDateString(),
                'end_date' => now()->addWeeks(3)->toDateString(),
                'status' => 'ongoing',
                'notes' => 'Kompetisi resmi pembinaan usia muda.',
            ],
        );

        $team = TournamentTeam::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'tournament_id' => $tournament->id, 'name' => 'SSB TopSkor U-12 Utama'],
            [
                'squad_id' => $squadU12?->id,
            ],
        );

        foreach (array_slice($students, 2, 3) as $player) {
            TournamentRoster::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'tournament_team_id' => $team->id,
                    'student_id' => $player->id,
                ],
                [
                    'jersey_number' => rand(7, 23),
                    'position' => 'Midfielder',
                    'assigned_by' => $adminUser?->id,
                    'assigned_at' => now()->subWeeks(2),
                ],
            );
        }

        TournamentMatch::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'tournament_id' => $tournament->id,
                'tournament_team_id' => $team->id,
                'opponent' => 'SSB Harapan Bangsa',
            ],
            [
                'match_date' => now()->subDays(5)->setTime(9, 0),
                'location' => 'Lapangan A Stadion Siliwangi',
                'score_for' => 3,
                'score_against' => 1,
                'result' => 'win',
                'notes' => 'Pertandingan pertama babak penyisihan grup.',
            ],
        );

        TournamentMatch::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'tournament_id' => $tournament->id,
                'tournament_team_id' => $team->id,
                'opponent' => 'SSB Putra Mandiri',
            ],
            [
                'match_date' => now()->addDays(3)->setTime(10, 30),
                'location' => 'Lapangan B Stadion Siliwangi',
                'score_for' => null,
                'score_against' => null,
                'result' => null,
                'notes' => 'Matchday ke-2 babak penyisihan grup.',
            ],
        );
    }

    /**
     * @param  array<int, Student>  $students
     * @param  array<string, Squad>  $squads
     */
    private function seedAchievementsAndReports(Tenant $tenant, array $students, array $squads, TrainingPeriod $period, ?User $adminUser): void
    {
        $achType1 = AchievementType::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Juara Turnamen'],
            ['is_active' => true]
        );

        $achType2 = AchievementType::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Top Scorer'],
            ['is_active' => true]
        );

        if (isset($students[5])) {
            PlayerAchievement::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $students[5]->id,
                    'title' => 'Top Scorer Liga Pelajar Jawa Barat',
                ],
                [
                    'type' => PlayerAchievement::TYPE_INDIVIDUAL,
                    'achievement_type_id' => $achType2->id,
                    'level' => 'regional',
                    'organizer' => 'PSSI Asprov Jabar',
                    'location' => 'Bandung',
                    'achievement_date' => now()->subMonths(2)->toDateString(),
                    'rank' => '1',
                    'notes' => 'Mencetak 11 gol sepanjang turnamen berlangsung.',
                ],
            );
        }

        if (isset($students[2])) {
            PlayerReport::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'student_id' => $students[2]->id,
                    'training_period_id' => $period->id,
                ],
                [
                    'average_score' => 86.50,
                    'file_path' => 'reports/sample_rapor.pdf',
                    'original_name' => 'Rapor_Evaluasi_Dimas_Anggara.pdf',
                    'mime_type' => 'application/pdf',
                    'file_size' => 245000,
                    'uploaded_by' => $adminUser?->id,
                ],
            );
        }
    }

    private function seedMarketplace(Tenant $tenant, ?User $adminUser): void
    {
        $categories = [];

        foreach (MarketplaceCategoryType::cases() as $catEnum) {
            $categories[$catEnum->value] = MarketplaceCategory::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $catEnum->value],
                [
                    'name' => $catEnum->name(),
                    'icon' => $catEnum->icon(),
                    'is_active' => true,
                    'sort_order' => match ($catEnum) {
                        MarketplaceCategoryType::Jersey => 1,
                        MarketplaceCategoryType::Celana => 2,
                        MarketplaceCategoryType::Sepatu => 3,
                        MarketplaceCategoryType::Aksesori => 4,
                        MarketplaceCategoryType::Kaos => 5,
                        MarketplaceCategoryType::JaketTraining => 6,
                        MarketplaceCategoryType::Bola => 7,
                        MarketplaceCategoryType::Merchandise => 8,
                    },
                ],
            );
        }

        $products = [
            [
                'category' => MarketplaceCategoryType::Jersey->value,
                'name' => ['id' => 'Jersey Home SSB TopSkor 2026', 'en' => 'SSB TopSkor Home Jersey 2026'],
                'description' => ['id' => 'Jersey resmi kandang dengan bahan dry-fit premium, sirkulasi udara optimal dan nyaman untuk bertanding.', 'en' => 'Official home jersey with premium dry-fit fabric.'],
                'price' => 185000,
                'stock' => 50,
            ],
            [
                'category' => MarketplaceCategoryType::Jersey->value,
                'name' => ['id' => 'Jersey Away SSB TopSkor 2026', 'en' => 'SSB TopSkor Away Jersey 2026'],
                'description' => ['id' => 'Jersey tandang edisi khusus warna putih-emas dengan logo bordir presisi.', 'en' => 'Official away jersey.'],
                'price' => 185000,
                'stock' => 35,
            ],
            [
                'category' => MarketplaceCategoryType::Celana->value,
                'name' => ['id' => 'Celana Latihan SSB TopSkor', 'en' => 'SSB TopSkor Training Shorts'],
                'description' => ['id' => 'Celana pendek latihan elastis dan ringan dengan saku berresleting.', 'en' => 'Elastic lightweight training shorts.'],
                'price' => 95000,
                'stock' => 40,
            ],
            [
                'category' => MarketplaceCategoryType::JaketTraining->value,
                'name' => ['id' => 'Jaket Anthem & Training SSB', 'en' => 'SSB Official Anthem Jacket'],
                'description' => ['id' => 'Jaket resmi saat pembukaan pertandingan dan perjalanan tim.', 'en' => 'Official anthem jacket.'],
                'price' => 250000,
                'stock' => 25,
            ],
            [
                'category' => MarketplaceCategoryType::Bola->value,
                'name' => ['id' => 'Bola Latihan Liga TopSkor Pro Size 4', 'en' => 'TopSkor Pro Training Ball Size 4'],
                'description' => ['id' => 'Bola standar turnamen usia muda dengan pantulan stabil dan durabilitas tinggi.', 'en' => 'Tournament grade training football size 4.'],
                'price' => 220000,
                'stock' => 15,
            ],
            [
                'category' => MarketplaceCategoryType::Kaos->value,
                'name' => ['id' => 'T-Shirt Casual SSB Supporter', 'en' => 'SSB Supporter Casual T-Shirt'],
                'description' => ['id' => 'Kaos katun combed 30s dengan desain modern untuk suporter dan orang tua siswa.', 'en' => 'Casual cotton t-shirt.'],
                'price' => 110000,
                'stock' => 60,
            ],
            [
                'category' => MarketplaceCategoryType::Merchandise->value,
                'name' => ['id' => 'Botol Minum Tumbler SSB Stainless', 'en' => 'SSB Stainless Water Tumbler'],
                'description' => ['id' => 'Tumbler stainless steel 750ml tahan dingin hingga 12 jam, bebas BPA.', 'en' => 'Stainless steel tumbler 750ml.'],
                'price' => 65000,
                'stock' => 50,
            ],
        ];

        $firstProduct = null;

        foreach ($products as $idx => $p) {
            $cat = $categories[$p['category']] ?? reset($categories);

            $product = MarketplaceProduct::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'marketplace_category_id' => $cat->id,
                    'name->id' => $p['name']['id'],
                ],
                [
                    'name' => $p['name'],
                    'description' => $p['description'],
                    'price' => $p['price'],
                    'stock_quantity' => $p['stock'],
                    'is_active' => true,
                    'sort_order' => $idx + 1,
                ],
            );

            if (! $firstProduct) {
                $firstProduct = $product;
            }
        }

        HomeBanner::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'sort_order' => 1,
            ],
            [
                'image_path' => 'banners/banner_official_jersey.jpg',
                'description' => [
                    'id' => '<p><strong>Official Jersey 2026 Telah Tersedia!</strong> Dapatkan perlengkapan resmi SSB TopSkor dengan kualitas terbaik sekarang juga.</p>',
                    'en' => '<p><strong>Official 2026 Jersey is Now Available!</strong> Get your official SSB TopSkor gear now.</p>',
                ],
                'is_active' => true,
            ],
        );

        if ($firstProduct && $adminUser) {
            $order = MarketplaceOrder::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'order_number' => 'ORD-' . strtoupper(substr(md5($tenant->id . '1'), 0, 10)),
                ],
                [
                    'buyer_user_id' => $adminUser->id,
                    'status' => 'completed',
                    'payment_method' => 'qris',
                    'sale_note' => 'Pembelian seragam latihan anak.',
                    'completed_by' => $adminUser->id,
                    'completed_at' => now()->subDays(2),
                ],
            );

            MarketplaceOrderItem::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'marketplace_order_id' => $order->id,
                    'marketplace_product_id' => $firstProduct->id,
                ],
                [
                    'product_name_snapshot' => [
                        'id' => 'Jersey Home SSB TopSkor 2026',
                        'en' => 'SSB TopSkor Home Jersey 2026',
                    ],
                    'unit_price_snapshot' => $firstProduct->price,
                    'quantity' => 2,
                    'created_at' => now()->subDays(2),
                ],
            );
        }
    }

    private function seedAnnouncements(Tenant $tenant, ?User $adminUser): void
    {
        Announcement::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'title->id' => 'Jadwal Persiapan Turnamen Antar-SSB Pekan Depan',
            ],
            [
                'title' => [
                    'id' => 'Jadwal Persiapan Turnamen Antar-SSB Pekan Depan',
                    'en' => 'Inter-SSB Tournament Preparation Schedule Next Week',
                ],
                'content' => [
                    'id' => '<p>Diberitahukan kepada seluruh siswa dan orang tua, latihan tambahan untuk persiapan turnamen akan diadakan setiap hari Sabtu dan Minggu pukul 07.30 WIB di Lapangan Utama. Harap hadir tepat waktu dan membawa perlengkapan lengkap.</p>',
                    'en' => '<p>Notice to all students and parents: additional training sessions will be held on Saturdays and Sundays.</p>',
                ],
                'status' => 'published',
                'published_at' => now()->subDays(1),
                'created_by' => $adminUser?->id,
            ],
        );

        Announcement::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'title->id' => 'Pembagian Jersey Baru & Sosialisasi Beasiswa Prestasi',
            ],
            [
                'title' => [
                    'id' => 'Pembagian Jersey Baru & Sosialisasi Beasiswa Prestasi',
                    'en' => 'New Jersey Distribution & Scholarship Briefing',
                ],
                'content' => [
                    'id' => '<p>Bagi siswa yang telah melunasi administrasi kit seragam, jersey dapat diambil di kantor sekretariat SSB mulai hari Senin. Bersamaan dengan itu, kami membuka pendaftaran program Beasiswa Atlet Berprestasi.</p>',
                    'en' => '<p>Official jerseys can be collected at the office starting Monday.</p>',
                ],
                'status' => 'published',
                'published_at' => now()->subHours(6),
                'created_by' => $adminUser?->id,
            ],
        );
    }
}
