<?php

use App\Filament\App\Resources\Employees\Pages\CreateEmployee;
use App\Filament\App\Resources\Employees\Pages\EditEmployee;
use App\Filament\App\Resources\Students\Pages\CreateStudent;
use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->coachRole = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'pelatih')
        ->firstOrFail();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('official create form validates required fields, formats, dates, and duplicates', function (): void {
    $existingUser = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'official.existing@example.com',
    ]);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $existingUser->id,
        'nik' => '3201010101010001',
        'ktp_number' => '3201010101010002',
        'kta_number' => 'KTA-001',
        'phone' => '+6281991000001',
    ]);

    Livewire::actingAs($this->admin)
        ->test(CreateEmployee::class)
        ->fillForm([
            'account_mode' => 'create',
            'account_email' => '',
            'account_password' => '',
            'role_id' => null,
            'full_name' => '',
            'phone' => '',
            'employment_status' => '',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'account_email' => 'Email akun wajib diisi.',
            'account_password' => 'Kata sandi akun wajib diisi.',
            'role_id' => 'Peran Official wajib dipilih.',
            'full_name' => 'Nama lengkap wajib diisi.',
            'phone' => 'Nomor telepon wajib diisi.',
            'employment_status' => 'Status Official wajib dipilih.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateEmployee::class)
        ->fillForm([
            'account_mode' => 'assign',
            'user_id' => null,
            'role_id' => $this->coachRole->id,
            'full_name' => 'Pelatih Uji',
            'phone' => '081991000099',
            'employment_status' => 'active',
        ])
        ->call('create')
        ->assertHasFormErrors(['user_id' => 'Pilih akun pengguna yang akan dihubungkan.']);

    Livewire::actingAs($this->admin)
        ->test(CreateEmployee::class)
        ->fillForm([
            'account_mode' => 'create',
            'account_email' => 'bukan-email',
            'account_password' => '123',
            'role_id' => $this->coachRole->id,
            'full_name' => 'Pelatih Uji',
            'nik' => 'ABC123',
            'ktp_number' => 'KTP-ABC',
            'kta_number' => 'KTA INVALID!',
            'phone' => '123',
            'birth_date' => now()->addDays(2)->toDateString(),
            'join_date' => now()->subYear()->toDateString(),
            'employment_status' => 'active',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'account_email' => 'Format email akun tidak valid.',
            'account_password' => 'Kata sandi akun minimal 8 karakter.',
            'nik' => 'NIK hanya boleh berisi angka.',
            'ktp_number' => 'No. KTP hanya boleh berisi angka.',
            'kta_number' => 'No. KTA hanya boleh berisi huruf, angka, titik, garis miring, atau tanda hubung.',
            'phone' => 'Format nomor telepon tidak valid. Masukkan nomor telepon yang benar.',
            'birth_date' => 'Tanggal lahir tidak boleh melebihi hari ini.',
            'join_date' => 'Tanggal bergabung tidak boleh sebelum tanggal lahir.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateEmployee::class)
        ->fillForm([
            'account_mode' => 'create',
            'account_email' => 'official.existing@example.com',
            'account_password' => 'password123',
            'role_id' => $this->coachRole->id,
            'full_name' => 'Pelatih Duplikat',
            'nik' => '3201010101010001',
            'ktp_number' => '3201010101010002',
            'kta_number' => 'KTA-001',
            'phone' => '081991000001',
            'birth_date' => '1990-01-10',
            'join_date' => '2025-01-10',
            'employment_status' => 'active',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'account_email' => 'Email akun sudah digunakan.',
            'nik' => 'NIK sudah digunakan oleh Official lain.',
            'ktp_number' => 'No. KTP sudah digunakan oleh Official lain.',
            'kta_number' => 'No. KTA sudah digunakan oleh Official lain.',
            'phone' => 'Nomor telepon sudah digunakan siswa, Official, atau Pelatih lain.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateEmployee::class)
        ->fillForm([
            'account_mode' => 'create',
            'account_email' => ' Official.Baru@Example.COM ',
            'account_password' => 'password123',
            'role_id' => $this->coachRole->id,
            'full_name' => '  Pelatih Baru  ',
            'nik' => '0001010101010099',
            'ktp_number' => '3201010101010099',
            'kta_number' => 'KTA-PSSI-099',
            'phone' => '081991000099',
            'birth_date' => '1990-01-10',
            'join_date' => '2025-01-10',
            'employment_status' => 'active',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = Employee::query()->where('tenant_id', $this->tenant->id)->where('ktp_number', '3201010101010099')->firstOrFail();

    expect($created->full_name)->toBe('Pelatih Baru')
        ->and($created->nik)->toBe('0001010101010099')
        ->and($created->kta_number)->toBe('KTA-PSSI-099')
        ->and($created->user->email)->toBe('official.baru@example.com');
});

test('official edit form ignores its own unique fields and validates dates and foreign duplicates', function (): void {
    $otherUser = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'other.official@example.com']);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $otherUser->id,
        'nik' => '3201010101010111',
        'ktp_number' => '3201010101010222',
        'kta_number' => 'KTA-OTHER',
        'phone' => '+6281992000111',
    ]);

    $ownUser = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'own.official@example.com']);
    $ownUser->roles()->attach($this->coachRole->id);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $ownUser->id,
        'nik' => '3201010101010333',
        'ktp_number' => '3201010101010444',
        'kta_number' => 'KTA-OWN',
        'phone' => '+6281992000222',
        'birth_date' => '1991-05-15',
        'join_date' => '2024-01-01',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->getKey()])
        ->fillForm([
            'nik' => '3201010101010111',
            'ktp_number' => '3201010101010222',
            'kta_number' => 'KTA-OTHER',
            'phone' => '081992000111',
            'user_email' => 'other.official@example.com',
            'user_password' => 'short',
            'birth_date' => '2025-05-15',
            'join_date' => '2024-01-01',
        ])
        ->call('save')
        ->assertHasFormErrors([
            'nik' => 'NIK sudah digunakan oleh Official lain.',
            'ktp_number' => 'No. KTP sudah digunakan oleh Official lain.',
            'kta_number' => 'No. KTA sudah digunakan oleh Official lain.',
            'phone' => 'Nomor telepon sudah digunakan siswa, Official, atau Pelatih lain.',
            'user_email' => 'Email akun sudah digunakan.',
            'user_password' => 'Kata sandi akun minimal 8 karakter.',
            'join_date' => 'Tanggal bergabung tidak boleh sebelum tanggal lahir.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->getKey()])
        ->fillForm([
            'full_name' => 'Official Tervalidasi',
            'nik' => '3201010101010333',
            'ktp_number' => '3201010101010444',
            'kta_number' => 'KTA-OWN',
            'phone' => '081992000222',
            'user_email' => 'own.official@example.com',
            'birth_date' => '1991-05-15',
            'join_date' => '2024-01-01',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->refresh()->full_name)->toBe('Official Tervalidasi');
});

test('student create form validates all fields and preserves leading zeros on NIK and NISN', function (): void {
    User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'student.existing@example.com',
    ]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nik' => '3201010101010555',
        'nisn' => '0098765555',
        'phone' => '+6281993000111',
    ]);

    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => '',
            'birth_date' => null,
            'nationality' => '',
            'phone' => '',
            'registration_status' => '',
            'player_status' => '',
            'account_mode' => '',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'name' => 'Nama lengkap wajib diisi.',
            'birth_date' => 'Tanggal lahir wajib diisi.',
            'nationality' => 'Kewarganegaraan wajib dipilih.',
            'phone' => 'No. telepon wajib diisi.',
            'nisn' => 'NIS/NISN wajib diisi.',
            'origin_school' => 'Nama sekolah asal wajib diisi.',
            'registration_status' => 'Status pendaftaran wajib dipilih.',
            'player_status' => 'Status pemain wajib dipilih.',
            'account_mode' => 'Pilihan akun wajib ditentukan.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => 'Siswa Uji Format',
            'birth_date' => now()->addDay()->toDateString(),
            'join_date' => now()->subYear()->toDateString(),
            'nik' => 'NIK-HURUF',
            'nisn' => 'NISN-HURUF',
            'phone' => '123',
            'account_mode' => 'create',
            'account_email' => 'bukan-email',
            'account_password' => '12345',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'birth_date' => 'Tanggal lahir tidak boleh melebihi hari ini.',
            'join_date' => 'Tanggal bergabung tidak boleh sebelum tanggal lahir.',
            'nik' => 'NIK hanya boleh berisi angka.',
            'nisn' => 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.',
            'phone' => 'Format nomor telepon tidak valid. Masukkan nomor telepon yang benar.',
            'account_email' => 'Format email akun tidak valid.',
            'account_password' => 'Kata sandi akun minimal 6 karakter.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => 'Siswa Duplikat',
            'birth_date' => '2012-05-20',
            'nik' => '3201010101010555',
            'nisn' => '0098765555',
            'phone' => '081993000111',
            'account_mode' => 'create',
            'account_email' => 'student.existing@example.com',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'nik' => 'NIK sudah digunakan oleh siswa lain.',
            'nisn' => 'NIS/NISN sudah digunakan oleh siswa lain.',
            'phone' => 'Nomor telepon sudah digunakan oleh siswa lain.',
            'account_email' => 'Email akun sudah digunakan.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => '  Siswa Baru Valid  ',
            'birth_date' => '2012-05-20',
            'join_date' => '2025-01-10',
            'nik' => '0074010101010001',
            'nisn' => '0012345678',
            'origin_school' => '  SMPN 3 Tangerang  ',
            'nationality' => Student::NATIONALITY_WNI,
            'gender' => 'male',
            'religion' => 'islam',
            'phone' => '081993000222',
            'account_mode' => 'none',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = Student::query()->where('tenant_id', $this->tenant->id)->where('nisn', '0012345678')->firstOrFail();

    expect($created->name)->toBe('Siswa Baru Valid')
        ->and($created->nik)->toBe('0074010101010001')
        ->and($created->nisn)->toBe('0012345678')
        ->and($created->origin_school)->toBe('SMPN 3 Tangerang');
});

test('student form accepts a school NIS with separators and rejects a trailing separator', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => 'Siswa NIS Sekolah',
            'birth_date' => '2012-05-20',
            'nisn' => '2324.',
            'origin_school' => 'SMP Negeri 4 Bangkalan',
            'phone' => '081993000333',
            'account_mode' => 'none',
        ])
        ->call('create')
        ->assertHasFormErrors(['nisn' => 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.'])
        ->fillForm(['nisn' => '21/2324.10-001'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Student::query()->where('tenant_id', $this->tenant->id)->where('nisn', '21/2324.10-001')->exists())->toBeTrue();
});

test('student edit form validates duplicates and join_date against birth_date while preserving own values', function (): void {
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nik' => '3201010101010777',
        'nisn' => '0098765777',
        'phone' => '+6281994000111',
    ]);

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nik' => '0001010101010888',
        'nisn' => '0098765888',
        'phone' => '+6281994000222',
        'birth_date' => '2013-03-10',
        'join_date' => '2025-01-10',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->getKey()])
        ->fillForm([
            'nik' => '3201010101010777',
            'nisn' => '0098765777',
            'phone' => '081994000111',
            'birth_date' => '2025-06-01',
            'join_date' => '2025-01-10',
        ])
        ->call('save')
        ->assertHasFormErrors([
            'nik' => 'NIK sudah digunakan oleh siswa lain.',
            'nisn' => 'NIS/NISN sudah digunakan oleh siswa lain.',
            'phone' => 'Nomor telepon sudah digunakan oleh siswa lain.',
            'join_date' => 'Tanggal bergabung tidak boleh sebelum tanggal lahir.',
        ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->getKey()])
        ->fillForm([
            'name' => 'Siswa Edit Valid',
            'nik' => '0001010101010888',
            'nisn' => '0098765888',
            'phone' => '081994000222',
            'birth_date' => '2013-03-10',
            'join_date' => '2025-01-10',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->name)->toBe('Siswa Edit Valid')
        ->and($student->nik)->toBe('0001010101010888')
        ->and($student->nisn)->toBe('0098765888');
});

test('student create form needs a school name of at least 3 characters', function (): void {
    Livewire::actingAs($this->admin)
        ->test(CreateStudent::class)
        ->fillForm([
            'name' => 'Siswa Sekolah Pendek',
            'birth_date' => '2012-05-20',
            'nisn' => '0098765444',
            'origin_school' => 'SD',
            'phone' => '081993000444',
            'account_mode' => 'none',
        ])
        ->call('create')
        ->assertHasFormErrors(['origin_school' => 'Nama sekolah asal minimal 3 karakter.']);
});

test('student edit form still saves an older student without NIS/NISN or origin school', function (): void {
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nisn' => null,
        'origin_school' => null,
        'phone' => '+6281994000333',
        'birth_date' => '2013-03-10',
        'join_date' => '2025-01-10',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->getKey()])
        ->fillForm(['name' => 'Siswa Lama Tanpa NIS'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->refresh()->name)->toBe('Siswa Lama Tanpa NIS')
        ->and($student->nisn)->toBeNull()
        ->and($student->origin_school)->toBeNull();
});

test('student edit form creates a new account for a student without one', function (): void {
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => null,
        'phone' => '+6281995000111',
        'birth_date' => '2014-07-16',
        'join_date' => '2025-01-10',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $student->getKey()])
        ->fillForm(['account_mode' => 'create', 'account_email' => 'rafi.baru@example.com'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($student->refresh()->user?->email)->toBe('rafi.baru@example.com')
        ->and($student->user->hasRole('siswa'))->toBeTrue();
});

test('student forms show the error on the field and as a notification when the account cannot be created', function (string $page, string $method): void {
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => null,
        'phone' => '+6281995000222',
        'birth_date' => '2014-07-16',
        'join_date' => '2025-01-10',
    ]);
    Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'siswa')->delete();

    Livewire::actingAs($this->admin)
        ->test($page, $page === EditStudent::class ? ['record' => $student->getKey()] : [])
        ->fillForm([
            'name' => 'Siswa Tanpa Role',
            'birth_date' => '2014-07-16',
            'phone' => $page === EditStudent::class ? '081995000222' : '081995000333',
            'nisn' => '0098765321',
            'origin_school' => 'SD Negeri 1 Sampang',
            'account_mode' => 'create',
            'account_email' => 'tanpa.role@example.com',
        ])
        ->call($method)
        ->assertHasFormErrors(['account_mode' => 'Role siswa belum tersedia.'])
        ->assertNotified('Periksa kembali data siswa');

    expect($student->refresh()->user_id)->toBeNull()
        ->and(User::query()->where('email', 'tanpa.role@example.com')->exists())->toBeFalse();
})->with([
    'edit' => [EditStudent::class, 'save'],
    'create' => [CreateStudent::class, 'create'],
]);

test('student edit form shows the NIS/NISN as the login username and falls back to the account username', function (): void {
    $studentAccount = User::factory()->create(['tenant_id' => $this->tenant->id, 'username' => 'donald_tes001']);
    $studentWithNisn = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $studentAccount->id,
        'nisn' => '0098765499',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $studentWithNisn->getKey()])
        ->assertSeeInOrder(['Username login', '0098765499', 'Kata sandi awal']);

    $accountWithoutNisn = User::factory()->create(['tenant_id' => $this->tenant->id, 'username' => 'tanpa_nisn001']);
    $studentWithoutNisn = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $accountWithoutNisn->id,
        'nisn' => null,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditStudent::class, ['record' => $studentWithoutNisn->getKey()])
        ->assertSeeInOrder(['Username login', 'tanpa_nisn001', 'Kata sandi awal']);
});
