<?php

use App\Filament\App\Pages\BulkSchedules;
use App\Filament\App\Resources\Schedules\Pages\ManageSchedules;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Models\AgeClass;
use App\Models\MarketplaceOrder;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Support\TimeSlotSelect;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('admin can open canonical tenant web resource routes', function (): void {
    $routes = [
        'users',
        'roles',
        'employees',
        'coaches',
        'age-classes',
        'squads',
        'training-periods',
        'schedules',
        'training-sessions',
        'calendar-events',
        'student-attendances',
        'student-leaves',
        'player-reports',
        'player-achievements',
        'injuries',
        'health-partners',
        'bill-types',
        'billing-rules',
        'student-fee-overrides',
        'finance-bills',
        'scholarships',
        'finance-payments',
        'marketplace-categories',
        'marketplace-products',
        'marketplace-orders',
        'announcements',
        'notifications',
        'home-banners',
    ];

    foreach ($routes as $route) {
        $response = $this->actingAs($this->admin)->get('/app/' . $route);

        $this->assertSame(200, $response->getStatusCode(), "Route /app/{$route} should be available to the tenant admin.");
    }

    $this->actingAs($this->admin)
        ->get('/app/tournaments')
        ->assertNotFound();
    $this->actingAs($this->admin)
        ->get('/app/tournament-matches')
        ->assertNotFound();
    $this->actingAs($this->admin)
        ->get('/app/injury-referrals')
        ->assertNotFound();
});

test('admin can open marketplace order details', function (): void {
    $buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $this->tenant->id,
        'buyer_user_id' => $buyer->id,
    ]);

    $this->actingAs($this->admin)
        ->get('/app/marketplace-orders/' . $order->id)
        ->assertOk()
        ->assertSee($order->order_number);
});

test('platform panel uses a separate PlatformUser guard', function (): void {
    $platformUser = PlatformUser::factory()->create(['email' => ' Platform.Admin@Example.COM ']);

    expect($platformUser->email)->toBe('platform.admin@example.com');

    $this->actingAs($platformUser, 'platform')
        ->get('/platform')
        ->assertOk()
        ->assertSee('Jubelse Platform');

    $this->actingAs($this->admin)
        ->get('/platform')
        ->assertRedirect('/app/login');
});

test('tenant login accepts email only', function (): void {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee('Email')
        ->assertDontSee('Email atau NISN')
        ->assertDontSee('Username');
});

test('dashboard remember cookie expires after one day', function (): void {
    $guard = $this->app['auth']->guard('web');
    $rememberDuration = (new ReflectionClass($guard))
        ->getProperty('rememberDuration')
        ->getValue($guard);

    expect($rememberDuration)->toBe(1440);
});

test('student remains denied from tenant web while coach has baseline access', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($student)
        ->get('/app/dashboard')
        ->assertForbidden();

    $this->actingAs($coach)
        ->get('/app/dashboard')
        ->assertOk();
});

test('admin can open the bulk schedule page with its guided form', function (): void {
    $this->actingAs($this->admin)
        ->get('/app/jadwal-latihan/massal')
        ->assertOk()
        ->assertSee('Tim latihan')
        ->assertSee('border border-gray-300', false)
        ->assertSee('Matriks jadwal mingguan')
        ->assertSee('Pilih tim dan pastikan periode aktif tersedia');
});

test('bulk schedule modal action is available only for the schedule matrix', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(BulkSchedules::class)
        ->assertDontSeeHtml("mountAction('addBulkSchedule')");
});

test('bulk schedule opens its form after selecting a team and day', function (): void {
    TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-08',
        'end_date' => '2027-01-07',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(BulkSchedules::class)
        ->set('squadId', (string) $squad->id)
        ->call('chooseDay', 1)
        ->assertActionMounted('addBulkSchedule')
        ->assertMountedActionModalSee('Waktu latihan')
        ->assertMountedActionModalSee('Jam mulai')
        ->fillForm([
            'start_time' => '16:00',
            'end_time' => '18:00',
            'location' => 'Lapangan Utama',
            'training_focus' => 'Teknik dasar',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Jadwal berhasil dibuat');

    expect(TrainingScheduleTemplate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('squad_id', $squad->id)
        ->where('day_of_week', 1)
        ->exists())->toBeTrue();
});

test('bulk schedule team dropdown shows the team age class', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Under 12',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Garuda',
    ]);

    $this->actingAs($this->admin);

    expect(ScheduleResource::squadOptionLabel($squad->load('ageClass')))
        ->toBe('Tim Garuda - U12')
        ->and(ScheduleResource::squadOptions())
        ->toHaveKey($squad->id, 'Tim Garuda - U12');

    $this->get('/app/jadwal-latihan/massal')
        ->assertOk()
        ->assertSee('Tim Garuda - U12');
});

test('individual schedule day dropdown marks days that already have a schedule', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
            'start_date' => '2026-09-08',
            'end_date' => '2027-01-07',
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => 1,
    ]);

    $this->actingAs($this->admin);

    expect(ScheduleResource::dayOptionsForSquad((string) $squad->id, (string) $period->id)[1])
        ->toBe('Senin (Sudah diatur)');
});

test('schedule sidebar only exposes the bulk schedule action', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertActionExists('bulkSchedule')
        ->assertActionDoesNotExist('createSchedule');
});

test('schedule time dropdown lists 24-hour slots and keeps an existing off-slot time', function (): void {
    $options = TimeSlotSelect::options('07:10:00');

    expect($options)
        ->toHaveKey('05:00')
        ->toHaveKey('16:15')
        ->toHaveKey('22:00')
        ->toHaveKey('07:10')
        ->not->toHaveKey('22:15')
        ->and(array_key_first($options))->toBe('05:00')
        ->and(TimeSlotSelect::normalize('08:00:00'))->toBe('08:00')
        ->and(TimeSlotSelect::normalize('bukan jam'))->toBeNull();
});

test('bulk schedule fills the end time after picking a start time and edits saved times without seconds', function (): void {
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-08',
        'end_date' => '2027-01-07',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(BulkSchedules::class)
        ->set('squadId', (string) $squad->id)
        ->call('chooseDay', 2)
        ->fillForm(['start_time' => '16:00'])
        ->assertSchemaStateSet(['end_time' => '17:30'], 'mountedActionSchema0')
        ->fillForm(['end_time' => '18:00'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Jadwal berhasil dibuat');

    $schedule = TrainingScheduleTemplate::query()
        ->where('squad_id', $squad->id)
        ->where('training_period_id', $period->id)
        ->where('day_of_week', 2)
        ->firstOrFail();

    expect(substr((string) $schedule->start_time, 0, 5))->toBe('16:00')
        ->and(substr((string) $schedule->end_time, 0, 5))->toBe('18:00');

    Livewire::actingAs($this->admin)
        ->test(BulkSchedules::class)
        ->set('squadId', (string) $squad->id)
        ->call('chooseDay', 2)
        ->assertSchemaStateSet(['start_time' => '16:00', 'end_time' => '18:00'], 'mountedActionSchema0');
});

test('bulk schedule explains in hours when the end time is not after the start time', function (): void {
    TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-08',
        'end_date' => '2027-01-07',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(BulkSchedules::class)
        ->set('squadId', (string) $squad->id)
        ->call('chooseDay', 3)
        ->fillForm(['start_time' => '09:30'])
        ->fillForm(['end_time' => '09:00'])
        ->callMountedAction()
        ->assertHasFormErrors(['end_time' => 'Jam selesai harus setelah jam mulai.']);
});
