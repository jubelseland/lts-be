<?php

use App\Filament\App\Resources\Squads\StudentAttendances\Pages\ManageStudentAttendances;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Widgets\EmployeeSummaryStats;
use App\Filament\App\Widgets\StudentSummaryStats;
use App\Models\AgeClass;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use ReflectionMethod;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
});

test('module list pages display their relevant summary cards', function (): void {
    $pages = [
        '/app/employees' => [
            'insight' => 'Total personel',
            'removed' => 'Ringkasan personel lama.',
            'breadcrumb' => 'Data Official & Pelatih',
            'title' => 'Daftar Official & Pelatih',
        ],
        '/app/employee-attendances' => [
            'insight' => 'Check-in hari ini',
            'removed' => 'Pantau kehadiran personel pada hari ini.',
            'breadcrumb' => 'Data Absensi Official & Pelatih',
            'title' => 'Daftar Absensi Official & Pelatih',
        ],
        '/app/employee-leaves' => [
            'insight' => 'Total pengajuan',
            'removed' => 'Status pengajuan izin personel dalam data SSB.',
            'breadcrumb' => 'Daftar Izin Official & Pelatih',
            'title' => 'Daftar Izin Dan Cuti Official & Pelatih',
        ],
        '/app/squads' => [
            'insight' => 'Tim aktif',
            'removed' => 'Komposisi tim dan siswa aktif dalam SSB.',
            'breadcrumb' => 'Data Tim',
            'title' => 'Daftar Data Tim',
        ],
        '/app/student-attendances' => [
            'insight' => 'Catatan hari ini',
            'removed' => 'Rekap kehadiran siswa yang tercatat hari ini.',
            'breadcrumb' => 'Data Absensi Siswa',
            'title' => 'Daftar Absensi Siswa',
        ],
        '/app/student-leaves' => [
            'insight' => 'Total pengajuan',
            'removed' => 'Pantau pengajuan izin dan status persetujuannya.',
            'breadcrumb' => 'Izin Siswa',
            'title' => 'Daftar Izin Siswa',
        ],
        '/app/students' => [
            'insight' => 'Total siswa',
            'removed' => 'Status siswa dalam data SSB.',
            'breadcrumb' => 'Data Siswa',
            'title' => 'Daftar Siswa',
        ],
        '/app/injuries' => [
            'insight' => 'Siswa cedera aktif',
            'removed' => 'Kondisi penanganan cedera siswa yang tercatat.',
            'breadcrumb' => 'Riwayat Cidera',
            'title' => 'Daftar Cidera Siswa',
        ],
    ];

    foreach ($pages as $path => $labels) {
        $this->get($path)
            ->assertOk()
            ->assertSee('ssb-student-summary__grid', false)
            ->assertSee($labels['insight'])
            ->assertSee($labels['breadcrumb'])
            ->assertSeeInOrder([$labels['breadcrumb'], 'Daftar'])
            ->assertSee($labels['title'])
            ->assertDontSee($labels['removed'])
            ->assertDontSee('Tren ');
    }
});

test('student summary includes inactive accepted students that need activation', function (): void {
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'inactive',
    ]);

    $method = new ReflectionMethod(StudentSummaryStats::class, 'getViewData');
    $summary = $method->invoke(new StudentSummaryStats);
    $card = collect($summary['cards'])->firstWhere('label', 'Perlu diaktifkan');

    expect($card['value'])->toBe('1');
});

test('employee summary counts linked employees with the pelatih role', function (): void {
    $coachRole = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'pelatih')
        ->firstOrFail();
    $method = new ReflectionMethod(EmployeeSummaryStats::class, 'getViewData');
    $before = $method->invoke(new EmployeeSummaryStats);
    $beforeCount = (int) collect($before['cards'])->firstWhere('label', 'Pelatih')['value'];
    $coachAccount = User::factory()->create(['tenant_id' => $this->tenant->id]);

    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $coachAccount->id,
    ]);
    $coachAccount->roles()->attach($coachRole->id);

    $summary = $method->invoke(new EmployeeSummaryStats);
    $card = collect($summary['cards'])->firstWhere('label', 'Pelatih');

    expect($card['value'])->toBe((string) ($beforeCount + 1));
});

test('student attendance page does not display manual record attendance action', function (): void {
    $this->get('/app/student-attendances')
        ->assertOk()
        ->assertDontSee('Catat Absensi');
});

test('student attendance shows latest sessions first without correction action', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'name' => 'U12',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U12',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $olderSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => now()->subDay()->toDateString(),
    ]);
    $latestSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => now()->toDateString(),
        'attendance_opened_at' => now(),
    ]);
    $closedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => now()->addDay()->toDateString(),
        'attendance_opened_at' => now(),
        'attendance_closed_at' => now(),
    ]);
    $olderEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $olderSession->id,
        'student_id' => $student->id,
    ]);
    $latestEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $latestSession->id,
        'student_id' => $student->id,
    ]);
    $closedEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $closedSession->id,
        'student_id' => $student->id,
    ]);

    expect(StudentAttendanceResource::getEloquentQuery()->pluck('id')->all())
        ->toBe([$closedEntry->id, $latestEntry->id, $olderEntry->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentAttendances::class)
        ->assertTableActionDoesNotExist('editAttendance')
        ->assertSee('U12')
        ->assertSee('Tim U12');

    expect($component->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain('Presentase Siswa: (Hadir + Terlambat) / Total sesi latihan x 100%');

    expect(collect($component->instance()->getTable()->getColumns())->keys()->all())
        ->toContain('student_age_class', 'student_squad');

    expect($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue();

    $statusColumn = $component->instance()->getTable()->getColumn('status');

    expect($statusColumn->getColor('hadir'))->toBe('success')
        ->and($statusColumn->getColor('terlambat'))->toBe('warning')
        ->and($statusColumn->getColor('izin'))->toBe('info')
        ->and($statusColumn->getColor('sakit'))->toBe('info')
        ->and($statusColumn->getColor('alpa'))->toBe('danger')
        ->and(StudentAttendanceResource::statusOptions())->toMatchArray([
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpa',
        ]);
});
