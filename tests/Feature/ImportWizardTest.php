<?php

use App\Enums\ImportKind;
use App\Filament\App\Resources\Employees\Pages\ManageEmployees;
use App\Filament\App\Resources\Squads\Pages\ManageSquads;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Imports\ImportRunner;
use App\Jobs\RunImportJob;
use App\Models\AgeClass;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\NotificationService;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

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

/**
 * @param  array<int, array<int, mixed>>  $rows
 */
function importTestWorkbook(ImportKind $kind, array $rows, string $name = 'import.xlsx'): UploadedFile
{
    $export = new class($kind->templateKeys(), $rows) implements FromArray, WithHeadings
    {
        /** @param array<int, string> $headings */
        public function __construct(private readonly array $headings, private readonly array $rows) {}

        public function array(): array
        {
            return $this->rows;
        }

        public function headings(): array
        {
            return $this->headings;
        }
    };

    return UploadedFile::fake()->createWithContent($name, Excel::raw($export, ExcelFormat::XLSX));
}

/**
 * @return array<int, mixed>
 */
function importTestStudentRow(string $name, ?string $phone, ?string $nik = null, string $birthDate = '2014-03-09'): array
{
    return [
        $name,
        ExcelDate::PHPToExcel(new DateTimeImmutable($birthDate)),
        'Bandung',
        'Islam',
        $nik,
        sprintf('%010d', crc32($name)),
        'SMP Negeri 1 Bandung',
        'Perempuan',
        'Jl. Lapangan',
        $phone,
        null,
        'Diajukan',
        'Menunggu',
        null,
    ];
}

test('student wizard previews valid and invalid rows and enables import when at least one row is valid', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Dina Valid', '081234567801'),
        importTestStudentRow('Dina Invalid', null),
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents');

    expect($component->instance()->getMountedAction()->isWizard())->toBeTrue()
        ->and($component->instance()->getMountedAction()->getModalSubmitAction()->isDisabled())->toBeTrue();

    $component->set('mountedActions.0.data.file', $file);

    $preview = $component->instance()->importPreview;
    $html = view('filament.app.imports.preview', [
        'preview' => $preview,
        'previewError' => null,
        'columns' => [['label' => 'Nama', 'key' => 'name', 'strong' => true]],
        'unit' => 'siswa',
        'hint' => '',
        'readyLabel' => 'Siap diimpor',
        'reportUrl' => route('imports.error-report', ['token' => $component->instance()->importErrorReportToken]),
        'displayLimit' => 100,
    ])->render();

    expect($preview['valid_count'])->toBe(1)
        ->and($preview['invalid_count'])->toBe(1)
        ->and($preview['can_import'])->toBeTrue()
        ->and($preview['is_valid'])->toBeFalse()
        ->and($preview['rows'][0]['password'])->toBe('090314')
        ->and($component->instance()->importErrorReportToken)->not->toBeNull()
        ->and($component->instance()->getMountedAction()->getModalSubmitAction()->isDisabled())->toBeFalse()
        ->and($html)->toContain('Data sesuai')
        ->toContain('Data perlu diperbaiki')
        ->toContain('Dina Valid')
        ->toContain('Dina Invalid')
        ->toContain('Nomor telepon siswa wajib diisi.')
        ->toContain('Unduh baris bermasalah');
});

test('student wizard imports only valid rows and reports the skipped ones', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Dina Valid', '081234567801'),
        importTestStudentRow('Dina Invalid', null),
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents')
        ->set('mountedActions.0.data.file', $file)
        ->callMountedAction()
        ->assertNotified('Import siswa selesai sebagian');

    $imported = Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Dina Valid')->firstOrFail();

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Dina Invalid')->exists())->toBeFalse()
        ->and($imported->registration_status)->toBe('accepted')
        ->and($imported->player_status)->toBe('active')
        ->and($imported->user)->not->toBeNull()
        ->and($component->instance()->importPreview)->toBe([]);
});

test('student wizard blocks the import when no row is valid', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Tanpa Telepon', null),
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents')
        ->set('mountedActions.0.data.file', $file);

    expect($component->instance()->canImportPreview())->toBeFalse()
        ->and($component->instance()->importPreview['invalid_count'])->toBe(1)
        ->and($component->instance()->getMountedAction()->getModalSubmitAction()->isDisabled())->toBeTrue();

    $component->callMountedAction()->assertNotified('Import siswa belum dapat dijalankan');

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Tanpa Telepon')->exists())->toBeFalse();
});

test('error report contains only the skipped rows with their reasons and can be re-imported', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Dina Valid', '081234567801'),
        importTestStudentRow('Dina Invalid', null, '3201010101010007'),
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents')
        ->set('mountedActions.0.data.file', $file);

    $response = $this->actingAs($this->admin)
        ->get(route('imports.error-report', ['token' => $component->instance()->importErrorReportToken]))
        ->assertSuccessful();

    $reader = new class implements ToCollection, WithHeadingRow
    {
        public function collection(Collection $rows): void {}
    };
    $rows = Excel::toCollection($reader, $response->baseResponse->getFile()->getPathname())->first();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['nama_lengkap'])->toBe('Dina Invalid')
        ->and($rows[0]['nik'])->toBe('3201010101010007')
        ->and($rows[0]['baris_asal'])->toBe('3')
        ->and($rows[0]['keterangan_error'])->toContain('Nomor telepon siswa wajib diisi.');
});

test('error report is private to the user who generated it', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [importTestStudentRow('Dina Invalid', null)]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents')
        ->set('mountedActions.0.data.file', $file);
    $token = $component->instance()->importErrorReportToken;
    $otherAdmin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherAdmin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));

    $this->actingAs($otherAdmin)->get(route('imports.error-report', ['token' => $token]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('imports.error-report', ['token' => 'tidak-ada']))->assertNotFound();
});

test('rows that fail while being written are skipped without cancelling the other rows', function (): void {
    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Dina Aman', '081234567801'),
        importTestStudentRow('Dina Bentrok', '081234567802', '3201010101010009'),
    ]);
    $runner = app(ImportRunner::class);
    $inspection = $runner->inspect(ImportKind::Student, $this->admin, $file);

    Student::factory()->create(['tenant_id' => $this->tenant->id, 'nik' => '3201010101010009']);

    $outcome = $runner->importInspection(ImportKind::Student, $this->admin, $inspection);

    expect($inspection->validCount())->toBe(2)
        ->and($outcome->imported)->toBe(1)
        ->and($outcome->writeFailures)->toHaveCount(1)
        ->and($outcome->writeFailures[0]['message'])->toBe('NIK sudah digunakan oleh siswa lain.')
        ->and($outcome->reportToken)->not->toBeNull()
        ->and(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Dina Aman')->exists())->toBeTrue()
        ->and(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Dina Bentrok')->exists())->toBeFalse();
});

test('files above the row limit are rejected with a clear message', function (): void {
    config(['imports.max_rows' => 1]);

    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Siswa Satu', '081234567801'),
        importTestStudentRow('Siswa Dua', '081234567802'),
    ]);

    $preview = ImportKind::Student->previewer()->preview($this->admin, $file);

    expect($preview['can_import'])->toBeFalse()
        ->and($preview['rows'])->toBe([])
        ->and($preview['errors'][0])->toContain('Maksimal 1 baris per import');
});

test('large imports run in the background and notify the user with the result', function (): void {
    Storage::fake('local');
    Queue::fake();
    config(['imports.queue_threshold' => 1]);

    $file = importTestWorkbook(ImportKind::Student, [
        importTestStudentRow('Siswa Antrean Satu', '081234567801'),
        importTestStudentRow('Siswa Antrean Dua', '081234567802'),
        importTestStudentRow('Siswa Antrean Rusak', null),
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->mountAction('importStudents')
        ->set('mountedActions.0.data.file', $file)
        ->callMountedAction()
        ->assertNotified('Import siswa diproses di latar belakang');

    Queue::assertPushed(RunImportJob::class);

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'like', 'Siswa Antrean%')->count())->toBe(0);

    $job = Queue::pushed(RunImportJob::class)->first();
    Storage::disk('local')->assertExists($job->storedPath);

    $job->handle(app(ImportRunner::class), app(NotificationService::class));

    $notification = Notification::query()->where('user_id', $this->admin->id)->where('type', 'import_completed')->firstOrFail();

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'like', 'Siswa Antrean%')->count())->toBe(2)
        ->and($notification->data['imported'])->toBe(2)
        ->and($notification->data['skipped'])->toBe(1)
        ->and($notification->data['report_url'])->not->toBeNull();

    Storage::disk('local')->assertMissing($job->storedPath);
});

test('a failed background import cleans up its file and notifies the user', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('temp-imports/gagal.xlsx', 'bukan excel');

    $job = new RunImportJob(ImportKind::Student, (string) $this->admin->id, 'temp-imports/gagal.xlsx');
    $job->failed(new RuntimeException('boom'));

    Storage::disk('local')->assertMissing('temp-imports/gagal.xlsx');

    expect(Notification::query()->where('user_id', $this->admin->id)->where('type', 'import_failed')->exists())->toBeTrue();
});

test('employee wizard imports valid officials and skips the invalid ones', function (): void {
    $employeeRow = fn (string $name, string $email, ?string $password): array => [
        $name, null, null, null, null, null, null, 'Admin Operasional', null, 'Jl. SSB', '1990-04-15', 'Jakarta',
        'Perempuan', 'Islam', '2026-09-01', 'Aktif', $email, $password,
    ];
    $file = importTestWorkbook(ImportKind::Employee, [
        $employeeRow('Dewi Valid', 'dewi.valid@example.com', 'password123'),
        $employeeRow('Dewi Tanpa Password', 'dewi.invalid@example.com', null),
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployees::class)
        ->mountAction('importEmployees')
        ->set('mountedActions.0.data.file', $file);

    expect($component->instance()->importPreview['valid_count'])->toBe(1)
        ->and($component->instance()->importPreview['invalid_count'])->toBe(1)
        ->and($component->instance()->canImportPreview())->toBeTrue();

    $component->callMountedAction()->assertNotified('Import Official selesai sebagian');

    expect(Employee::query()->where('tenant_id', $this->tenant->id)->where('full_name', 'Dewi Valid')->exists())->toBeTrue()
        ->and(Employee::query()->where('tenant_id', $this->tenant->id)->where('full_name', 'Dewi Tanpa Password')->exists())->toBeFalse();
});

test('team wizard assigns valid students and skips rows with an unknown team', function (): void {
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_wizard', 'name' => 'Under 12']);
    $team = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'code' => 'tim_wizard']);
    $birthDate = now()->subYears(12)->subDay()->toDateString();
    $validStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => $birthDate]);
    $orphanStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => $birthDate]);
    $file = importTestWorkbook(ImportKind::GlobalSquadStudent, [
        ['tim_wizard', $validStudent->student_code, '2026-09-03', null],
        ['tim_tidak_ada', $orphanStudent->student_code, '2026-09-03', null],
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->mountAction('importStudentsGlobally')
        ->set('mountedActions.0.data.file', $file);

    expect($component->instance()->importPreview['valid_count'])->toBe(1)
        ->and($component->instance()->importPreview['invalid_count'])->toBe(1)
        ->and($component->instance()->importPreview['rows'][1]['errors'][0])->toContain("Kode Tim 'tim_tidak_ada' tidak ditemukan");

    $component->callMountedAction()->assertNotified('Import siswa ke Tim selesai sebagian');

    expect($team->memberships()->where('status', 'active')->where('student_id', $validStudent->id)->exists())->toBeTrue()
        ->and($orphanStudent->squadMemberships()->exists())->toBeFalse();
});

test('team wizard does not let one student appear twice and keeps the first valid row', function (): void {
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_dup', 'name' => 'Under 12']);
    $team = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'code' => 'tim_dup']);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => now()->subYears(12)->subDay()->toDateString()]);
    $file = importTestWorkbook(ImportKind::GlobalSquadStudent, [
        ['tim_dup', $student->student_code, '2026-09-03', 'pertama'],
        ['tim_dup', $student->student_code, '2026-09-03', 'kedua'],
    ]);

    $preview = ImportKind::GlobalSquadStudent->previewer()->preview($this->admin, $file);

    expect($preview['valid_count'])->toBe(1)
        ->and($preview['rows'][0]['is_valid'])->toBeTrue()
        ->and($preview['rows'][1]['errors'])->toContain('Siswa yang sama hanya boleh tercantum satu kali dalam satu file import.');

    ImportKind::GlobalSquadStudent->importer($this->admin)->importPreparedRows(
        ImportKind::GlobalSquadStudent->previewer()->inspect($this->admin, $file)->validRows,
    );

    expect($team->memberships()->where('status', 'active')->count())->toBe(1);
});

test('import kinds expose template columns without the required marker', function (): void {
    expect(ImportKind::Student->templateKeys())->toContain('nama_lengkap', 'tanggal_lahir', 'nis_nisn', 'sekolah_asal', 'no_telp')
        ->and(ImportKind::Employee->templateKeys())->toContain('peran', 'email_akun', 'password_akun')
        ->and(ImportKind::GlobalSquadStudent->templateKeys())->toBe(['kode_tim', 'kode_siswa', 'tanggal_mulai', 'catatan']);
});
