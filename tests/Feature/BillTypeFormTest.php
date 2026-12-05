<?php

use App\Actions\Finance\CancelFinanceBill;
use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\BillTypes\Pages\ManageBillTypes;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\RecurringFinanceBillIssuer;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\Enums\Width;
use Filament\Support\RawJs;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    TrainingPeriod::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('bill type default amount uses Indonesian rupiah formatting', function (): void {
    $defaultAmount = collect(BillTypeResource::formComponents())
        ->first(fn (object $component): bool => $component->getName() === 'default_amount');

    expect($defaultAmount)
        ->toBeInstanceOf(TextInput::class)
        ->and($defaultAmount->getPrefixLabel())->toBe('Rp')
        ->and($defaultAmount->getMask())->toBeInstanceOf(RawJs::class)
        ->and($defaultAmount->getStripCharacters())->toBe(['.'])
        ->and($defaultAmount->isNumeric())->toBeTrue()
        ->and($defaultAmount->getMinValue())->toBe(0);
});

test('recurring type exposes the shared calendar and student join-date modes', function (): void {
    $cycleMode = collect(BillTypeResource::formComponents())
        ->first(fn (object $component): bool => $component->getName() === 'cycle_mode');

    expect($cycleMode)
        ->toBeInstanceOf(ToggleButtons::class)
        ->and($cycleMode->getOptions())->toBe([
            BillType::CYCLE_MODE_CALENDAR => 'Kalender bersama',
            BillType::CYCLE_MODE_JOIN_DATE => 'Berdasarkan tanggal masuk siswa',
        ]);
});

test('cycle date helper text describes the due day for every interval', function (): void {
    expect(BillTypeResource::calendarScheduleHelperText('weekly'))->toContain('5 = Jumat')
        ->and(BillTypeResource::calendarScheduleHelperText('monthly'))->toContain('tanggal 10 setiap bulan')
        ->and(BillTypeResource::calendarScheduleHelperText('quarterly'))->toContain('10 Maret, 10 Juni')
        ->and(BillTypeResource::calendarScheduleHelperText('four_monthly'))->toContain('10 April, 10 Agustus')
        ->and(BillTypeResource::calendarScheduleHelperText('yearly'))->toContain('10 Desember setiap tahun')
        ->and(BillTypeResource::joinDateScheduleHelperText('weekly'))->toContain('setiap 7 hari')
        ->and(BillTypeResource::joinDateScheduleHelperText('monthly'))->toContain('31 Januari berarti jatuh tempo 28 Februari')
        ->and(BillTypeResource::joinDateScheduleHelperText('quarterly'))->toContain('31 Januari berarti jatuh tempo 30 April')
        ->and(BillTypeResource::joinDateScheduleHelperText('four_monthly'))->toContain('31 Januari berarti jatuh tempo 31 Mei')
        ->and(BillTypeResource::joinDateScheduleHelperText('yearly'))->toContain('29 Februari');
});

test('calendar cycle form supports automatic period end dates', function (): void {
    $dueDateMode = collect(BillTypeResource::formComponents())
        ->first(fn (object $component): bool => $component->getName() === 'due_date_mode');

    expect($dueDateMode)
        ->toBeInstanceOf(ToggleButtons::class)
        ->and($dueDateMode->getOptions())->toBe([
            BillType::DUE_DATE_MODE_PERIOD_END => 'Akhir siklus (otomatis)',
            BillType::DUE_DATE_MODE_FIXED => 'Tanggal tertentu',
        ])
        ->and(BillTypeResource::periodEndScheduleHelperText('weekly'))->toContain('Minggu')
        ->and(BillTypeResource::periodEndScheduleHelperText('monthly'))->toContain('28, 29, 30, atau 31')
        ->and(BillTypeResource::periodEndScheduleHelperText('quarterly'))->toContain('Maret, Juni, September, dan Desember')
        ->and(BillTypeResource::periodEndScheduleHelperText('four_monthly'))->toContain('April, Agustus, dan Desember')
        ->and(BillTypeResource::periodEndScheduleHelperText('yearly'))->toContain('31 Desember');
});

test('recurring type row can synchronize missing student bills repeatedly without duplicates', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'recipient_type' => 'all',
    ]);

    $component = Livewire::actingAs($this->admin)->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->count())->toBe(1);

    $component->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->count())->toBe(1);
});

test('tenant may configure at most two recurring bill types while non-cycle types remain available', function (): void {
    $firstCycleType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    $targetStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $secondCycleType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'recipient_type' => 'student',
        'recipient_ids' => [$targetStudent->id],
    ]);

    expect(fn () => BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'four_monthly',
        'recipient_type' => 'student',
        'recipient_ids' => ['different-student'],
    ]))
        ->toThrow(ValidationException::class, 'maksimal memiliki dua jenis tagihan siklus');

    expect(fn () => BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'recipient_type' => 'all',
    ]))
        ->toThrow(ValidationException::class, 'Cakupan siswa ini sudah dipakai');

    $nonCycleType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'one_time',
    ]);

    expect($firstCycleType->recurring_slot)->toBe('cycle_1')
        ->and($secondCycleType->recurring_slot)->toBe('cycle_2')
        ->and($nonCycleType->recurring_slot)->toBeNull()
        ->and(collect(BillTypeResource::formComponents())->contains(fn (object $component): bool => $component->getName() === 'recipient_type'))->toBeTrue();
});

test('recurring bill types assign students only through explicit synchronization', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U15-NOTIFICATION',
        'age' => 15,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);

    foreach (range(1, 2) as $index) {
        $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $user->student->id,
            'squad_id' => $squad->id,
        ]);
    }

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callAction(TestAction::make('create'), data: [
            'name' => 'Iuran Kelompok Usia',
            'default_amount' => '500000',
            'billing_cycle' => 'four_monthly',
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $billType = BillType::query()->where('name', 'Iuran Kelompok Usia')->firstOrFail();
    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->count())->toBe(0);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->count())->toBe(3);

    $newUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $newUser->student->id,
        'squad_id' => $squad->id,
    ]);

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->count())->toBe(3);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->count())->toBe(4);
});

test('creating a bill type generates its code when the name changes', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callAction(TestAction::make('create'), data: [
            'name' => 'Iuran Regresi',
            'default_amount' => '10000',
            'billing_cycle' => 'four_monthly',
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $billType = BillType::query()->where('name', 'Iuran Regresi')->firstOrFail();

    expect($billType->code)->toStartWith('iuran_regresi_')
        ->and($billType->tenant_id)->toBe($this->tenant->id);
});

test('bill types can be filtered by status and billing cycle', function (): void {
    $activeMonthly = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Iuran Bulanan Aktif',
        'billing_cycle' => 'four_monthly',
        'is_active' => true,
    ]);
    $inactiveOneTime = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tagihan Sekali Nonaktif',
        'billing_cycle' => 'one_time',
        'is_active' => false,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('billing_cycle')
        ->filterTable('billing_cycle', 'four_monthly')
        ->filterTable('is_active', '0');

    expect($component->instance()->getTable()->getFiltersLayout())->toBe(FiltersLayout::Modal)
        ->and($component->instance()->getTable()->getFiltersFormWidth())->toBe(Width::Large);
});

test('bill type delete action is disabled when it has related finance data', function (): void {
    $freeType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);
    $usedType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'bill_type_id' => $usedType->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->assertTableActionEnabled('delete', $freeType)
        ->assertTableActionDisabled('delete', $usedType);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $usedType->id);

    expect($usedType->hasRelatedRecords())->toBeTrue()
        ->and(array_key_exists('finance_bills_count', $record->getAttributes()))->toBeTrue()
        ->and(BillTypeResource::canDelete($usedType))->toBeFalse()
        ->and(fn (): ?bool => $usedType->delete())->toThrow(LogicException::class, 'Jenis tagihan tidak dapat dihapus');
});

test('bill type without related data can be deleted', function (): void {
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callAction(TestAction::make('delete')->table($billType))
        ->assertNotified();

    expect(BillType::query()->find($billType->getKey()))->toBeNull();
});

test('bill types support bulk deletion and skip types with related finance data', function (): void {
    $freeType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);
    $usedType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'bill_type_id' => $usedType->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->assertTableBulkActionExists('deleteBillTypes')
        ->callTableBulkAction('deleteBillTypes', collect([$usedType, $freeType]))
        ->assertNotified('Menghapus 1 dari 2 jenis tagihan');

    expect(BillType::query()->whereKey($usedType->id)->exists())->toBeTrue()
        ->and(BillType::query()->whereKey($freeType->id)->exists())->toBeFalse();
});

test('editing a bill type loads the exact default amount and schedule fields into the modal', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U14-EDIT',
        'age' => 14,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);

    $oneTimeBillType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'test',
        'code' => 'test_831615',
        'default_amount' => 500000,
        'billing_cycle' => 'one_time',
        'description' => 'Tagihan pendaftaran turnamen',
        'is_active' => true,
    ]);

    $recurringBillType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Iuran Bulanan Tim',
        'code' => 'iuran_bulanan_tim_112233',
        'default_amount' => 1250000,
        'billing_cycle' => 'monthly',
        'cycle_mode' => BillType::CYCLE_MODE_CALENDAR,
        'recipient_type' => 'squad',
        'recipient_ids' => [$squad->id],
        'due_date_mode' => BillType::DUE_DATE_MODE_FIXED,
        'due_day' => 15,
        'description' => 'Iuran rutin bulanan',
        'is_active' => false,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->mountTableAction('edit', $oneTimeBillType)
        ->assertTableActionDataSet([
            'name' => 'test',
            'code' => 'test_831615',
            'default_amount' => 500000,
            'billing_cycle' => 'one_time',
            'description' => 'Tagihan pendaftaran turnamen',
            'is_active' => true,
        ])
        ->setTableActionData([
            'default_amount' => '750.000',
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->mountTableAction('edit', $recurringBillType)
        ->assertTableActionDataSet([
            'name' => 'Iuran Bulanan Tim',
            'code' => 'iuran_bulanan_tim_112233',
            'default_amount' => 1250000,
            'billing_cycle' => 'monthly',
            'cycle_mode' => BillType::CYCLE_MODE_CALENDAR,
            'recipient_type' => 'squad',
            'recipient_ids' => [$squad->id],
            'due_date_mode' => BillType::DUE_DATE_MODE_FIXED,
            'due_day' => 15,
            'description' => 'Iuran rutin bulanan',
            'is_active' => false,
        ]);

    expect((float) $oneTimeBillType->refresh()->default_amount)->toBe(750000.0);
});

test('cancelled recurring bill can be reassigned through bill type synchronization', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'recipient_type' => 'all',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    $firstBill = FinanceBill::query()
        ->where('bill_type_id', $billType->id)
        ->where('student_id', $student->student->id)
        ->firstOrFail();

    app(CancelFinanceBill::class)($this->admin, $firstBill);

    expect($firstBill->refresh()->status)->toBe('cancelled');

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    expect(FinanceBill::query()
        ->where('bill_type_id', $billType->id)
        ->where('student_id', $student->student->id)
        ->where('status', '!=', 'cancelled')
        ->count())->toBe(0);

    $preview = app(RecurringFinanceBillIssuer::class)->previewBillTypeSync($billType);

    expect(collect($preview)->pluck('student_id')->all())->toContain((string) $student->student->id);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Sinkronisasi selesai');

    $bills = FinanceBill::query()
        ->where('bill_type_id', $billType->id)
        ->where('student_id', $student->student->id)
        ->orderBy('created_at')
        ->get();

    expect($bills)->toHaveCount(2)
        ->and($bills->where('status', 'cancelled'))->toHaveCount(1)
        ->and($bills->where('status', 'issued'))->toHaveCount(1)
        ->and($bills->pluck('invoice_number')->unique())->toHaveCount(2);

    Livewire::actingAs($this->admin)
        ->test(ManageBillTypes::class)
        ->callTableAction('syncRecurringBills', $billType)
        ->assertHasNoTableActionErrors();

    expect(FinanceBill::query()
        ->where('bill_type_id', $billType->id)
        ->where('student_id', $student->student->id)
        ->count())->toBe(2);
});
