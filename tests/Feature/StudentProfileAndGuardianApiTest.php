<?php

use App\Models\AchievementType;
use App\Models\PlayerAchievement;
use App\Models\Squad;
use App\Models\StudentGuardian;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->studentUser = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'student-profile@example.com',
    ]);
    $this->token = $this->studentUser->createToken('student-profile-test')->plainTextToken;
});

test('student profile and auth me expose the complete student profile', function (): void {
    $student = $this->studentUser->student;
    $student->update([
        'birth_date' => '2012-01-15',
        'birth_place' => 'Jakarta',
        'religion' => 'islam',
        'gender' => 'male',
        'phone' => '08123456789',
    ]);

    $expectedAge = Carbon::parse('2012-01-15')->age;

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/me')
        ->assertOk()
        ->assertJsonPath('data.birth_place', 'Jakarta')
        ->assertJsonPath('data.gender', 'Laki-laki')
        ->assertJsonPath('data.gender_code', 'male')
        ->assertJsonPath('data.religion', 'Islam')
        ->assertJsonPath('data.phone', '+628123456789')
        ->assertJsonPath('data.email', 'student-profile@example.com')
        ->assertJsonPath('data.age', $expectedAge);

    $this->app['auth']->forgetGuards();

    $this->withToken($this->token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.profiles.student.age', $expectedAge)
        ->assertJsonPath('data.profiles.student.email', 'student-profile@example.com')
        ->assertJsonMissingPath('data.user.name');
});

test('student can see the active team and its students', function (): void {
    Storage::fake('s3');
    $teammateUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Tim U-12']);
    $studentPhotoPath = 'students/photos/student.webp';
    $teammatePhotoPath = 'students/photos/teammate.webp';
    Storage::disk('s3')->put($studentPhotoPath, 'photo');
    Storage::disk('s3')->put($teammatePhotoPath, 'photo');
    $this->studentUser->student->update(['photo_path' => $studentPhotoPath]);
    $teammateUser->student->update(['photo_path' => $teammatePhotoPath]);
    StudentSquadMembership::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $this->studentUser->student->id, 'squad_id' => $squad->id]);
    StudentSquadMembership::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $teammateUser->student->id, 'squad_id' => $squad->id]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/team')
        ->assertOk()
        ->assertJsonPath('data.id', $squad->id)
        ->assertJsonPath('data.name', 'Tim U-12');

    $this->app['auth']->forgetGuards();

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/team/students')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['name', 'photo_path']]])
        ->assertJsonPath('data.0.photo_path', fn (mixed $photo): bool => is_string($photo) && str_starts_with($photo, 'http'))
        ->assertJsonPath('data.1.photo_path', fn (mixed $photo): bool => is_string($photo) && str_starts_with($photo, 'http'))
        ->assertJsonMissingPath('data.0.id')
        ->assertJsonMissingPath('data.0.email');
});

test('student receives team achievements in the achievement API', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $this->studentUser->student->id, 'squad_id' => $squad->id]);
    $type = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);
    PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => PlayerAchievement::TYPE_TEAM,
        'student_id' => null,
        'squad_id' => $squad->id,
        'achievement_type_id' => $type->id,
        'title' => 'Juara Tim U-12',
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/achievements')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Juara Tim U-12')
        ->assertJsonPath('data.0.type', 'Tim')
        ->assertJsonPath('data.0.type_code', 'team')
        ->assertJsonPath('data.0.certificate_path', null);
});

test('student achievement API returns a certificate URL instead of the S3 path', function (): void {
    Storage::fake('s3');
    $certificatePath = 'students/certificates/achievement.webp';
    Storage::disk('s3')->put($certificatePath, 'certificate');
    $type = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);

    PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'achievement_type_id' => $type->id,
        'certificate_path' => $certificatePath,
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/achievements')
        ->assertOk()
        ->assertJsonPath('data.0.certificate_path', fn (mixed $url): bool => is_string($url)
            && str_starts_with($url, 'http')
            && $url !== $certificatePath);
});

test('student retains historical team achievements after changing squads', function (): void {
    $oldSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $newSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'squad_id' => $oldSquad->id,
        'starts_at' => '2025-01-01',
        'ends_at' => '2026-01-01',
        'status' => StudentSquadMembership::STATUS_ENDED,
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'squad_id' => $newSquad->id,
        'starts_at' => '2026-01-01',
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $type = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);
    PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => PlayerAchievement::TYPE_TEAM,
        'student_id' => null,
        'squad_id' => $oldSquad->id,
        'achievement_type_id' => $type->id,
        'achievement_date' => '2025-12-01',
        'title' => 'Prestasi Tim Lama',
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/achievements')
        ->assertOk()
        ->assertJsonFragment(['title' => 'Prestasi Tim Lama']);
});

test('student profile update ignores gender changes', function (): void {
    $this->studentUser->student->update(['gender' => 'male']);

    $this->withToken($this->token)
        ->patchJson('/api/v1/pwa/student/me', [
            'name' => 'Siswa Diperbarui',
            'email' => 'siswa.baru@example.com',
            'gender' => 'female',
            'address' => 'Alamat baru',
            'religion' => 'kristen',
            'birth_date' => '2013-02-10',
            'birth_place' => 'Bandung',
            'phone' => '08987654321',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Siswa Diperbarui')
        ->assertJsonPath('data.email', 'siswa.baru@example.com')
        ->assertJsonPath('data.gender_code', 'male')
        ->assertJsonPath('data.religion', 'Kristen')
        ->assertJsonPath('data.birth_place', 'Bandung')
        ->assertJsonPath('data.phone', '+628987654321');

    expect($this->studentUser->student->refresh()->only([
        'name', 'gender', 'address', 'religion', 'birth_date', 'birth_place', 'phone',
    ]))->toMatchArray([
        'name' => 'Siswa Diperbarui',
        'gender' => 'male',
        'address' => 'Alamat baru',
        'religion' => 'kristen',
        'birth_date' => Carbon::parse('2013-02-10')->toDate(),
        'birth_place' => 'Bandung',
        'phone' => '+628987654321',
    ])
        ->and($this->studentUser->fresh()->email)->toBe('siswa.baru@example.com');

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'siswa.baru@example.com');
});

test('student can optionally upload and remove a profile photo', function (): void {
    Storage::fake('s3');

    $this->withToken($this->token)
        ->post('/api/v1/pwa/student/me/photo', [
            'photo' => UploadedFile::fake()->image('profile.png'),
        ])
        ->assertOk()
        ->assertJsonPath('data.photo_path', fn (mixed $photo): bool => is_string($photo) && filled($photo));

    $path = $this->studentUser->student->refresh()->photo_path;

    expect($path)->toStartWith('students/photos/');
    Storage::disk('s3')->assertExists($path);

    $this->withToken($this->token)
        ->post('/api/v1/pwa/student/me/photo', ['photo' => null])
        ->assertOk()
        ->assertJsonPath('data.photo_path', null);

    expect($this->studentUser->student->refresh()->photo_path)->toBeNull();
    Storage::disk('s3')->assertMissing($path);
});

test('student guardians expose and update occupation and address', function (): void {
    $guardian = StudentGuardian::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'occupation' => 'Wiraswasta',
        'address' => 'Alamat wali lama',
    ]);

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/guardians')
        ->assertOk()
        ->assertJsonPath('data.0.occupation', 'Wiraswasta')
        ->assertJsonPath('data.0.address', 'Alamat wali lama');

    $this->app['auth']->forgetGuards();

    $this->withToken($this->token)
        ->patchJson('/api/v1/pwa/student/guardians/' . $guardian->id, [
            'occupation' => 'Guru',
            'address' => 'Alamat wali baru',
        ])
        ->assertOk()
        ->assertJsonPath('data.occupation', 'Guru')
        ->assertJsonPath('data.address', 'Alamat wali baru');

    expect($guardian->refresh()->occupation)->toBe('Guru')
        ->and($guardian->address)->toBe('Alamat wali baru');
});

test('student without recorded guardians can add a father and mother', function (): void {
    $student = $this->studentUser->student;
    $originalAddress = $student->address;

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/student/guardians', [
            'name' => 'Budi Santoso',
            'relation' => 'father',
            'occupation' => 'Guru',
            'address' => 'Jl. Melati 1',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Budi Santoso')
        ->assertJsonPath('data.relation', 'Ayah')
        ->assertJsonPath('data.relation_code', 'father')
        ->assertJsonPath('data.occupation', 'Guru')
        ->assertJsonPath('data.address', 'Jl. Melati 1')
        ->assertJsonPath('data.is_primary_contact', true);

    $this->app['auth']->forgetGuards();

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/student/guardians', [
            'name' => 'Siti Aminah',
            'relation' => 'mother',
            'occupation' => 'Wiraswasta',
        ])
        ->assertCreated()
        ->assertJsonPath('data.relation_code', 'mother')
        ->assertJsonPath('data.is_primary_contact', false);

    $this->app['auth']->forgetGuards();

    $this->withToken($this->token)
        ->getJson('/api/v1/pwa/student/guardians')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect($student->refresh()->address)->toBe($originalAddress);
});

test('student resubmitting a father updates the existing record instead of duplicating it', function (): void {
    $father = StudentGuardian::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->studentUser->student->id,
        'relation' => 'father',
        'name' => 'Ayah Lama',
    ]);

    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/student/guardians', [
            'name' => 'Ayah Baru',
            'relation' => 'father',
            'occupation' => 'Petani',
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $father->id)
        ->assertJsonPath('data.name', 'Ayah Baru');

    expect(StudentGuardian::query()->where('student_id', $this->studentUser->student->id)->count())->toBe(1)
        ->and($father->refresh()->occupation)->toBe('Petani');
});

test('student guardian creation requires a name and a known relation', function (): void {
    $this->withToken($this->token)
        ->postJson('/api/v1/pwa/student/guardians', ['relation' => 'uncle'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'relation']);

    expect(StudentGuardian::query()->where('student_id', $this->studentUser->student->id)->exists())->toBeFalse();
});
