<?php

use App\Filament\App\Resources\CalendarEvents\Pages\ManageCalendarEvents;
use App\Filament\App\Resources\CalendarEvents\Widgets\CalendarEventCalendarWidget;
use App\Filament\App\Resources\TrainingSessions\Pages\ManageTrainingSessions;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Filament\App\Resources\TrainingSessions\Widgets\TrainingSessionCalendarWidget;
use App\Models\AgeClass;
use App\Models\CalendarEvent;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\TrainingSessionService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Guava\Calendar\Enums\Context;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $this->sessionClickData = fn (TrainingSession $session): array => [
        'event' => $session->toCalendarEvent()->toCalendarObject(420, true),
        'tzOffset' => 420,
        'view' => [
            'type' => 'dayGridMonth',
            'title' => 'September 2026',
            'currentStart' => '2026-09-01',
            'currentEnd' => '2026-10-01',
            'activeStart' => '2026-08-31',
            'activeEnd' => '2026-10-05',
        ],
    ];
});

test('clicking a training session opens its edit form beside session actions and saves only that session', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $sessions = TrainingSession::factory()->count(2)->sequence(
        ['session_date' => '2026-09-10'],
        ['session_date' => '2026-09-11'],
    )->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => $activePeriod->id,
        'location' => 'Lapangan lama',
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
    ]);
    $session = $sessions->first();

    $component = Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->assertActionMounted('sessionDetails')
        ->assertMountedActionModalSee('Ubah Data Sesi')
        ->assertMountedActionModalSee('Aksi Sesi')
        ->assertMountedActionModalSee('Mulai Sesi / Buka Absensi')
        ->assertSchemaStateSet(['location' => 'Lapangan lama'], 'mountedActionSchema0');

    expect($component->instance()->getMountedAction()->getExtraModalWindowAttributes()['class'])
        ->toContain('ssb-training-session-modal');

    $component
        ->fillForm(['location' => 'Lapangan baru'])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertNotified('Sesi berhasil diperbarui');

    expect($session->refresh()->location)->toBe('Lapangan baru')
        ->and($sessions->last()->refresh()->location)->toBe('Lapangan lama');
});

test('notification deep link selects the session filters and opens the existing session modal', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => $activePeriod->id,
        'session_date' => '2026-09-20',
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('openSessionFromNotification', $session->id)
        ->assertSet('selectedAgeClassId', (string) $squad->age_class_id)
        ->assertSet('selectedSquadId', (string) $squad->id)
        ->assertSet('notificationDate', '2026-09-20')
        ->assertActionMounted('sessionDetails')
        ->assertMountedActionModalSee('Ubah Data Sesi');

    expect($component->instance()->getEventRecord()?->getKey())->toBe($session->getKey());
});

test('clicking a selected calendar date creates a custom session for that team', function (): void {
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'is_active' => true,
    ]);
    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => $period->id,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);

    $dateClickData = [
        'date' => '2026-09-15T00:00:00.000Z',
        'dateStr' => '2026-09-15',
        'allDay' => true,
        'tzOffset' => 420,
        'view' => [
            'type' => 'dayGridMonth',
            'title' => 'September 2026',
            'currentStart' => '2026-09-01',
            'currentEnd' => '2026-10-01',
            'activeStart' => '2026-08-31',
            'activeEnd' => '2026-10-05',
        ],
    ];

    $component = Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->set('selectedAgeClassId', (string) $ageClass->id)
        ->set('selectedSquadId', (string) $squad->id)
        ->call('onDateClickJs', $dateClickData)
        ->assertActionMounted('createSession')
        ->assertSchemaStateSet([
            'squad_id' => (string) $squad->id,
            'training_period_id' => (string) $period->id,
            'session_date' => '2026-09-15',
        ], 'mountedActionSchema0')
        ->fillForm([
            'start_time' => '17:00',
            'end_time' => '19:00',
            'location' => 'Lapangan custom',
            'training_focus_id' => 'Latihan tambahan',
        ])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertNotified('Jadwal custom berhasil dibuat');

    $component
        ->call('onDateClickJs', $dateClickData)
        ->assertNotified('Sesi sudah tersedia');

    expect($component->instance()->getMountedAction())->toBeNull();

    $session = TrainingSession::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('squad_id', $squad->id)
        ->whereDate('session_date', '2026-09-15')
        ->whereNull('schedule_template_id')
        ->firstOrFail();

    expect($session->training_focus_id)->toBe('Latihan tambahan')
        ->and(TrainingSession::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('squad_id', $squad->id)
            ->whereDate('session_date', '2026-09-15')
            ->count())->toBe(1);
});

test('calendar event clicks cannot resolve a session from another selected team', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
    ]);
    $selectedSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'is_active' => true,
    ]);
    $otherSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'is_active' => true,
    ]);
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $selectedSquad->id,
        'training_period_id' => $activePeriod->id,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $selectedSquad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $otherSquad->id,
        'training_period_id' => null,
    ]);

    Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->set('selectedAgeClassId', (string) $ageClass->id)
        ->set('selectedSquadId', (string) $selectedSquad->id)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->assertStatus(404);

    expect(TrainingSessionResource::canView($session))->toBeTrue();
});

test('session side action opens confirmation and cancels without saving the edit form', function (): void {
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => Squad::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'training_period_id' => null,
        'location' => 'Lapangan lama',
    ]);

    Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->fillForm(['location' => 'Belum disimpan'])
        ->mountAction(TestAction::make('calendarContextCancelSession')->schemaComponent())
        ->assertActionMounted(TestAction::make('calendarContextCancelSession')->schemaComponent(true, 'mountedActionSchema0'))
        ->fillForm(['reason' => 'Hujan deras'])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertNotified('Sesi berhasil dibatalkan');

    expect($session->refresh()->status)->toBe(TrainingSession::STATUS_CANCELLED)
        ->and($session->location)->toBe('Lapangan lama');
});

test('completed training session opens read only details without session mutations', function (): void {
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => Squad::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'training_period_id' => null,
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->assertActionMounted('sessionDetails')
        ->assertMountedActionModalSee('Data sesi ini hanya dapat dilihat.')
        ->assertMountedActionModalDontSee('Mulai Sesi / Buka Absensi');

    expect($component->instance()->getMountedAction()->getModalSubmitAction()->isHidden())->toBeTrue();
});

test('training session click cannot open another tenants session', function (): void {
    $session = TrainingSession::factory()->create();

    Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->assertStatus(404);

    expect(TrainingSessionResource::canView($session))->toBeFalse();
});

test('training session edit validates the end time before saving', function (): void {
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => Squad::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'training_period_id' => null,
    ]);

    Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->call('onEventClickJs', ($this->sessionClickData)($session))
        ->fillForm(['start_time' => '17:00', 'end_time' => '16:00'])
        ->callMountedAction()
        ->assertHasFormErrors(['end_time' => 'after']);

    expect(substr((string) $session->refresh()->getRawOriginal('end_time'), 0, 5))->toBe('18:00');
});

test('kalender page is calendar-first without header tambah button', function (): void {
    $this->actingAs($this->admin)
        ->get('/app/calendar-events')
        ->assertOk()
        ->assertSeeLivewire(CalendarEventCalendarWidget::class);

    Livewire::actingAs($this->admin)
        ->test(ManageCalendarEvents::class)
        ->assertSuccessful()
        ->assertDontSeeHtml('wire:click="mountAction(\'createEvent\')"')
        ->assertDontSee('Tambah Event');
});

test('calendar event feed scopes its range and selects only render fields', function (): void {
    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'title' => 'Event Dalam Rentang',
        'start_date' => '2026-09-15',
        'end_date' => '2026-09-16',
    ]);
    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'title' => 'Event Di Luar Rentang',
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-02',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(CalendarEventCalendarWidget::class);
    $database = DB::connection();
    $database->enableQueryLog();
    $database->flushQueryLog();

    try {
        $events = $component->instance()->getEventsJs([
            'startStr' => '2026-09-01',
            'endStr' => '2026-10-01',
            'tzOffset' => 420,
        ]);
        $calendarQueries = collect($database->getQueryLog())
            ->filter(fn (array $query): bool => str_contains($query['query'], 'calendar_events'));
    } finally {
        $database->disableQueryLog();
    }

    expect($events)->toHaveCount(1)
        ->and($calendarQueries)->toHaveCount(1)
        ->and($calendarQueries->first()['query'])->toContain('affects_training')
        ->not->toContain('"notes"');
});

test('clicking one calendar cell creates an event for that cell only', function (): void {
    $dateClickData = [
        'date' => '2026-09-15T00:00:00.000Z',
        'dateStr' => '2026-09-15',
        'allDay' => true,
        'tzOffset' => 420,
        'view' => [
            'type' => 'dayGridMonth',
            'title' => 'September 2026',
            'currentStart' => '2026-09-01',
            'currentEnd' => '2026-10-01',
            'activeStart' => '2026-08-31',
            'activeEnd' => '2026-10-05',
        ],
    ];

    Livewire::actingAs($this->admin)
        ->test(CalendarEventCalendarWidget::class)
        ->call('onDateClickJs', $dateClickData)
        ->assertActionMounted('createCalendarEvent')
        ->assertSchemaStateSet([
            'start_date' => '2026-09-15',
            'end_date' => '2026-09-15',
        ], 'mountedActionSchema0');
});

test('dragging calendar cells creates an event for the selected inclusive range', function (): void {
    $dateSelectData = [
        'start' => '2026-09-15T00:00:00.000Z',
        'startStr' => '2026-09-15',
        'end' => '2026-09-17T00:00:00.000Z',
        'endStr' => '2026-09-17',
        'allDay' => true,
        'tzOffset' => 420,
        'view' => [
            'type' => 'dayGridMonth',
            'title' => 'September 2026',
            'currentStart' => '2026-09-01',
            'currentEnd' => '2026-10-01',
            'activeStart' => '2026-08-31',
            'activeEnd' => '2026-10-05',
        ],
    ];

    Livewire::actingAs($this->admin)
        ->test(CalendarEventCalendarWidget::class)
        ->call('onDateSelectJs', $dateSelectData)
        ->assertActionMounted('createCalendarEvent')
        ->assertSchemaStateSet([
            'start_date' => '2026-09-15',
            'end_date' => '2026-09-16',
        ], 'mountedActionSchema0');
});

test('calendar event maps to all-day guava event with its inclusive end date', function (): void {
    $event = CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'title' => 'Libur Nasional',
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-12',
        'affects_training' => true,
    ]);

    $calendarEvent = $event->toCalendarEvent();

    expect($calendarEvent->getTitle())->toBe('Libur Nasional')
        ->and($calendarEvent->getAllDay())->toBeTrue()
        ->and($calendarEvent->getStart()->toDateString())->toBe('2026-09-10')
        ->and($calendarEvent->getEnd()->toDateString())->toBe('2026-09-12')
        ->and($calendarEvent->getBackgroundColor())->toBe('#dc2626');
});

test('theme css imports guava calendar assets', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('vendor/guava/calendar/resources/css/theme.css')
        ->toContain('vendor/guava/calendar/resources/**/*')
        ->toContain('ssb-training-session-material-popover')
        ->toContain('ssb-training-session-modal')
        ->toContain('var(--sidebar-width)')
        ->toContain('border-radius: 1rem');
});

test('manajemen jadwal renders an age class and squad calendar', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'U-13',
        'age' => 13,
        'is_active' => true,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'U-13 Utama',
        'is_active' => true,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-10',
        'start_time' => '16:00:00',
        'end_time' => '18:00:00',
        'training_focus' => 'Teknik dasar',
    ]);

    $this->actingAs($this->admin)
        ->get('/app/training-sessions')
        ->assertOk()
        ->assertSeeLivewire(TrainingSessionCalendarWidget::class);

    Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->assertSee('Kelompok Usia')
        ->assertSeeHtml('data-training-session-calendar')
        ->assertDontSee('Klik kanan pada jadwal untuk melihat aksi sesi.')
        ->assertSee('Tim');

    $view = file_get_contents(base_path('resources/views/filament/app/widgets/training-session-calendar.blade.php'));
    $calendarScript = file_get_contents(base_path('resources/js/training-session-calendar.js'));

    expect($view)
        ->toContain('data-training-session-calendar')
        ->toContain('wire:key="training-session-calendar-')
        ->toContain('x-data="calendar({')
        ->toContain('dateClickEnabled: @js(')
        ->toContain(':wire:poll.10s="$pollingAllowed ? \'refreshRecords\' : null"')
        ->toContain('hasEventClickContextMenu: false')
        ->not->toContain('x-on:click.capture')
        ->not->toContain('x-init=');

    expect($calendarScript)
        ->toContain('showMaterialPopover')
        ->toContain('calendarData?.calendar?.getView?.()')
        ->toContain("document.addEventListener('contextmenu', openSessionContextMenu, true)")
        ->toContain("contextMenu.loadActions('eventClick', data, eventElement)")
        ->toContain('contextMenu.openMenu(mouseEvent, eventElement)')
        ->toContain('if (! eventElement || ! root.contains(eventElement))')
        ->not->toContain("setAttribute('title', 'Materi: '");

    $calendarEvent = $session->toCalendarEvent();

    expect($calendarEvent->getTitle())->toContain('16:00 - 18:00')
        ->and($calendarEvent->getTitle())->not->toContain('Teknik dasar')
        ->and($calendarEvent->getExtendedProps()['trainingFocus'])->toBe('Teknik dasar')
        ->and($calendarEvent->getAllDay())->toBeTrue()
        ->and($calendarEvent->getEnd()->toDateString())->toBe('2026-09-10')
        ->and($calendarEvent->getStart()->toDateString())->toBe('2026-09-10')
        ->and($calendarEvent->getBackgroundColor())->toBe('#2563eb');
});

test('calendar dropdowns only show teams with sessions in the active period', function (): void {
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $oldPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => false,
    ]);
    $activeAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'ACTIVE-AGE-12',
        'name' => 'Usia Aktif',
        'age' => 12,
        'is_active' => true,
    ]);
    $oldAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'OLD-AGE-13',
        'name' => 'Usia Lama',
        'age' => 13,
        'is_active' => true,
    ]);
    $activeSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $activeAgeClass->id,
        'is_active' => true,
    ]);
    $oldSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $oldAgeClass->id,
        'is_active' => true,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $activeSquad->id,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $oldPeriod->id,
        'squad_id' => $oldSquad->id,
    ]);

    $component = Livewire::actingAs($this->admin)->test(TrainingSessionCalendarWidget::class);

    expect($component->instance()->ageClasses()->pluck('id')->all())
        ->toContain($activeAgeClass->id)
        ->not->toContain($oldAgeClass->id);

    $component->set('selectedAgeClassId', (string) $activeAgeClass->id);

    expect($component->instance()->squads()->pluck('id')->all())
        ->toContain($activeSquad->id)
        ->not->toContain($oldSquad->id);
});

test('calendar restores valid filters from the query string and clears stale team selections', function (): void {
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $firstAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'QUERY10',
        'name' => 'Usia Query Pertama',
        'age' => 10,
        'is_active' => true,
    ]);
    $secondAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'QUERY11',
        'name' => 'Usia Query Kedua',
        'age' => 11,
        'is_active' => true,
    ]);
    $firstSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $firstAgeClass->id,
        'is_active' => true,
    ]);
    $secondSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $secondAgeClass->id,
        'is_active' => true,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $firstSquad->id,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $secondSquad->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->withQueryParams([
            'age_class_id' => (string) $firstAgeClass->id,
            'squad_id' => (string) $secondSquad->id,
        ])
        ->test(TrainingSessionCalendarWidget::class)
        ->assertSet('selectedAgeClassId', (string) $firstAgeClass->id)
        ->assertSet('selectedSquadId', null);

    $component
        ->set('selectedSquadId', (string) $firstSquad->id)
        ->set('selectedAgeClassId', (string) $secondAgeClass->id)
        ->assertSet('selectedAgeClassId', (string) $secondAgeClass->id)
        ->assertSet('selectedSquadId', null)
        ->set('selectedSquadId', (string) $secondSquad->id)
        ->assertSet('selectedSquadId', (string) $secondSquad->id);
});

test('opening attendance through the API is visible in schedule status and calendar event', function (): void {
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => Squad::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'training_period_id' => null,
        'status' => TrainingSession::STATUS_SCHEDULED,
        'attendance_opened_at' => now(),
        'attendance_closed_at' => null,
    ]);

    $calendarEvent = $session->toCalendarEvent();

    expect(TrainingSessionResource::attendanceStatusLabel($session))->toBe('Dibuka')
        ->and(TrainingSessionResource::attendanceStatusColor($session))->toBe('warning')
        ->and($calendarEvent->getBackgroundColor())->toBe('#d97706')
        ->and($calendarEvent->getTitle())->toContain('Absensi dibuka')
        ->and($calendarEvent->getExtendedProps()['attendanceStatus'])->toBe('open')
        ->and($calendarEvent->getClassNames())->toContain('is-attendance-open');
});

test('training session calendar provides labelled context menu actions', function (): void {
    $widget = Livewire::actingAs($this->admin)
        ->test(TrainingSessionCalendarWidget::class)
        ->instance();

    expect($widget->hasContextMenu(Context::EventClick))->toBeTrue()
        ->and($widget->rescheduleSessionContextMenuAction()->getLabel())->toBe('Jadwalkan Ulang')
        ->and($widget->openAttendanceContextMenuAction()->getLabel())->toBe('Mulai Sesi / Buka Absensi')
        ->and($widget->completeAttendanceContextMenuAction()->getLabel())->toBe('Tutup Absensi')
        ->and($widget->cancelSessionContextMenuAction()->getLabel())->toBe('Batalkan Sesi');
});

test('training session panel works without the table right click plugin', function (): void {
    expect(Filament::getPanel('ssb')->hasPlugin('filament-right-click'))->toBeFalse();

    Livewire::actingAs($this->admin)
        ->test(ManageTrainingSessions::class)
        ->assertSuccessful()
        ->assertSeeLivewire(TrainingSessionCalendarWidget::class);
});

test('training session table shows a QR image for an open attendance session', function (): void {
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => Squad::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'training_period_id' => null,
        'attendance_opened_at' => now(),
        'attendance_closed_at' => null,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageTrainingSessions::class)
        ->mountAction(TestAction::make('showQr')->table($session))
        ->assertActionMounted(TestAction::make('showQr')->table($session))
        ->assertMountedActionModalSee('QR Absensi')
        ->assertMountedActionModalSee($session->refresh()->attendance_qr_code)
        ->assertMountedActionModalSee('Download QR')
        ->assertMountedActionModalSee('text-4xl')
        ->assertMountedActionModalSee('data:image/svg+xml;base64,');
});

test('tambah sesi khusus is no longer available from the header', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManageTrainingSessions::class)
        ->assertDontSee('Tambah Sesi Khusus');
});

test('individual session creation detects a session generated by the mass schedule', function (): void {
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $date = '2026-09-10';

    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'session_date' => $date,
        'schedule_template_id' => null,
    ]);

    expect(fn (): TrainingSession => app(TrainingSessionService::class)->create($this->admin, [
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'session_date' => $date,
        'start_time' => '19:00',
        'end_time' => '20:00',
    ]))->toThrow('Sesi untuk Tim pada tanggal tersebut sudah dibuat.', ApiException::class);
});
