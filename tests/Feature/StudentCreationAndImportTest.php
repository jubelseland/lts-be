<?php

use App\Actions\Student\CreateStudentWithAccount;
use App\Exports\StudentExport;
use App\Exports\StudentImportExampleSheet;
use App\Exports\StudentImportTemplateExport;
use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Imports\StudentImport;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications as NotificationsComponent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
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
});

test('creating a student can create a siswa account and assign its role', function (): void {
    $student = app(CreateStudentWithAccount::class)($this->admin, [
        'name' => 'Admin Finance Junior',
        'birth_date' => '2012-05-20',
        'gender' => 'male',
        'account_mode' => 'create',
        'account_email' => ' Junior@Example.COM ',
        'account_password' => 'password123',
    ]);

    $account = $student->user;

    expect($account)->toBeInstanceOf(User::class)
        ->and($account->username)->toMatch('/^admin_junior\d{5}$/')
        ->and($account->email)->toBe('junior@example.com')
        ->and($account->hasRole('siswa'))->toBeTrue()
        ->and(Hash::check('password123', $account->password))->toBeTrue();
});

test('creating a student can generate an account without email or password', function (): void {
    $student = app(CreateStudentWithAccount::class)($this->admin, [
        'name' => 'Siswa Otomatis',
        'birth_date' => '2012-05-20',
        'account_mode' => 'create',
    ]);

    expect($student->user)->not->toBeNull()
        ->and($student->user->username)->toMatch('/^siswa_otomatis\d{5}$/')
        ->and($student->user->email)->toBeNull()
        ->and(Hash::check('200512', $student->user->password))->toBeTrue();
});

test('creating a student can link an existing available siswa account', function (): void {
    $account = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $userCount = User::query()->count();

    $student = app(CreateStudentWithAccount::class)($this->admin, [
        'name' => 'Siswa Terhubung',
        'birth_date' => '2011-02-10',
        'account_mode' => 'assign',
        'user_id' => $account->id,
    ]);

    expect($student->user_id)->toBe($account->id)
        ->and($account->fresh()->hasRole('siswa'))->toBeTrue()
        ->and(User::query()->count())->toBe($userCount);
});

test('student list supports bulk player status and safe deletion actions', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->assertTableBulkActionExists('activateStudents')
        ->assertTableBulkActionExists('deactivateStudents')
        ->assertTableBulkActionExists('alumniStudents')
        ->assertTableBulkActionExists('deleteStudents');

    $pending = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'pending',
    ]);
    $active = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'active',
    ]);
    $inactive = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'inactive',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('activateStudents', collect([$pending]))
        ->assertNotified('Mengaktifkan 1 dari 1 siswa');

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('deactivateStudents', collect([$active]))
        ->assertNotified('Menonaktifkan 1 dari 1 siswa');

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('alumniStudents', collect([$inactive]))
        ->assertNotified('Menetapkan alumni untuk 1 dari 1 siswa');

    $currentUserStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
    ]);
    $freeStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('deleteStudents', collect([$currentUserStudent, $freeStudent]))
        ->assertNotified('Menghapus 1 dari 2 siswa');

    expect(Student::query()->whereKey($currentUserStudent->id)->exists())->toBeTrue()
        ->and(Student::query()->whereKey($freeStudent->id)->exists())->toBeFalse()
        ->and($pending->refresh()->player_status)->toBe('active')
        ->and($active->refresh()->player_status)->toBe('inactive')
        ->and($inactive->refresh()->player_status)->toBe('alumni');
});

test('student creation reports duplicate NIK and NISN on their corresponding fields', function (): void {
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nik' => '3201010101010001',
        'nisn' => '0098765432',
    ]);

    $exception = null;

    try {
        app(CreateStudentWithAccount::class)($this->admin, [
            'name' => 'Siswa Duplikat',
            'birth_date' => '2012-05-20',
            'nik' => '3201010101010001',
            'nisn' => '0098765432',
            'account_mode' => 'none',
        ]);
    } catch (ValidationException $validationException) {
        $exception = $validationException;
    }

    expect($exception)->toBeInstanceOf(ValidationException::class)
        ->and($exception->errors())->toMatchArray([
            'nik' => ['NIK sudah digunakan oleh siswa lain.'],
            'nisn' => ['NIS/NISN sudah digunakan oleh siswa lain.'],
        ]);
});

test('student import reports duplicate and required fields with clear messages', function (): void {
    $existingStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nik' => '3201010101010002',
        'nisn' => '0098765433',
    ]);
    $existingUser = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'duplicate.student@example.com',
    ]);
    $existingStudent->update(['user_id' => $existingUser->id]);

    $export = new class implements FromArray, WithHeadings
    {
        public function array(): array
        {
            return [[
                null,
                null,
                null,
                null,
                '3201010101010002',
                '0098765433',
                null,
                'Laki-laki',
                null,
                null,
                null,
                'Diajukan',
                'Menunggu',
                'duplicate.student@example.com',
            ], [
                'Siswa Tanpa NIS',
                '2012-01-01',
                null,
                null,
                null,
                null,
                'SMP Negeri 2 Bangkalan',
                'Perempuan',
                null,
                '081299990000',
                null,
                null,
                null,
                null,
            ]];
        }

        public function headings(): array
        {
            return (new StudentImportTemplateExport)->sheets()[0]->headings();
        }
    };

    $file = UploadedFile::fake()->createWithContent(
        'invalid-students.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    );

    $exception = null;

    try {
        Excel::import(new StudentImport($this->admin), $file);
    } catch (ExcelValidationException $validationException) {
        $exception = $validationException;
    }

    $messages = collect($exception?->failures() ?? [])
        ->flatMap(fn ($failure): array => $failure->errors())
        ->all();

    expect($exception)->toBeInstanceOf(ExcelValidationException::class)
        ->and($messages)->toContain(
            'Nama lengkap siswa wajib diisi.',
            'Tanggal lahir siswa wajib diisi.',
            'NIK sudah digunakan oleh siswa lain.',
            'NIS/NISN sudah digunakan oleh siswa lain.',
            'Nama sekolah asal siswa wajib diisi.',
            'NIS/NISN siswa wajib diisi.',
            'Email akun siswa sudah digunakan.',
        );
});

test('student creation is available as a full page with both account options', function (): void {
    $response = $this->get('/app/students/create');

    $response->assertOk()
        ->assertSee('Tambah Siswa')
        ->assertSee('Pilihan akun')
        ->assertSee('Simpan tanpa akun pengguna')
        ->assertSee('Hubungkan akun siswa yang sudah ada')
        ->assertSee('Buat akun pengguna baru');
});

test('student edit is available with the same account options as create', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    $response = $this->get('/app/students/' . $student->getKey() . '/edit');

    $response->assertOk()
        ->assertSee('Pilihan akun')
        ->assertSee('Simpan tanpa akun pengguna')
        ->assertSee('Hubungkan akun siswa yang sudah ada')
        ->assertSee('Buat akun pengguna baru');
});

test('activating an accepted student shows the username and birth date password', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $account = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'username' => '021226ABC123',
        'password' => '021226',
        'is_active' => false,
    ]);
    $account->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'siswa')
        ->value('id'));
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
        'birth_date' => '2026-12-02',
        'registration_status' => 'accepted',
        'player_status' => 'pending',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->id])
        ->assertSee('021226ABC123')
        ->assertSee('021226 (tanggal lahir, format DDMMYY)')
        ->assertSee('Menunggu aktivasi pemain');

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableAction('activate', $student)
        ->assertNotified('Pemain diaktifkan');

    expect($account->fresh()->is_active)->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->id])
        ->assertSee('Aktif');
});

test('student list bulk registration actions follow the registration steps', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $submitted = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);
    $underReview = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'under_review',
        'player_status' => 'pending',
    ]);
    $accepted = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'accepted',
        'player_status' => 'pending',
    ]);

    $list = Livewire::actingAs($this->admin)->test(ManageStudents::class);
    $html = $list->html();

    $keysFor = function (string $label) use ($html): string {
        preg_match('/x-show="([^"]*)"[^>]*>\s*(?:<[^>]+>\s*)*' . preg_quote($label, '/') . '/s', $html, $matches);

        return $matches[1] ?? '';
    };

    expect($keysFor('Review pendaftaran terpilih'))->toContain((string) $submitted->getKey())
        ->not->toContain((string) $underReview->getKey())
        ->and($keysFor('Terima pendaftaran terpilih'))->toContain((string) $underReview->getKey())
        ->not->toContain((string) $accepted->getKey())
        ->and($keysFor('Aktifkan pemain terpilih'))->toContain((string) $accepted->getKey())
        ->not->toContain((string) $submitted->getKey());

    $list
        ->assertTableBulkActionExists('reviewRegistrations')
        ->assertTableBulkActionExists('acceptRegistrations')
        ->assertTableBulkActionExists('rejectRegistrations')
        ->callTableBulkAction('reviewRegistrations', collect([$submitted, $underReview, $accepted]))
        ->assertNotified('Mereview 1 dari 3 siswa');

    expect($submitted->refresh()->registration_status)->toBe('under_review');

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('acceptRegistrations', collect([$submitted, $underReview, $accepted]))
        ->assertNotified('Menerima 2 dari 3 siswa');

    expect($submitted->refresh()->registration_status)->toBe('accepted')
        ->and($underReview->refresh()->registration_status)->toBe('accepted');

    $toReject = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('rejectRegistrations', collect([$toReject, $accepted]))
        ->assertNotified('Menolak 1 dari 2 siswa');

    expect($toReject->refresh()->registration_status)->toBe('rejected')
        ->and($accepted->refresh()->registration_status)->toBe('accepted');
});

test('student list shows new statuses and refreshed bulk actions right after a bulk action without reload', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'registration_status' => 'submitted',
        'player_status' => 'pending',
    ]);

    $list = Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->assertTableColumnStateSet('registration_status', 'submitted', $student)
        ->mountTableBulkAction('acceptRegistrations', [$student->getKey()])
        ->callMountedTableBulkAction()
        ->assertTableColumnStateSet('registration_status', 'accepted', $student);

    $html = $list->html();
    preg_match('/x-show="([^"]*)"[^>]*>\s*(?:<[^>]+>\s*)*Aktifkan pemain terpilih/s', $html, $activate);
    preg_match('/x-show="([^"]*)"[^>]*>\s*(?:<[^>]+>\s*)*Terima pendaftaran terpilih/s', $html, $accept);

    expect($activate[1] ?? '')->toContain((string) $student->getKey())
        ->and($accept[1] ?? '')->not->toContain((string) $student->getKey())
        ->and($html)->not->toContain('x-cloak="true"');
});

test('bulk activating students lists each username and birth date password', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $students = collect(['020126', '030226'])->map(function (string $password, int $index): Student {
        $account = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'username' => 'bulk_siswa' . $index,
            'password' => $password,
            'is_active' => false,
        ]);

        return Student::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $account->id,
            'name' => 'Siswa Massal ' . $index,
            'birth_date' => $index === 0 ? '2026-01-02' : '2026-02-03',
            'registration_status' => 'accepted',
            'player_status' => 'pending',
        ]);
    });

    Livewire::actingAs($this->admin)
        ->test(ManageStudents::class)
        ->callTableBulkAction('activateStudents', $students);

    $notifications = new NotificationsComponent;
    $notifications->mount();
    $body = (string) $notifications->notifications->first()?->getBody();

    expect($body)
        ->toContain('Siswa Massal 0 — Username: bulk_siswa0 | Kata sandi: 020126')
        ->toContain('Siswa Massal 1 — Username: bulk_siswa1 | Kata sandi: 030226')
        ->and($students->every(fn (Student $student): bool => $student->user()->first()->is_active))->toBeTrue();
});

test('student edit keeps the currently linked account visible even when its legacy role is missing', function (): void {
    $account = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'username' => 'legacy.student',
        'email' => 'legacy.student@example.com',
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->id])
        ->assertFormSet([
            'account_mode' => 'assign',
            'user_id' => $account->id,
            'user_email' => 'legacy.student@example.com',
            'user_password' => null,
        ])
        ->assertSee('legacy.student')
        ->assertDontSee('legacy.student@example.com')
        ->fillForm([
            'name' => 'Siswa Legacy',
            'user_email' => 'legacy.student.updated@example.com',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->name)->toBe('Siswa Legacy')
        ->and($account->fresh()->email)->toBe('legacy.student.updated@example.com')
        ->and(Hash::check('password', $account->fresh()->password))->toBeTrue()
        ->and($account->fresh()->hasRole('siswa'))->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->id])
        ->fillForm(['user_password' => 'student-only-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->fresh()->email)->toBe('legacy.student.updated@example.com')
        ->and(Hash::check('student-only-password', $account->fresh()->password))->toBeTrue();
});

test('editing a student keeps a legacy linked account and restores its siswa role', function (): void {
    $account = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'legacy.student@example.com',
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
    ]);

    $updatedStudent = app(CreateStudentWithAccount::class)->update($this->admin, $student, [
        'name' => 'Siswa Legacy Diperbarui',
        'birth_date' => $student->birth_date?->toDateString(),
        'account_mode' => 'assign',
        'user_id' => $account->id,
    ]);

    expect($updatedStudent->user_id)->toBe($account->id)
        ->and($account->fresh()->hasRole('siswa'))->toBeTrue()
        ->and($updatedStudent->name)->toBe('Siswa Legacy Diperbarui');
});

test('editing a student can create a siswa account', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    $updatedStudent = app(CreateStudentWithAccount::class)->update($this->admin, $student, [
        'name' => 'Siswa Dengan Akun',
        'birth_date' => '2012-05-20',
        'nik' => $student->nik,
        'nisn' => $student->nisn,
        'account_mode' => 'create',
        'account_email' => 'edited.student@example.com',
        'account_password' => 'password123',
    ]);

    expect($updatedStudent->user_id)->not->toBeNull()
        ->and($updatedStudent->user->email)->toBe('edited.student@example.com')
        ->and($updatedStudent->user->hasRole('siswa'))->toBeTrue()
        ->and(Hash::check('password123', $updatedStudent->user->password))->toBeTrue();
});

test('student import template is downloadable for an administrator', function (): void {
    $response = $this->get(route('students.import-template'));

    $response->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $this->get(route('students.export'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $sheets = (new StudentImportTemplateExport)->sheets();

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain(
            'nama_lengkap *',
            'tanggal_lahir *',
            'tempat_lahir',
            'agama',
            'nis_nisn *',
            'sekolah_asal *',
            'no_telp *',
            'email_akun',
        )
        ->and($sheets[0]->headings())->not->toContain('nisn')
        ->and($sheets[0]->columnFormats())->toMatchArray([
            'B:B' => 'yyyy-mm-dd',
            'E:F' => '@',
            'K:K' => 'yyyy-mm-dd',
        ])
        ->and($sheets[1]->headings())->toBe($sheets[0]->headings())
        ->and($sheets[1]->array())->toHaveCount(7);

    $headings = $sheets[0]->headings();
    $nisColumn = array_search('nis_nisn *', $headings, true);
    $schoolColumn = array_search('sekolah_asal *', $headings, true);

    foreach ($sheets[1]->array() as $exampleRow) {
        expect($exampleRow)->toHaveCount(count($headings))
            ->and($exampleRow[$nisColumn])->toMatch(Student::NIS_NISN_PATTERN)
            ->and($exampleRow[$schoolColumn])->not->toBeEmpty();
    }

    $guide = collect($sheets[2]->array())->keyBy(0);

    expect($guide->get('nis_nisn *'))->toContain('Wajib (*)')
        ->and($guide->get('nis_nisn *')[2])->toContain('login')
        ->and($guide->get('sekolah_asal *'))->toContain('Wajib (*)')
        ->and($guide->has('nisn'))->toBeFalse();

    $import = new StudentImport($this->admin);

    expect($import->sheets())->toHaveCount(1)
        ->and($import->sheets()[0])->not->toBe($import);
});

test('student import creates students and accounts from the template columns', function (): void {
    $export = new class implements FromArray, WithHeadings
    {
        public function array(): array
        {
            return [[
                'Raka Import',
                ExcelDate::PHPToExcel(new DateTimeImmutable('2013-07-15')),
                'Jakarta',
                'Islam',
                '1234567890123456',
                '2324.10.001',
                'SMP Negeri 1 Jakarta',
                'Laki-laki',
                'Jl. Stadion',
                '08123456789',
                '2026-09-01',
                'Diajukan',
                'Menunggu',
                null,
            ]];
        }

        public function headings(): array
        {
            return (new StudentImportTemplateExport)->sheets()[0]->headings();
        }
    };

    $file = UploadedFile::fake()->createWithContent(
        'students.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    );
    $import = new StudentImport($this->admin);

    Excel::import($import, $file);

    $student = Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Raka Import')->firstOrFail();

    expect($import->importedRows())->toBe(1)
        ->and($student->birth_place)->toBe('Jakarta')
        ->and($student->nisn)->toBe('2324.10.001')
        ->and($student->origin_school)->toBe('SMP Negeri 1 Jakarta')
        ->and($student->religion)->toBe('islam')
        ->and($student->phone)->toBe('+628123456789')
        ->and($student->user)->not->toBeNull()
        ->and($student->user->username)->toMatch('/^raka_import\d{5}$/')
        ->and($student->user->email)->toBeNull()
        ->and(Hash::check('150713', $student->user->password))->toBeTrue()
        ->and($student->registration_status)->toBe('accepted')
        ->and($student->player_status)->toBe('active')
        ->and($student->user->hasRole('siswa'))->toBeTrue();

    $this->postJson('/api/v1/auth/login', [
        'username' => $student->user->username,
        'password' => '150713',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'username' => '2324.10.001',
        'password' => '150713',
    ])->assertOk();
});

test('student import still reads the NIS/NISN from the old nisn column', function (): void {
    $export = new class implements FromArray, WithHeadings
    {
        public function array(): array
        {
            return [['Sinta Lama', '2012-03-04', '0098765111', 'MI Al-Hikmah', '081277770001']];
        }

        public function headings(): array
        {
            return ['nama_lengkap *', 'tanggal_lahir *', 'nisn', 'sekolah_asal *', 'no_telp *'];
        }
    };

    Excel::import(new StudentImport($this->admin), UploadedFile::fake()->createWithContent(
        'old-template.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    ));

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('name', 'Sinta Lama')->firstOrFail())
        ->nisn->toBe('0098765111')
        ->origin_school->toBe('MI Al-Hikmah');
});

test('the example sheet imports as is and keeps NIK and NIS/NISN digits', function (): void {
    $file = UploadedFile::fake()->createWithContent(
        'example-students.xlsx',
        Excel::raw(new StudentImportExampleSheet, ExcelFormat::XLSX),
    );
    $import = new StudentImport($this->admin);

    Excel::import($import, $file);

    $alya = Student::query()->where('tenant_id', $this->tenant->id)->where('nisn', '0098765432')->firstOrFail();

    expect($import->importedRows())->toBe(7)
        ->and($alya->nik)->toBe('3174010101120001')
        ->and($alya->origin_school)->toBe('SMP Negeri 1 Jakarta')
        ->and(Student::query()->where('tenant_id', $this->tenant->id)->where('nisn', '2324.10.001')->exists())->toBeTrue();
});

test('student export lists the NIS/NISN and origin school', function (): void {
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Ekspor Sekolah',
        'nisn' => '21/0123',
        'origin_school' => 'SD Negeri 3 Sampang',
    ]);

    $export = new StudentExport($this->admin);
    $headings = $export->headings();
    $row = $export->collection()->first(fn (array $row): bool => $row[1] === 'Ekspor Sekolah');

    expect($headings)->toContain('NIS/NISN', 'Sekolah asal')
        ->and($row[array_search('NIS/NISN', $headings, true)])->toBe('21/0123')
        ->and($row[array_search('Sekolah asal', $headings, true)])->toBe('SD Negeri 3 Sampang');
});

test('student import rejects ambiguous text dates instead of guessing the password date', function (): void {
    $export = new class implements FromArray, WithHeadings
    {
        public function array(): array
        {
            return [array_merge(['Tanggal Ambigu', '15/07/2013'], array_fill(0, 12, null))];
        }

        public function headings(): array
        {
            return (new StudentImportTemplateExport)->sheets()[0]->headings();
        }
    };

    $file = UploadedFile::fake()->createWithContent(
        'ambiguous-student-date.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    );

    $exception = null;

    try {
        Excel::import(new StudentImport($this->admin), $file);
    } catch (ExcelValidationException $validationException) {
        $exception = $validationException;
    }

    $messages = collect($exception?->failures() ?? [])
        ->flatMap(fn ($failure): array => $failure->errors())
        ->all();

    expect($exception)->toBeInstanceOf(ExcelValidationException::class)
        ->and($messages)->toContain('Tanggal lahir harus berupa tanggal Excel atau format YYYY-MM-DD. Jangan gunakan format tanggal teks lain yang ambigu.');
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
