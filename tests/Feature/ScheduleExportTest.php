<?php

use App\Exports\ScheduleExport;
use App\Filament\App\Resources\Schedules\Pages\ManageSchedules;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Models\AgeClass;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('jadwal provides filters and an export action', function (): void {
    $component = Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertActionExists('exportSchedules')
        ->assertTableFilterExists('squad_id')
        ->assertTableFilterExists('training_period_id')
        ->assertTableFilterExists('day_of_week')
        ->assertTableFilterExists('is_active');

    $table = $component->instance()->getTable();

    expect($table->getColumn('is_active'))->not->toBeNull()
        ->and($table->getFilter('training_period_id')->getLabel())->toBe('Periode akademik')
        ->and($table->getFilter('is_active')->getLabel())->toBe('Status jadwal')
        ->and($table->getFiltersFormColumns())->toBe(['default' => 1, 'sm' => 2])
        ->and($table->getFiltersFormWidth())->toBe(Width::Large);
});

test('jadwal export applies the selected filters', function (): void {
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Export Jadwal',
    ]);
    $includedSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $excludedSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $includedSquad->id,
        'day_of_week' => 2,
        'is_active' => true,
    ]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $excludedSquad->id,
        'day_of_week' => 3,
        'is_active' => false,
    ]);

    Excel::fake();

    $this->get(route('schedules.export', [
        'filters' => [
            'squad_id' => ['value' => $includedSquad->id],
            'training_period_id' => ['value' => $period->id],
            'day_of_week' => ['value' => 2],
            'is_active' => ['value' => '1'],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('data-jadwal.xlsx', function (ScheduleExport $export) use ($included): bool {
        $rows = $export->collection();

        return $rows->count() === 1
            && $rows->first()[1] === $included->squad->name
            && $rows->first()[3] === 'Selasa'
            && $rows->first()[8] === 'Aktif';
    });
});

test('jadwal period filter keeps the active period as default and can show history', function (): void {
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $oldPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Jadwal Lama',
        'is_active' => false,
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $activeSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
    ]);
    $oldSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $oldPeriod->id,
        'squad_id' => $squad->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertCanSeeTableRecords([$activeSchedule])
        ->assertCanNotSeeTableRecords([$oldSchedule])
        ->filterTable('training_period_id', $oldPeriod->id)
        ->assertCanSeeTableRecords([$oldSchedule])
        ->assertCanNotSeeTableRecords([$activeSchedule]);
});

test('jadwal list eager loads table relations without per-row queries', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $schedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);

    $record = ScheduleResource::getEloquentQuery()
        ->whereKey($schedule->id)
        ->firstOrFail();

    expect($record->relationLoaded('trainingPeriod'))->toBeTrue()
        ->and($record->relationLoaded('squad'))->toBeTrue();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $record->trainingPeriod?->name;
    $record->squad?->name;
    $record->training_focus_id;
    $record->training_focus_description_id;

    expect(DB::getQueryLog())->toBe([]);
});

test('jadwal table shows the squad age instead of the age class name', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia Dua Belas',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Garuda',
    ]);
    $schedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertTableColumnStateSet('squad.name', 'Tim Garuda - U12', $schedule);
});

test('jadwal delete action stays enabled when related sessions have no attendance activity', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $freeSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);
    $usedSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);
    $relatedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'schedule_template_id' => $usedSchedule->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertTableActionEnabled('delete', $freeSchedule)
        ->assertTableActionEnabled('delete', $usedSchedule);

    $component->callAction(TestAction::make('delete')->table($usedSchedule));

    expect(TrainingScheduleTemplate::query()->whereKey($usedSchedule->id)->exists())->toBeFalse()
        ->and($relatedSession->fresh()->schedule_template_id)->toBeNull();
});

test('jadwal deletion detects opened sessions and attendance activity', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $schedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);
    $openedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'schedule_template_id' => $schedule->id,
        'attendance_opened_at' => now(),
        'session_date' => '2026-09-28',
    ]);
    $coachSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'schedule_template_id' => $schedule->id,
        'session_date' => '2026-09-29',
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $coachSession->id,
        'coach_profile_id' => CoachProfile::factory()->create(['tenant_id' => $this->tenant->id])->id,
    ]);
    $studentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'schedule_template_id' => $schedule->id,
        'session_date' => '2026-09-30',
    ]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $studentSession->id,
        'student_id' => Student::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'recorded_by' => $this->admin->id,
    ]);

    $record = ScheduleResource::getEloquentQuery()->whereKey($schedule->id)->firstOrFail();

    expect($record->hasRelatedRecords())->toBeTrue()
        ->and($record->hasAttendanceActivity())->toBeTrue()
        ->and($record->deletionRestrictionMessage())->toContain('3 sesi sudah dibuka');

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertTableActionDisabled('delete', $schedule);
});

test('jadwal supports bulk deletion and skips schedules with attendance activity', function (): void {
    $period = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('is_active', true)
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $blockedSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);
    $freeSchedule = TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
    ]);
    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'schedule_template_id' => $blockedSchedule->id,
        'attendance_opened_at' => now(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSchedules::class)
        ->assertTableBulkActionExists('deleteSchedules')
        ->callTableBulkAction('deleteSchedules', collect([$blockedSchedule, $freeSchedule]))
        ->assertNotified('Menghapus 1 dari 2 jadwal');

    expect(TrainingScheduleTemplate::query()->whereKey($blockedSchedule->id)->exists())->toBeTrue()
        ->and(TrainingScheduleTemplate::query()->whereKey($freeSchedule->id)->exists())->toBeFalse();
});
