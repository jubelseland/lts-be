<?php

use App\Actions\Student\CreateStudentWithAccount;
use App\Exports\StudentImportTemplateExport;
use App\Imports\StudentImport;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;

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
        ->and($account->username)->toMatch('/^admin\.junior\d{5}$/')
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
        ->and($student->user->username)->toMatch('/^siswa\.otomatis\d{5}$/')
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
            'nisn' => ['NISN sudah digunakan oleh siswa lain.'],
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
                'Laki-laki',
                null,
                null,
                null,
                'Diajukan',
                'Menunggu',
                'duplicate.student@example.com',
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
            'NISN sudah digunakan oleh siswa lain.',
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
            'no_telp',
            'email_akun',
        )
        ->and($sheets[1]->array())->toHaveCount(7);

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
                '2013-07-15',
                'Jakarta',
                'Islam',
                '1234567890123456',
                '1234567890',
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
        ->and($student->religion)->toBe('islam')
        ->and($student->phone)->toBe('08123456789')
        ->and($student->user)->not->toBeNull()
        ->and($student->user->username)->toMatch('/^raka\.import\d{5}$/')
        ->and($student->user->email)->toBeNull()
        ->and(Hash::check('150713', $student->user->password))->toBeTrue()
        ->and($student->user->hasRole('siswa'))->toBeTrue();

    $this->postJson('/api/v1/auth/login', [
        'username' => $student->user->username,
        'password' => '150713',
    ])->assertOk();
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
