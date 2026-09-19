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
        'list-teams',
        'training-periods',
        'schedules',
        'training-sessions',
        'calendar-events',
        'student-attendances',
        'student-leaves',
        'player-reports',
        'player-achievements',
        'tournaments',
        'tournament-matches',
        'injuries',
        'health-partners',
        'injury-referrals',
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
        $this->actingAs($this->admin)
            ->get('/app/' . $route)
            ->assertOk();
    }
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
        ->assertSee('SIMS-SSB Platform');

    $this->actingAs($this->admin)
        ->get('/platform')
        ->assertRedirect('/login-redirect');
});

test('tenant login accepts email only', function (): void {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee('Email')
        ->assertDontSee('Email atau NISN')
        ->assertDontSee('Username');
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

test('individual schedule hides fields and rejects an existing team day', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
            'start_date' => '2026-09-08',
            'end_date' => '2027-01-07',
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $schedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'day_of_week' => 1,
        'start_time' => '16:00',
        'end_time' => '18:00',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->mountAction('createSchedule')
        ->fillForm([
            'squad_id' => (string) $squad->id,
            'day_of_week' => '1',
        ])
        ->assertFormFieldHidden('start_time')
        ->assertFormFieldHidden('end_time')
        ->assertFormFieldHidden('location')
        ->assertFormFieldHidden('training_focus')
        ->assertFormFieldHidden('training_focus_description')
        ->assertFormFieldHidden('is_active')
        ->assertMountedActionModalSee('Jadwal untuk hari ini sudah diatur. Silakan pilih hari lain.')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Hari sudah diatur');

    expect(TrainingScheduleTemplate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('squad_id', $squad->id)
        ->where('training_period_id', $period->id)
        ->where('day_of_week', 1)
        ->count())->toBe(1)
        ->and($schedule->fresh()->start_time)->toBe('16:00')
        ->and($schedule->fresh()->location)->toBe($schedule->location);
});

test('individual schedule can be created from the sidebar page', function (): void {
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-08',
        'end_date' => '2027-01-07',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->mountAction('createSchedule')
        ->fillForm([
            'squad_id' => (string) $squad->id,
            'day_of_week' => '2',
            'start_time' => '16:00',
            'end_time' => '18:00',
            'location' => 'Lapangan Utama',
            'training_focus' => 'Teknik dasar',
            'is_active' => true,
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Jadwal berhasil dibuat');

    expect(TrainingScheduleTemplate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('training_period_id', $period->id)
        ->where('squad_id', $squad->id)
        ->where('day_of_week', 2)
        ->where('start_time', '16:00')
        ->exists())->toBeTrue();
});
