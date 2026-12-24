<?php

use App\Filament\App\Pages\TenantProfile;
use App\Filament\App\Widgets\SsbOperationsSnapshot;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\FinanceBill;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TenantLocation;
use App\Models\TrainingSession;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('tenant dashboard builds official and coach attendance trends', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => today(),
        'status' => 'present',
    ]);
    $session = TrainingSession::factory()->create(['tenant_id' => $tenant->id, 'session_date' => today()]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->id,
        'recorded_by' => $user->id,
        'checked_at' => now(),
        'status' => 'hadir',
    ]);
    $coach = CoachProfile::factory()->create(['tenant_id' => $tenant->id]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);

    $dashboard = app(TenantDashboardQuery::class)->for($user);

    expect($dashboard['officialAttendance']['present'])->toBe(1)
        ->and($dashboard['officialAttendance']['trend'][count($dashboard['officialAttendance']['trend']) - 1]['total'])->toBe(1)
        ->and($dashboard['coachAttendance']['late'])->toBe(1)
        ->and($dashboard['coachAttendance']['trend'][count($dashboard['coachAttendance']['trend']) - 1]['total'])->toBe(1)
        ->and($dashboard['attendance']['present'])->toBe(1)
        ->and($dashboard['attendance']['trend'][count($dashboard['attendance']['trend']) - 1]['total'])->toBe(1)
        ->and(collect($dashboard['metrics'])->pluck('label')->all())->toContain('Tingkat kehadiran siswa', 'Tingkat kehadiran official', 'Tingkat kehadiran pelatih')
        ->and(collect($dashboard['metrics'])->firstWhere('label', 'Tingkat kehadiran siswa')['value'])->toBe('100,0%')
        ->and(collect($dashboard['metrics'])->firstWhere('label', 'Tingkat kehadiran official')['value'])->toBe('100,0%')
        ->and(collect($dashboard['metrics'])->firstWhere('label', 'Tingkat kehadiran pelatih')['value'])->toBe('100,0%')
        ->and($dashboard['sessionAnalytics']['total'])->toBe(1)
        ->and($dashboard['sessionAnalytics']['trend'][count($dashboard['sessionAnalytics']['trend']) - 1]['total'])->toBe(1);
});

test('tenant dashboard exposes separate attendance metric cards', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-13 12:00:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $attendanceDate = Carbon::today('Asia/Jakarta');
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'session_date' => $attendanceDate,
    ]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->id,
        'recorded_by' => $user->id,
        'status' => 'hadir',
    ]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => $attendanceDate,
        'status' => 'present',
    ]);
    $coach = CoachProfile::factory()->create(['tenant_id' => $tenant->id]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);

    $metrics = collect(app(TenantDashboardQuery::class)->for($user)['metrics'])->keyBy('label');

    expect($metrics->get('Tingkat kehadiran siswa')['value'])->toBe('100,0%')
        ->and($metrics->get('Tingkat kehadiran official')['value'])->toBe('100,0%')
        ->and($metrics->get('Tingkat kehadiran pelatih')['value'])->toBe('100,0%')
        ->and($metrics->get('Tingkat kehadiran siswa')['description'])->toContain('1 catatan absensi siswa')
        ->and($metrics->get('Tingkat kehadiran official')['description'])->toContain('1 catatan absensi official')
        ->and($metrics->get('Tingkat kehadiran pelatih')['description'])->toContain('1 catatan absensi pelatih');

    Carbon::setTestNow();
});

test('tenant dashboard counts only accepted active students from its own tenant', function (): void {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Student::factory()->create([
        'tenant_id' => $tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    Student::factory()->create([
        'tenant_id' => $tenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'active',
    ]);
    Student::factory()->create([
        'tenant_id' => $tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'inactive',
    ]);
    Student::factory()->create([
        'tenant_id' => $otherTenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);

    $metric = collect(app(TenantDashboardQuery::class)->for($user)['metrics'])->firstWhere('label', 'Siswa aktif');

    expect($metric['value'])->toBe('1');
});

test('tenant dashboard does not lazily load schedule relationships', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id,
    ]);

    TrainingSession::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->id,
        'session_date' => today(),
    ]);

    $user->load('tenant.settings');
    Model::preventLazyLoading();

    try {
        $dashboard = app(TenantDashboardQuery::class)->for($user);
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($dashboard['schedule'])->toHaveCount(3)
        ->and($dashboard['schedule'][0]['group'])->toBe($squad->name)
        ->and($dashboard['schedule'][0]['coach'])->toBe($coach->employee->full_name);
});

test('tenant profile persists attendance locations in one batch', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    $this->actingAs($user);

    $page = app(TenantProfile::class);
    $handleRecordUpdate = new ReflectionMethod(TenantProfile::class, 'handleRecordUpdate');
    $locationQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$locationQueries): void {
        if (str_contains(strtolower($query->sql), 'tenant_locations')) {
            $locationQueries[] = $query->sql;
        }
    });

    $handleRecordUpdate->invoke($page, $tenant, [
        'name' => 'SSB Baru',
        'attendance_location_count' => 2,
        'location_name' => 'Lapangan Utama',
        'location_address' => 'Alamat Utama',
        'location_province' => 'Jawa Barat',
        'location_city' => 'Bandung',
        'location_district' => 'Coblong',
        'location_postal_code' => '40132',
        'maps_place_id' => 'primary-place',
        'maps_formatted_address' => 'Alamat Google Utama',
        'maps_latitude' => '-6.9000000',
        'maps_longitude' => '107.6000000',
        'location_two_name' => 'Lapangan Cabang',
        'location_two_address' => 'Alamat Cabang',
        'location_two_place_id' => 'secondary-place',
        'location_two_maps_formatted_address' => 'Alamat Google Cabang',
        'location_two_latitude' => '-6.9100000',
        'location_two_longitude' => '107.6100000',
        'timezone' => 'Asia/Jakarta',
        'work_start_time' => '07:00',
        'late_tolerance_minutes' => 30,
        'attendance_radius_meters' => 100,
        'attendance_require_selfie' => true,
    ]);
    $locationQueryCount = count($locationQueries);

    expect(TenantLocation::query()->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and(TenantLocation::query()->where('tenant_id', $tenant->id)->where('slot', 2)->value('name'))->toBe('Lapangan Cabang')
        ->and($locationQueryCount)->toBe(3);
    $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $tenant->id, 'timezone' => 'Asia/Jakarta']);
    $this->assertDatabaseHas('attendance_settings', ['tenant_id' => $tenant->id, 'radius_meters' => 100]);
});

test('dashboard activity prioritizes notifications delivered to the acting user', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'type' => 'training_schedule_changed',
        'title' => ['id' => 'Absensi sesi latihan dibuka', 'en' => 'Training attendance opened'],
        'message' => ['id' => 'Absensi sesi hari ini telah dibuka.', 'en' => 'Today attendance is open.'],
        'data' => ['action' => 'attendance_opened', 'status' => 'scheduled'],
        'created_at' => now(),
    ]);

    $dashboard = app(TenantDashboardQuery::class)->for($user);

    expect($dashboard['activities'][0])->toMatchArray([
        'title' => 'Absensi sesi latihan dibuka',
        'detail' => 'Absensi sesi hari ini telah dibuka.',
        'color' => 'warning',
    ]);
});

test('dashboard activity renders rich notification content as plain text', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Notification::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'type' => 'announcement',
        'title' => ['id' => '<strong>Pengumuman baru</strong>', 'en' => 'New announcement'],
        'message' => ['id' => '<h2>KANG AYISS</h2><p>BACKEND &amp; DEVELOPER</p>', 'en' => 'Backend developer'],
        'created_at' => now(),
    ]);

    $activity = app(TenantDashboardQuery::class)->for($user)['activities'][0];

    expect($activity)
        ->toMatchArray([
            'title' => 'Pengumuman baru',
            'detail' => 'KANG AYISS BACKEND & DEVELOPER',
        ])
        ->not->toContain('<strong>')
        ->not->toContain('<h2>');
});

test('an open image editor sits above the sidebar like a modal', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));
    $openEditor = ':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform):has(.fi-fo-file-upload-editor:not([x-cloak]):not([style*="display: none"]))';

    expect($theme)
        ->toMatch('/' . preg_quote($openEditor . ' .fi-main-ctn', '/') . '\s*\{\s*z-index: 31;/')
        ->toContain($openEditor . ' .fi-main-sidebar');
});

test('modal state suppresses the active sidebar emphasis', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain(':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform):has(.fi-modal-open:not([data-fi-modal-id="database-notifications"])) .fi-main-sidebar')
        ->toContain(':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform):has(.fi-modal-open:not([data-fi-modal-id="database-notifications"])) .fi-main-ctn')
        ->toContain(':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform):has(.fi-modal-open:not([data-fi-modal-id="database-notifications"])) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn::before');

    expect(file_get_contents(base_path('resources/views/filament/ssb/database-notifications.blade.php')))
        ->not->toContain('ssb-notification-detail');

    expect($theme)
        ->toContain('z-index: 5;')
        ->toContain('padding-inline: 1rem;')
        ->toContain('full viewport, independent of sidebar state');
});

test('bulk notification read action stays in the notification header', function (): void {
    $view = file_get_contents(base_path('resources/views/filament/ssb/database-notifications.blade.php'));
    $headerEnd = strpos($view, '</x-slot>', strpos($view, '<x-slot name="header">'));
    $notificationList = strpos($view, 'class="fi-no-notifications"');

    expect($view)
        ->toContain('<div class="ssb-notification-reference-header__tabs">')
        ->toContain('x-on:click="askConfirmation(\'read-all\')"')
        ->and($headerEnd)->toBeInt()
        ->and($notificationList)->toBeInt()
        ->and(strpos($view, 'x-on:click="askConfirmation(\'read-all\')"'))->toBeLessThan($headerEnd)
        ->and(substr($view, $notificationList))->toContain('markAllNotificationsAsRead');

    expect(file_get_contents(base_path('resources/css/filament/ssb/theme.css')))
        ->toContain('.ssb-notification-reference-header__tabs')
        ->toContain('justify-content: space-between;')
        ->toContain('.ssb-notification-reference-read-all {')
        ->toContain('white-space: nowrap;');

    expect($view)
        ->toContain('getNotificationFeed')
        ->toContain('x-ref="notificationList"')
        ->toContain('x-on:click.stop="handleClick($event, item.id)"')
        ->not->toContain('x-on:click.prevent.stop="handleClick(item.id)"')
        ->toContain("event.pointerType === 'mouse'")
        ->not->toContain('x-filament::pagination');

    expect(file_get_contents(base_path('resources/js/hooks/infinite-scroll.js')))
        ->toContain('createInfiniteScroll');
});

test('module modals cover the sidebar with a full application layer', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('[data-fi-modal-id]:not([data-fi-modal-id="database-notifications"]) {')
        ->toContain('position: fixed !important;')
        ->toContain('z-index: 40 !important;')
        ->toContain('inset: 0 !important;')
        ->toContain('width: 100vw;')
        ->toContain('min-height: 100dvh;');
});

test('dashboard attendance trends use session dates and exclude cancelled sessions', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-13 12:00:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $tenant->id]);
    $completedSession = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'session_date' => today()->subDay(),
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    $cancelledSession = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'session_date' => today(),
        'status' => TrainingSession::STATUS_CANCELLED,
    ]);

    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $completedSession->id,
        'student_id' => $student->id,
        'recorded_by' => $user->id,
        'checked_at' => null,
        'status' => 'hadir',
    ]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'training_session_id' => $cancelledSession->id,
        'student_id' => $student->id,
        'recorded_by' => $user->id,
        'checked_at' => now(),
        'status' => 'terlambat',
    ]);

    $dashboard = app(TenantDashboardQuery::class)->for($user, '7d');

    expect($dashboard['attendance']['total'])->toBe(1)
        ->and($dashboard['attendance']['trend'][5]['total'])->toBe(1)
        ->and($dashboard['attendance']['trend'][6]['total'])->toBe(0);

    Carbon::setTestNow();
});

test('dashboard overdue count includes bills marked overdue today', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-13 12:00:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => 'overdue',
        'due_date' => today(),
    ]);

    $dashboard = app(TenantDashboardQuery::class)->for($user);

    expect($dashboard['finance']['overdueCount'])->toBe('1');

    Carbon::setTestNow();
});

test('tenant dashboard keeps the protected visual shell and renders canonical data', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    $response = $this->actingAs($user)->get('/app/dashboard');

    $response->assertOk()
        ->assertDontSee('wire:poll.visible.10s', false)
        ->assertSee('Ringkasan Eksekutif &amp; Operasional', false)
        ->assertSee('Dashboard Direksi')
        ->assertSee('Siswa aktif')
        ->assertSee('Tingkat kehadiran siswa')
        ->assertSee('Tingkat kehadiran official')
        ->assertSee('Tingkat kehadiran pelatih')
        ->assertSeeInOrder([
            'Siswa aktif',
            'Tim aktif',
            'Sesi latihan',
            'Tingkat kehadiran siswa',
            'Tingkat kehadiran official',
            'Tingkat kehadiran pelatih',
            'Ringkasan keuangan',
            'Tagihan belum lunas',
            'Pembayaran diterima',
        ])
        ->assertSee('ssb-operations-snapshot__metrics--overview', false)
        ->assertSee('ssb-operations-snapshot__metrics--attendance', false)
        ->assertSee('ssb-operations-snapshot__finance-summary', false)
        ->assertSee('ssb-operations-snapshot__attendance-trends', false)
        ->assertSee('ssb-operations-snapshot__section-heading--finance', false)
        ->assertSee('ssb-operations-snapshot__section-heading--attendance', false)
        ->assertDontSee('Lewat jatuh tempo')
        ->assertDontSee('Shortcut cepat')
        ->assertSee('Tren kehadiran')
        ->assertSee('Tren absensi official')
        ->assertSee('Tren absensi pelatih')
        ->assertSee('Tren sesi latihan')
        ->assertSee('Status sesi latihan')
        ->assertSee('Cari menu sidebar atau data...')
        ->assertSee('ssb-operations-snapshot__line-chart', false)
        ->assertSee('ssb-operations-snapshot__pie-chart', false)
        ->assertSee('Ringkasan keuangan')
        ->assertSee('Agenda latihan hari ini');
});

test('dashboard charts hide x overflow and expose interactive data tooltips', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $html = Livewire::actingAs($user)
        ->test(SsbOperationsSnapshot::class)
        ->html();
    $theme = file_get_contents(resource_path('css/filament/ssb/theme.css'));
    $chartCss = Str::before(Str::after($theme, ':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform) .ssb-operations-snapshot__chart {'), '}');
    $overviewMetricsCss = Str::before(Str::after($theme, ':is(.fi-panel-ssb, .fi-panel-lts, .fi-panel-platform) .ssb-operations-snapshot__metrics--overview {'), '}');

    expect($chartCss)
        ->toContain('overflow: hidden;')
        ->not->toContain('overflow-x: auto;')
        ->and($overviewMetricsCss)->toContain('grid-template-columns: repeat(3, minmax(0, 1fr));')
        ->and($html)->toContain('ssb-operations-snapshot__data-point')
        ->and($html)->toContain('data-tooltip=')
        ->and($html)->toContain('ssb-operations-snapshot__line-point-hit')
        ->and($html)->toContain('<foreignObject')
        ->and($html)->toContain('tabindex="0"')
        ->and($html)->toContain('<title>');
});

test('dashboard range switch refreshes every chart and dashboard summary', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-13 12:00:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'session_date' => today(),
    ]);
    TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'session_date' => today()->subDays(10),
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($user)
        ->test(SsbOperationsSnapshot::class)
        ->assertSee('Menampilkan data bulan ini')
        ->assertSee('Data bulan ini')
        ->assertSee('Sesi aktif pada bulan ini')
        ->assertSee('2 sesi')
        ->call('setRange', '7d')
        ->assertSee('Menampilkan data 7 hari terakhir')
        ->assertSee('Data 7 hari terakhir')
        ->assertSee('Sesi aktif pada 7 hari terakhir')
        ->assertDontSee('Menampilkan data bulan ini')
        ->assertSee('1 sesi')
        ->call('setRange', 'period')
        ->assertSee('Menampilkan data periode akademik')
        ->assertSee('Data periode akademik')
        ->assertDontSee('Menampilkan data 7 hari terakhir');

    Carbon::setTestNow();
});

test('official attendance bars preserve each day status proportions', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-13 12:00:00', 'Asia/Jakarta'));

    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    $todayEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $yesterdayEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $yesterdayLateEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $todayEmployee->id,
        'attendance_date' => today(),
        'status' => 'present',
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $yesterdayEmployee->id,
        'attendance_date' => today()->subDay(),
        'status' => 'present',
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $yesterdayLateEmployee->id,
        'attendance_date' => today()->subDay(),
        'status' => 'late',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $html = Livewire::actingAs($user)
        ->test(SsbOperationsSnapshot::class)
        ->call('setRange', '7d')
        ->html();
    $officialChart = Str::between($html, 'aria-label="Grafik tren absensi official">', '</section>');

    expect($officialChart)
        ->toMatch('/style="height: 50%">\s*<span class="is-present"\s+style="height: 100%">/')
        ->toContain('style="height: 50%">');

    Carbon::setTestNow();
});

test('student actor cannot enter the tenant web panel', function (): void {
    $tenant = Tenant::factory()->create();
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($student)->get('/app/dashboard');

    $response->assertForbidden();
});

test('tenant profile navigation is marked active on the profile page', function (): void {
    $tenant = Tenant::factory()->create();
    TenantLocation::factory()->create(['tenant_id' => $tenant->id, 'slot' => 1]);
    TenantLocation::factory()->create(['tenant_id' => $tenant->id, 'slot' => 2]);
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);

    $response = $this->actingAs($user)->get('/app/profile');

    $response->assertOk()
        ->assertSee('Profil Akademi & Pengaturan')
        ->assertSee('Kelola identitas Akademi, absensi, dan pengaturan dasar.')
        ->assertSee('Pengaturan Akademi')
        ->assertSee('ssb-tenant-profile-page', false)
        ->assertSee('ssb-profile-tabs', false)
        ->assertSee('Logo Akademi')
        ->assertSee('ssb-profile-location-tabs', false)
        ->assertSee('role="tablist"', false)
        ->assertSee('aria-label="Pengaturan Akademi"', false)
        ->assertSee('role="tab"', false)
        ->assertSee('aria-selected', false)
        ->assertSeeInOrder(['Profil Akademi', 'Pengaturan Absensi', 'Pengaturan Umum'])
        ->assertSee('Informasi Kontak')
        ->assertSee('Alamat Utama')
        ->assertSee('Alamat Lengkap')
        ->assertDontSee('Kontak & Lokasi')
        ->assertSee('Informasi Lokasi Akademi')
        ->assertSee('Titik Lokasi 1')
        ->assertSee('Tambah Titik Lokasi Absen')
        ->assertSee('Hapus Titik Lokasi')
        ->assertSee('Konfigurasi Umum')
        ->assertDontSee('Aturan Pengajuan Izin')
        ->assertDontSee('Cooldown izin siswa')
        ->assertDontSee('Cooldown izin Official/Pelatih')
        ->assertSee('Konfigurasi Absensi')
        ->assertSee('Jam Masuk Kerja')
        ->assertSee('Toleransi Keterlambatan')
        ->assertSee('Radius Absensi')
        ->assertDontSee('Absensi aktif')
        ->assertDontSee('Slug')
        ->assertSee('aria-current="page"', false);
});
