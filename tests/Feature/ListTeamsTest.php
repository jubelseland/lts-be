<?php

use App\Exceptions\ApiException;
use App\Exports\SquadsStudentExport;
use App\Exports\SquadStudentExport;
use App\Exports\SquadStudentImportTemplateExport;
use App\Exports\SquadStudentImportTemplateSheet;
use App\Filament\App\Resources\Squads\Pages\ManageSquads;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Imports\SquadStudentImport;
use App\Models\AgeClass;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\SquadMembershipService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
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
});

test('list tim page is available from the sidebar route', function (): void {
    $this->get('/app/list-teams')
        ->assertOk()
        ->assertSee('Manajemen Tim')
        ->assertSee('Import Siswa ke Tim')
        ->assertSee('Export Tim')
        ->assertDontSee('Export Siswa')
        ->assertDontSee('Assign Siswa');
});

test('list tim links to a detail page that shows its student list', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_detail',
        'name' => 'Under 12 Detail',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Detail Tim']);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $this->get('/app/squads/' . $squad->id)
        ->assertOk()
        ->assertSee('Siswa Detail Tim')
        ->assertSee('Tambah Siswa')
        ->assertSee('Siswa')
        ->assertSee('Pelatih')
        ->assertSee('Jalur Kenaikan');
});

test('data tim and manajemen tim have separate detail pages', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->get('/app/squads/' . $squad->id)
        ->assertOk()
        ->assertSee($squad->name);

    $this->get('/app/squads/' . $squad->id . '/management')
        ->assertOk()
        ->assertSee('Detail Manajemen Tim');
});

test('team with schedule data cannot be deleted and can be deactivated instead', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
    ]);

    expect($squad->hasRelatedRecords())->toBeTrue()
        ->and($squad->hasScheduleRecords())->toBeTrue()
        ->and($squad->deletionRestrictionMessage())
        ->toBe('Ada data jadwal, tim tidak dapat dihapus. Nonaktifkan tim.')
        ->and(SquadResource::canDelete($squad))->toBeFalse()
        ->and(fn (): ?bool => $squad->delete())
        ->toThrow(LogicException::class);

    $squad->update(['is_active' => false]);

    expect($squad->fresh()->is_active)->toBeFalse();
});

test('team table shows why a related team cannot be deleted', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->assertTableColumnStateSet('deletion_status', 'Ada data jadwal', $squad)
        ->assertTableActionVisible('delete', $squad)
        ->assertTableActionDisabled('delete', $squad)
        ->assertTableActionVisible('deactivate', $squad)
        ->callAction(TestAction::make('deactivate')->table($squad))
        ->assertNotified();

    expect($squad->fresh()->is_active)->toBeFalse();
});

test('list tim assigns one or many students whose age matches the team', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12',
        'name' => 'Under 12',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Utama',
        'code' => 'tim_utama',
    ]);
    $students = Student::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);

    $count = app(SquadMembershipService::class)->assignMany(
        $this->admin,
        $squad,
        $students->pluck('id')->all(),
        ['starts_at' => now()->toDateString()],
    );

    expect($count)->toBe(2)
        ->and($squad->memberships()->where('status', 'active')->count())->toBe(2);
});

test('list tim rejects students outside the team age group', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12',
        'name' => 'Under 12',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => Carbon::now()->subYears(15)->subDay()->toDateString(),
    ]);

    expect(fn (): int => app(SquadMembershipService::class)->assignMany(
        $this->admin,
        $squad,
        [(string) $student->id],
        ['starts_at' => now()->toDateString()],
    ))->toThrow(ApiException::class, 'usia salah satu siswa');
});

test('list tim rejects assigning a student who already has an active team', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
    ]);
    $firstSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    $secondSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);

    app(SquadMembershipService::class)->assign($this->admin, $student, $firstSquad, [
        'starts_at' => now()->toDateString(),
    ]);

    expect(fn (): mixed => app(SquadMembershipService::class)->assign($this->admin, $student, $secondSquad, [
        'starts_at' => now()->toDateString(),
    ]))->toThrow(ApiException::class, 'sudah memiliki tim aktif');
});

test('list tim imports matching students from the first excel sheet only', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_import',
        'name' => 'Under 12 Import',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $students = collect([
        Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa NISN', 'nisn' => '9000000001', 'birth_date' => now()->subYears(12)->subDay()->toDateString()]),
        Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa NIK', 'nik' => '3201010101010001', 'birth_date' => now()->subYears(12)->subDay()->toDateString()]),
        Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Nama', 'birth_date' => now()->subYears(12)->subDay()->toDateString()]),
    ]);
    $export = new class($students) implements FromArray, WithHeadings
    {
        public function __construct(private readonly Collection $students) {}

        public function array(): array
        {
            return [
                [$this->students[0]->nisn, null, null, '2026-09-03', 'Import dengan NISN'],
                [null, $this->students[1]->nik, null, null, 'Import dengan NIK'],
                [null, null, $this->students[2]->name, null, 'Import dengan nama'],
                [null, null, null, null, null],
            ];
        }

        public function headings(): array
        {
            return (new SquadStudentImportTemplateSheet)->headings();
        }
    };
    $file = UploadedFile::fake()->createWithContent('siswa-tim.xlsx', Excel::raw($export, ExcelFormat::XLSX));
    $import = new SquadStudentImport($this->admin, $squad);

    Excel::import($import, $file);

    expect($import->importedRows())->toBe(3)
        ->and($squad->memberships()->where('status', 'active')->count())->toBe(3);
});

test('manajemen tim provides import templates and all or selected team exports', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_template',
        'name' => 'Under 12 Template',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);

    $this->get(route('teams.students.import-template', ['squad' => $squad]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('teams.students.export', ['squad' => $squad]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('teams.students.export-all'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('teams.students.export-all', ['squads' => [$squad->id]]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $sheets = (new SquadStudentImportTemplateExport($squad))->sheets();

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain('nisn_siswa *', 'nama_lengkap_siswa *')
        ->and($sheets[1]->array())->toHaveCount(3)
        ->and((new SquadStudentExport($this->admin, $squad))->headings())->toContain('Nama siswa', 'NISN')
        ->and((new SquadsStudentExport($this->admin, collect([$squad])))->sheets())->toHaveCount(1);
});
