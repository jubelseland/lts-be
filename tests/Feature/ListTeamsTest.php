<?php

use App\Exceptions\ApiException;
use App\Exports\SquadsStudentExport;
use App\Exports\SquadStudentExport;
use App\Exports\SquadStudentImportTemplateExport;
use App\Exports\SquadStudentImportTemplateSheet;
use App\Filament\App\Resources\Squads\Pages\ManageSquads;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Widgets\TeamSummaryStats;
use App\Imports\SquadStudentImport;
use App\Models\AgeClass;
use App\Models\Role;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\SquadMembershipService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\DatabaseManager;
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
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('data tim page is available from the sidebar route', function (): void {
    $this->get('/app/squads')
        ->assertOk()
        ->assertSee('Data Tim')
        ->assertSee('Import Siswa ke Tim')
        ->assertSee('Export Tim')
        ->assertSee('Buat Data Tim');
});

test('data tim loads deletion counters before evaluating row state', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia Eager Loading',
        'age' => 13,
        'code' => 'u_13_eager_loading',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);

    $record = SquadResource::getEloquentQuery()
        ->whereKey($squad->getKey())
        ->firstOrFail();

    expect($record->relationLoaded('ageClass'))->toBeTrue()
        ->and(array_key_exists('memberships_count', $record->getAttributes()))->toBeTrue()
        ->and(array_key_exists('schedule_templates_count', $record->getAttributes()))->toBeTrue()
        ->and(array_key_exists('player_achievements_count', $record->getAttributes()))->toBeTrue();

    /** @var DatabaseManager $database */
    $database = app('db');
    $database->enableQueryLog();
    $database->flushQueryLog();

    try {
        expect($record->hasRelatedRecords())->toBeFalse()
            ->and($database->getQueryLog())->toBeEmpty();
    } finally {
        $database->disableQueryLog();
    }
});

test('data tim table shows the active progression destination with its age class', function (): void {
    $fromAge = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia 12',
        'age' => 12,
        'code' => 'u_12_progression_table',
    ]);
    $toAge = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia 13',
        'age' => 13,
        'code' => 'u_13_progression_table',
    ]);
    $fromSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim U12 Utama',
        'code' => 'tim_u12_utama_table',
        'age_class_id' => $fromAge->id,
    ]);
    $toSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim U13 Utama',
        'code' => 'tim_u13_utama_table',
        'age_class_id' => $toAge->id,
    ]);
    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);
    $withoutRule = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Tanpa Jalur',
        'code' => 'tim_tanpa_jalur_table',
        'age_class_id' => $fromAge->id,
    ]);

    $records = SquadResource::getEloquentQuery()
        ->whereKey([$fromSquad->id, $withoutRule->id])
        ->get()
        ->keyBy('id');

    expect($records->get($fromSquad->id)->relationLoaded('progressionRulesFrom'))->toBeTrue()
        ->and($records->get($fromSquad->id)->progressionRulesFrom->first()->toSquad->relationLoaded('ageClass'))->toBeTrue()
        ->and(SquadResource::teamNameLabel($records->get($fromSquad->id)))->toBe('Tim U12 Utama - U-12')
        ->and(SquadResource::transferDestinationLabel($records->get($fromSquad->id)))->toBe('Tim U13 Utama - U-13')
        ->and(SquadResource::transferDestinationLabel($records->get($withoutRule->id)))->toBe('Masih belum ada');
});

test('data tim summary combines team counts without changing their meaning', function (): void {
    $activeSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    Squad::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
    Squad::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $activeSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $method = new ReflectionMethod(TeamSummaryStats::class, 'getViewData');
    $summary = $method->invoke(new TeamSummaryStats);
    $cards = collect($summary['cards'])->keyBy('label');

    expect($cards->get('Tim aktif')['value'])->toBe('2')
        ->and($cards->get('Siswa dalam tim')['value'])->toBe('1')
        ->and($cards->get('Tim nonaktif')['value'])->toBe('1')
        ->and($cards->get('Tim tanpa siswa')['value'])->toBe('1');
});

test('manajemen tim places export and import actions in the page header', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->assertActionExists('exportTeams')
        ->assertActionExists('importStudentsGlobally')
        ->assertActionExists('create')
        ->assertTableHeaderActionsExistInOrder([]);

    expect($component->instance()->getTable()->getColumn('code'))
        ->not->toBeNull()
        ->and($component->instance()->getTable()->getColumn('name'))
        ->not->toBeNull()
        ->and($component->instance()->getTable()->getColumn('transfer_arrow')?->getLabel())
        ->toBe('')
        ->and($component->instance()->getTable()->getColumn('transfer_arrow'))
        ->not->toBeNull()
        ->and($component->instance()->getTable()->getColumn('transfer_to'))
        ->not->toBeNull()
        ->and($component->instance()->getTable()->getColumn('active_members_count'))
        ->not->toBeNull();
});

test('selected team export options include the team age class', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia 13',
        'age' => 13,
        'code' => 'u_13_export_label',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Utama U13',
        'age_class_id' => $ageClass->id,
    ]);

    $label = ManageSquads::exportSquadOptions()[$squad->id] ?? null;

    expect($label)
        ->toContain('Tim Utama U13')
        ->toContain('Kelompok Usia 13')
        ->toContain('U-13');
});

test('data tim groups records by age class', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)
        ->test(ManageSquads::class);
    $table = $component->instance()->getTable();

    expect($table->getDefaultGroup()?->getId())
        ->toBe('ageClass.age')
        ->and($table->getGroup('ageClass.age')?->getLabel())
        ->toBe('Usia')
        ->and($table->areGroupingSettingsHidden())
        ->toBeTrue();
});

test('data tim table can filter teams with active students', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_membership_filter',
        'name' => 'Under 12 Membership Filter',
    ]);
    $teamWithStudents = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Dengan Siswa',
    ]);
    $teamWithoutStudents = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Tanpa Siswa',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $teamWithStudents->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->assertTableFilterExists('age_class_id')
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('student_membership')
        ->set('tableFilters', ['student_membership' => ['value' => 'with_active_students']])
        ->assertCanSeeTableRecords([$teamWithStudents])
        ->assertCanNotSeeTableRecords([$teamWithoutStudents]);
});

test('data tim export ignores table filters and names sheets by team and age class', function (): void {
    $u12 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 12,
        'code' => 'u_12_export_all',
        'name' => 'Usia 12',
    ]);
    $u14 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age' => 14,
        'code' => 'u_14_export_all',
        'name' => 'Usia 14',
    ]);
    $teamWithStudents = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $u12->id,
        'name' => 'Tim Aktif',
        'is_active' => true,
    ]);
    $teamWithoutStudents = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $u12->id,
        'name' => 'Tim Kosong',
        'is_active' => true,
    ]);
    $duplicateNamedTeam = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $u12->id,
        'name' => 'Tim Aktif',
        'is_active' => true,
    ]);
    $inactiveTeam = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $u14->id,
        'name' => 'Tim Nonaktif',
        'is_active' => false,
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $teamWithStudents->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $otherTenant = Tenant::factory()->create();
    $otherAgeClass = AgeClass::factory()->create(['tenant_id' => $otherTenant->id, 'code' => 'foreign_u12_export']);
    Squad::factory()->create([
        'tenant_id' => $otherTenant->id,
        'age_class_id' => $otherAgeClass->id,
        'name' => 'Tim Tenant Lain',
    ]);

    Excel::fake();

    $this->get(route('teams.students.export-all', [
        'filters' => [
            'age_class_id' => ['value' => $u12->id],
            'is_active' => ['value' => '1'],
            'student_membership' => ['value' => 'with_active_students'],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('siswa-semua-tim.xlsx', function (SquadsStudentExport $export) use ($teamWithStudents, $teamWithoutStudents, $duplicateNamedTeam, $inactiveTeam): bool {
        $sheets = $export->sheets();

        $titles = array_map(fn (SquadStudentExport $sheet): string => $sheet->title(), $sheets);

        return count($sheets) === 4
            && in_array($teamWithStudents->name . ' - Usia 12 (U-12)', $titles, true)
            && in_array($duplicateNamedTeam->name . ' - Usia 12 (U-12) (2)', $titles, true)
            && in_array($teamWithoutStudents->name . ' - Usia 12 (U-12)', $titles, true)
            && in_array($inactiveTeam->name . ' - Usia 14 (U-14)', $titles, true)
            && ! str_contains(implode(' ', $titles), 'Tim Tenant Lain');
    });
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

test('data tim supports bulk status changes and skips related teams during deletion', function (): void {
    $squads = Squad::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->assertTableBulkActionExists('activateSquads')
        ->assertTableBulkActionExists('deactivateSquads')
        ->assertTableBulkActionExists('deleteSquads')
        ->callTableBulkAction('deactivateSquads', $squads)
        ->assertNotified();

    expect(Squad::query()->whereKey($squads->pluck('id'))->pluck('is_active')->unique()->all())
        ->toEqual([false]);

    $blocked = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $free = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    TrainingScheduleTemplate::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $blocked->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageSquads::class)
        ->callTableBulkAction('deleteSquads', collect([$blocked, $free]))
        ->assertNotified('Menghapus 1 dari 2 Tim');

    expect(Squad::query()->whereKey($blocked->id)->exists())->toBeTrue()
        ->and(Squad::query()->whereKey($free->id)->exists())->toBeFalse();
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
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
    ]);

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
    $studentExport = new SquadStudentExport($this->admin, $squad);

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain('nisn_siswa *', 'nama_lengkap_siswa *')
        ->and($sheets[1]->array())->toHaveCount(3)
        ->and(array_slice($studentExport->headings(), 0, 1))->toBe(['Kode siswa'])
        ->and($studentExport->headings())->toContain('Nama siswa', 'NISN')
        ->and($studentExport->collection()->first()[0])->toBe($student->student_code)
        ->and((new SquadsStudentExport($this->admin, collect([$squad])))->sheets())->toHaveCount(1);
});
