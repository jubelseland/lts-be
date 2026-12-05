<?php

use App\Filament\App\Resources\PlayerReports\Pages\ManagePlayerReports;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Filament\App\Widgets\PlayerReportSummaryStats;
use App\Models\AgeClass;
use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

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

test('data rapor menampilkan roster siswa sesuai periode akademik yang dipilih', function (): void {
    $selectedStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Periode Terpilih',
    ]);
    $otherStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Periode Lain',
    ]);
    $selectedPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Januari - April 2030',
        'start_date' => '2030-01-01',
        'end_date' => '2030-04-30',
    ]);
    $otherPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Mei - Agustus 2030',
        'start_date' => '2030-05-01',
        'end_date' => '2030-08-31',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $selectedStudent->id,
        'squad_id' => $squad->id,
        'starts_at' => '2030-01-01',
        'ends_at' => '2030-04-30',
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'squad_id' => $squad->id,
        'starts_at' => '2030-05-01',
        'ends_at' => '2030-08-31',
    ]);
    $selectedReport = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $selectedStudent->id,
        'training_period_id' => $selectedPeriod->id,
        'uploaded_by' => $this->admin->id,
    ]);
    $otherReport = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'training_period_id' => $otherPeriod->id,
        'uploaded_by' => $this->admin->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->filterTable('training_period_id', $selectedPeriod->id)
        ->assertCanSeeTableRecords([$selectedStudent])
        ->assertCanNotSeeTableRecords([$otherStudent])
        ->filterTable('training_period_id', $otherPeriod->id)
        ->assertCanSeeTableRecords([$otherStudent])
        ->assertCanNotSeeTableRecords([$selectedStudent]);

    expect($selectedReport->student_id)->toBe($selectedStudent->id)
        ->and($otherReport->student_id)->toBe($otherStudent->id);
});

test('data rapor filters are displayed above the table', function (): void {
    $component = Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertTableFilterExists('training_period_id')
        ->assertDontSee('Terapkan filter');

    expect($component->instance()->getTable()->getFiltersLayout())
        ->toBe(FiltersLayout::AboveContent)
        ->and($component->instance()->getTable()->hasDeferredFilters())->toBeFalse()
        ->and($component->instance()->getTable()->persistsFiltersInSession())->toBeFalse();
});

test('data rapor restores URL filters and resets team when age class changes', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2035-01-01',
        'end_date' => '2035-04-30',
    ]);
    $firstAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U91-RAPOR',
        'name' => 'KU Pertama Rapor',
        'age' => 91,
    ]);
    $secondAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U92-RAPOR',
        'name' => 'KU Kedua Rapor',
        'age' => 92,
    ]);
    $firstSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $firstAgeClass->id,
        'name' => 'Tim Pertama Rapor',
    ]);
    $secondSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $secondAgeClass->id,
        'name' => 'Tim Kedua Rapor',
    ]);
    $thirdSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $secondAgeClass->id,
        'name' => 'Tim Ketiga Rapor',
    ]);
    $firstStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $secondStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $thirdStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    foreach ([
        [$firstStudent, $firstSquad],
        [$secondStudent, $secondSquad],
        [$thirdStudent, $thirdSquad],
    ] as [$student, $squad]) {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'squad_id' => $squad->id,
            'starts_at' => '2035-01-01',
            'ends_at' => '2035-04-30',
        ]);
    }

    $component = Livewire::actingAs($this->admin)
        ->withQueryParams([
            'filters' => [
                'training_period_id' => ['value' => $period->id],
                'age_class_id' => ['value' => $firstAgeClass->id],
                'squad_id' => ['value' => $firstSquad->id],
            ],
        ])
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', $period->id)
        ->assertSet('tableFilters.age_class_id.value', $firstAgeClass->id)
        ->assertSet('tableFilters.squad_id.value', $firstSquad->id)
        ->assertCanSeeTableRecords([$firstStudent])
        ->assertCanNotSeeTableRecords([$secondStudent, $thirdStudent])
        ->filterTable('age_class_id', $secondAgeClass->id)
        ->assertSet('tableFilters.age_class_id.value', $secondAgeClass->id)
        ->assertSet('tableFilters.squad_id.value', null)
        ->assertCanSeeTableRecords([$secondStudent, $thirdStudent])
        ->assertCanNotSeeTableRecords([$firstStudent])
        ->filterTable('squad_id', $secondSquad->id)
        ->assertCanSeeTableRecords([$secondStudent])
        ->assertCanNotSeeTableRecords([$firstStudent, $thirdStudent]);

    expect($component->instance()->getTable()->getFilter('squad_id')?->getOptions())
        ->toMatchArray([
            $secondSquad->id => 'Tim Kedua Rapor',
            $thirdSquad->id => 'Tim Ketiga Rapor',
        ])
        ->not->toHaveKey($firstSquad->id);
});

test('data rapor removes an incompatible team restored from URL parameters', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2036-01-01',
        'end_date' => '2036-04-30',
    ]);
    $firstAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U93-RAPOR',
        'name' => 'KU URL Rapor',
        'age' => 93,
    ]);
    $otherAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U94-RAPOR',
        'name' => 'KU URL Lain',
        'age' => 94,
    ]);
    $incompatibleSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $otherAgeClass->id,
    ]);

    Livewire::actingAs($this->admin)
        ->withQueryParams([
            'filters' => [
                'training_period_id' => ['value' => $period->id],
                'age_class_id' => ['value' => $firstAgeClass->id],
                'squad_id' => ['value' => $incompatibleSquad->id],
            ],
        ])
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', $period->id)
        ->assertSet('tableFilters.age_class_id.value', $firstAgeClass->id)
        ->assertSet('tableFilters.squad_id.value', null);
});

test('upload rapor form uses the active period instead of a period dropdown', function (): void {
    $activePeriod = TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->active()
        ->first() ?? TrainingPeriod::factory()->active()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    $componentNames = array_map(
        static fn (object $component): string => $component->getName(),
        PlayerReportResource::uploadFormComponents(),
    );

    expect($componentNames)
        ->toContain('student_id', 'active_period', 'file_path')
        ->not->toContain('training_period_id')
        ->and(PlayerReportResource::activeTrainingPeriod()?->is($activePeriod))->toBeTrue();
});

test('data rapor eager loads every relationship used by the table', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create(['tenant_id' => $this->tenant->id]);
    $report = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'training_period_id' => $period->id,
        'uploaded_by' => $this->admin->id,
    ]);

    $record = PlayerReportResource::getEloquentQuery()
        ->whereKey($report->getKey())
        ->firstOrFail();

    expect($record->relationLoaded('trainingPeriod'))->toBeTrue()
        ->and($record->student?->relationLoaded('squadMemberships'))->toBeTrue()
        ->and($record->student?->squadMemberships->every(fn (StudentSquadMembership $membership): bool => $membership->status === StudentSquadMembership::STATUS_ACTIVE))->toBeTrue();
});

test('data rapor period filter only offers periods from the current tenant', function (): void {
    $currentTenantPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Tenant Saat Ini',
    ]);
    $otherTenant = Tenant::factory()->create();
    $otherTenantPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $otherTenant->id,
        'name' => 'Periode Tenant Lain',
    ]);

    expect(PlayerReportResource::getNavigationLabel())->toBe('Daftar Rapor')
        ->and(PlayerReportResource::getNavigationGroup())->toBe('Rapor & Prestasi')
        ->and(PlayerReportResource::periodFilter()->getOptions())
        ->toMatchArray([$currentTenantPeriod->id => 'Periode Tenant Saat Ini'])
        ->not->toHaveKey($otherTenantPeriod->id);
});

test('data rapor menampilkan status upload dan filter roster berdasarkan tim serta kelompok usia', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2031-01-01',
        'end_date' => '2031-04-30',
    ]);
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U71-RAPOR-STATUS',
        'name' => 'U 13 Rapor',
        'age' => 71,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Rapor Utama',
    ]);
    $otherAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U72-RAPOR-STATUS',
        'name' => 'U 15 Rapor',
        'age' => 72,
    ]);
    $otherSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $otherAgeClass->id,
        'name' => 'Tim Rapor Lain',
    ]);
    $uploadedStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Sudah Upload']);
    $missingStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Belum Upload']);

    foreach ([$uploadedStudent, $missingStudent] as $student) {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'squad_id' => $squad->id,
            'starts_at' => '2031-01-01',
            'ends_at' => '2031-04-30',
        ]);
    }

    $uploadedReport = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $uploadedStudent->id,
        'training_period_id' => $period->id,
        'uploaded_by' => $this->admin->id,
        'file_path' => 'students/reports/existing-report.pdf',
        'original_name' => 'rapor-lama.pdf',
    ]);
    Storage::fake('s3')->put($uploadedReport->file_path, 'existing report');

    $component = Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $period->id],
            'squad_id' => ['value' => $squad->id],
            'age_class_id' => ['value' => $ageClass->id],
        ])
        ->assertCanSeeTableRecords([$uploadedStudent, $missingStudent])
        ->assertTableColumnStateSet('report_status', 'Sudah diupload', $uploadedStudent)
        ->assertTableColumnStateSet('report_status', 'Belum diupload', $missingStudent)
        ->assertTableColumnStateSet('original_name', 'Lihat Rapor', $uploadedStudent)
        ->assertTableColumnStateSet('original_name', null, $missingStudent)
        ->assertTableColumnStateSet('student_squad', 'Tim Rapor Utama', $missingStudent)
        ->assertTableColumnStateSet('student_age_class', 'U 13 Rapor', $missingStudent)
        ->assertTableColumnStateSet('attendance_percentage', '0.0%', $missingStudent)
        ->assertActionExists('exportReports')
        ->assertActionDoesNotExist('createReport')
        ->assertActionDoesNotExist('create')
        ->assertTableActionDoesNotExist('viewReport')
        ->assertTableActionDoesNotExist('editReport')
        ->assertTableActionVisible('uploadReport', $uploadedStudent)
        ->assertTableActionVisible('uploadReport', $missingStudent);

    $component->assertDontSee('rapor-lama.pdf');

    $component
        ->assertTableFilterExists('report_status')
        ->filterTable('report_status', 'uploaded')
        ->assertCanSeeTableRecords([$uploadedStudent])
        ->assertCanNotSeeTableRecords([$missingStudent])
        ->filterTable('report_status', 'missing')
        ->assertCanSeeTableRecords([$missingStudent])
        ->assertCanNotSeeTableRecords([$uploadedStudent])
        ->filterTable('report_status', null);

    $table = $component->instance()->getTable();
    $attendanceColumnPosition = array_search('attendance_percentage', array_keys($table->getColumns()), true);
    $attendanceDetailsColumnPosition = array_search('attendance_details', array_keys($table->getColumns()), true);
    $fileNameColumnPosition = array_search('original_name', array_keys($table->getColumns()), true);
    $reportFileColumn = $table->getColumns()['original_name'];
    $attendanceColumn = $table->getColumns()['attendance_percentage'];
    $attendanceSummaryAction = clone $attendanceColumn->getAction();
    $uploadReportAction = clone $table->getAction('uploadReport');

    expect($attendanceColumnPosition)->toBeGreaterThan($fileNameColumnPosition)
        ->and($reportFileColumn->getLabel())->toBe('Rapor')
        ->and($attendanceDetailsColumnPosition)->toBeFalse()
        ->and($attendanceColumn->isBadge())->toBeFalse()
        ->and($attendanceColumn->getTooltip())->toBe('Detail absensi')
        ->and($attendanceColumn->getIcon($attendanceColumn->getState()))->toBe(Heroicon::OutlinedEye)
        ->and($table->getRecordActionsColumnLabel())->toBeNull()
        ->and($attendanceSummaryAction->getTooltip())->toBe('Detail absensi')
        ->and($table->getAction('viewReport'))->toBeNull()
        ->and($table->getAction('editReport'))->toBeNull()
        ->and($uploadReportAction->isIconButton())->toBeTrue();

    $component->assertSee('Detail absensi');

    $component
        ->mountTableAction('attendanceSummary', $uploadedStudent)
        ->assertMountedActionModalSee(['Detail absensi - Siswa Sudah Upload'])
        ->unmountTableAction();

    $uploadAction = clone $component->instance()->getTable()->getAction('uploadReport');
    $uploadAction->record($missingStudent);

    expect($uploadAction->getContext())->toMatchArray([
        'recordKey' => (string) $missingStudent->getKey(),
        'table' => true,
    ]);

    $component
        ->mountTableAction('uploadReport', $missingStudent)
        ->assertMountedActionModalSee([
            'Upload rapor Siswa Belum Upload',
            'Periode akademik',
            'File rapor',
            'Upload Rapor',
            'Batal',
        ])
        ->unmountTableAction()
        ->mountTableAction('uploadReport', $uploadedStudent)
        ->assertMountedActionModalSee([
            'Edit Rapor Siswa Sudah Upload',
            'Edit Rapor',
        ])
        ->assertTableActionDataSet([
            'file_path' => $uploadedReport->file_path,
            'original_name' => $uploadedReport->original_name,
        ]);

    $mountedActionSchemaName = $component->instance()->getMountedActionSchemaName();
    $fileUpload = $component->instance()->{$mountedActionSchemaName}
        ->getFlatComponents(withHidden: true)['file_path'] ?? null;
    $uploadedFile = $fileUpload instanceof FileUpload
        ? collect($fileUpload->getUploadedFiles())->filter()->first()
        : null;

    expect($fileUpload)->toBeInstanceOf(FileUpload::class)
        ->and($uploadedFile)->toBeArray()
        ->and($uploadedFile['name'] ?? null)->toBe('rapor-lama.pdf');

    expect($component->instance()->getTableFilterState('training_period_id')['value'])->toBe($period->id);

    expect($component->instance()->getTable()->getFilter('squad_id')?->getOptions())
        ->toMatchArray([$squad->id => 'Tim Rapor Utama'])
        ->not->toHaveKey($otherSquad->id);
});

test('upload rapor dari roster menyimpan rapor pada periode yang sedang difilter', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2032-01-01',
        'end_date' => '2032-04-30',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2032-01-01',
        'ends_at' => '2032-04-30',
    ]);

    Storage::fake('s3');
    $file = UploadedFile::fake()->create('roster-upload.pdf', 10, 'application/pdf');

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $period->id],
        ])
        ->callTableAction('uploadReport', $student, [
            'file_path' => [$file],
        ])
        ->assertNotified('Rapor berhasil diunggah');

    $report = PlayerReport::query()
        ->where('student_id', $student->id)
        ->where('training_period_id', $period->id)
        ->first();

    expect($report)->toBeInstanceOf(PlayerReport::class)
        ->and($report?->file_path)->toStartWith('students/reports/')
        ->and($report?->original_name)->toBe('roster-upload.pdf');

    Storage::disk('s3')->assertExists($report->file_path);
});

test('upload rapor dari roster dapat mengganti rapor pada baris siswa yang sudah memiliki rapor', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2033-01-01',
        'end_date' => '2033-04-30',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2033-01-01',
        'ends_at' => '2033-04-30',
    ]);
    $report = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'training_period_id' => $period->id,
        'uploaded_by' => $this->admin->id,
        'file_path' => 'students/reports/old-report.pdf',
    ]);

    Storage::fake('s3');
    Storage::disk('s3')->put('students/reports/old-report.pdf', 'old report');
    $newFile = UploadedFile::fake()->create('new-report.pdf', 10, 'application/pdf');

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $period->id],
        ])
        ->callTableAction('uploadReport', $student, [
            'file_path' => [$newFile],
        ])
        ->assertNotified('Rapor berhasil diganti');

    $report->refresh();

    expect($report->file_path)->not->toBe('students/reports/old-report.pdf')
        ->and($report->file_path)->toStartWith('students/reports/')
        ->and($report->original_name)->toBe('new-report.pdf');

    Storage::disk('s3')->assertExists($report->file_path);
});

test('data rapor page uses the new spelling consistently', function (): void {
    $this->get('/app/player-reports')
        ->assertOk()
        ->assertSee('Daftar Rapor')
        ->assertSee('Export Excel')
        ->assertDontSee('Upload Rapor')
        ->assertDontSee('Raport');
});

test('data rapor dapat memfilter tim secara langsung, mendukung pencarian case-insensitive, dan memakai periode terbaru jika belum ada periode aktif', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Nonaktif Terbaru',
        'start_date' => '2037-01-01',
        'end_date' => '2037-04-30',
        'is_active' => false,
    ]);
    $firstAgeClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $secondAgeClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $firstSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $firstAgeClass->id,
        'name' => 'Tim Alpha Rapor',
    ]);
    $secondSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $secondAgeClass->id,
        'name' => 'Tim Beta Rapor',
    ]);
    $firstStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Budi Santoso']);
    $secondStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Citra Dewi']);

    foreach ([[$firstStudent, $firstSquad], [$secondStudent, $secondSquad]] as [$student, $squad]) {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'squad_id' => $squad->id,
            'starts_at' => '2037-01-01',
            'ends_at' => '2037-04-30',
        ]);
    }

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', $period->id)
        ->assertCanSeeTableRecords([$firstStudent, $secondStudent])
        ->filterTable('squad_id', $firstSquad->id)
        ->assertCanSeeTableRecords([$firstStudent])
        ->assertCanNotSeeTableRecords([$secondStudent])
        ->filterTable('squad_id', null)
        ->searchTable('budi')
        ->assertCanSeeTableRecords([$firstStudent])
        ->assertCanNotSeeTableRecords([$secondStudent]);
});

test('upload rapor langsung memperbarui status pada baris tabel tanpa reload halaman', function (): void {
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2038-01-01',
        'end_date' => '2038-04-30',
        'is_active' => true,
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rafi Pratama']);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2038-01-01',
        'ends_at' => '2038-04-30',
    ]);

    Storage::fake('s3');
    $file = UploadedFile::fake()->create('rapor-rafi.pdf', 10, 'application/pdf');

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $period->id],
        ])
        ->assertTableColumnStateSet('report_status', 'Belum diupload', $student)
        ->callTableAction('uploadReport', $student, [
            'file_path' => [$file],
        ])
        ->assertNotified('Rapor berhasil diunggah')
        ->assertTableColumnStateSet('report_status', 'Sudah diupload', $student)
        ->assertTableColumnStateSet('original_name', 'Lihat Rapor', $student);
});

test('periode aktif menampilkan siswa aktif dan anggota tim aktif meski baru masuk tim setelah akhir periode', function (): void {
    $activePeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode 1',
        'start_date' => '2026-01-01',
        'end_date' => '2026-04-30',
    ]);
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'U-15',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Garuda',
    ]);
    $teamStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Arden Odom',
        'player_status' => 'active',
    ]);
    $unassignedActiveStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Alya Draft',
        'player_status' => 'active',
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $teamStudent->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-12-03',
        'ends_at' => null,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', $activePeriod->id)
        ->assertCanSeeTableRecords([$teamStudent, $unassignedActiveStudent])
        ->assertTableColumnStateSet('student_squad', 'Tim Garuda', $teamStudent)
        ->assertTableColumnStateSet('student_age_class', 'U-15', $teamStudent)
        ->assertTableColumnStateSet('student_squad', '-', $unassignedActiveStudent)
        ->filterTable('squad_id', $squad->id)
        ->assertCanSeeTableRecords([$teamStudent])
        ->assertCanNotSeeTableRecords([$unassignedActiveStudent]);
});

test('filter periode mendukung semua periode dan pergantian ke periode nonaktif tanpa menghilangkan siswa aktif', function (): void {
    $periodOne = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode 1',
        'start_date' => '2026-01-01',
        'end_date' => '2026-04-30',
    ]);
    $periodTwo = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode 2',
        'start_date' => '2026-06-01',
        'end_date' => '2026-09-30',
        'is_active' => false,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Garuda Semua',
    ]);
    $periodOneStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Khusus Periode 1',
        'player_status' => 'active',
    ]);
    $periodTwoStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Khusus Periode 2',
        'player_status' => 'active',
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $periodOneStudent->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-12-03',
        'ends_at' => null,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $periodTwoStudent->id,
        'training_period_id' => $periodTwo->id,
        'uploaded_by' => $this->admin->id,
        'original_name' => 'rapor-periode-2.pdf',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', $periodOne->id)
        ->filterTable('training_period_id', $periodTwo->id)
        ->assertSet('tableFilters.training_period_id.value', $periodTwo->id)
        ->assertCanSeeTableRecords([$periodOneStudent, $periodTwoStudent])
        ->assertTableColumnStateSet('report_status', 'Belum diupload', $periodOneStudent)
        ->assertTableColumnStateSet('report_status', 'Sudah diupload', $periodTwoStudent)
        ->call('removeTableFilter', 'training_period_id')
        ->assertSet('tableFilters.training_period_id.value', null)
        ->assertCanSeeTableRecords([$periodOneStudent, $periodTwoStudent])
        ->assertTableColumnStateSet('report_status', 'Sudah diupload', $periodTwoStudent)
        ->assertTableColumnStateSet('report_status', 'Belum diupload', $periodOneStudent)
        ->filterTable('report_status', 'uploaded')
        ->assertCanSeeTableRecords([$periodTwoStudent])
        ->assertCanNotSeeTableRecords([$periodOneStudent])
        ->filterTable('report_status', 'missing')
        ->assertCanSeeTableRecords([$periodOneStudent])
        ->assertCanNotSeeTableRecords([$periodTwoStudent]);

    Livewire::actingAs($this->admin)
        ->test(PlayerReportSummaryStats::class, [
            'tableFilters' => [
                'training_period_id' => ['value' => null],
            ],
        ])
        ->assertSee('Roster semua periode')
        ->assertSee('Rapor yang sudah tersedia pada semua periode');
});

test('daftar rapor tetap menampilkan siswa aktif saat belum ada periode akademik di tenant', function (): void {
    TrainingPeriod::query()->where('tenant_id', $this->tenant->id)->delete();

    $activeStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Tanpa Periode',
        'player_status' => 'active',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertSet('tableFilters.training_period_id.value', null)
        ->assertCanSeeTableRecords([$activeStudent])
        ->assertTableActionHidden('uploadReport', $activeStudent);

    Livewire::actingAs($this->admin)
        ->test(PlayerReportSummaryStats::class)
        ->assertSee('Roster semua periode');
});
