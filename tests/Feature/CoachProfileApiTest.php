<?php

use App\Models\AgeClass;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
});

test('coach profile returns the active teams instead of specialization', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U12',
        'name' => 'Under 12',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U-12',
        'code' => 'U12',
    ]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $this->coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $token = $this->coach->createToken('coach-profile')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/me')
        ->assertOk()
        ->assertJsonPath('data.teams.0.id', $squad->id)
        ->assertJsonPath('data.teams.0.name', 'Tim U-12')
        ->assertJsonPath('data.teams.0.code', 'U12')
        ->assertJsonPath('data.teams.0.age_class_id', $ageClass->id)
        ->assertJsonPath('data.teams.0.age_class.id', $ageClass->id)
        ->assertJsonPath('data.teams.0.age_class.code', 'U12')
        ->assertJsonPath('data.teams.0.age_class.name', 'Under 12')
        ->assertJsonPath('data.teams.0.age_class.age', 12)
        ->assertJsonMissingPath('data.specialization');

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.profiles.coach.teams.0.name', 'Tim U-12')
        ->assertJsonPath('data.profiles.coach.teams.0.age_class.name', 'Under 12')
        ->assertJsonMissingPath('data.profiles.coach.specialization');
});

test('coach can update employee identity fields through the coach profile endpoint', function (): void {
    $coach = $this->coach->coachProfile;
    $token = $this->coach->createToken('coach-profile-update')->plainTextToken;

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/coach/me', [
            'full_name' => 'Nama sdasd',
            'email' => 'coach.baru@example.com',
            'phone' => '08123456789',
            'address' => 'asdasd',
            'birth_date' => '1990-05-20',
            'birth_place' => 'Bandung',
            'gender' => 'Perempuan',
            'religion' => 'islam',
            'coaching_notes' => 'Catatan asdas',
        ])
        ->assertOk()
        ->assertJsonPath('data.employee.full_name', 'Nama sdasd')
        ->assertJsonPath('data.employee.email', 'coach.baru@example.com')
        ->assertJsonPath('data.employee.birth_date', '1990-05-20')
        ->assertJsonPath('data.employee.birth_place', 'Bandung')
        ->assertJsonPath('data.employee.gender', 'Perempuan')
        ->assertJsonPath('data.employee.religion', 'Islam')
        ->assertJsonPath('data.employee.employment_status', 'Aktif')
        ->assertJsonMissingPath('data.employee.gender_code')
        ->assertJsonMissingPath('data.employee.religion_code')
        ->assertJsonMissingPath('data.employee.employment_status_code')
        ->assertJsonMissingPath('data.coaching_notes');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/me')
        ->assertOk()
        ->assertJsonPath('data.employee.gender', 'Perempuan')
        ->assertJsonPath('data.employee.religion', 'Islam')
        ->assertJsonMissingPath('data.employee.gender_code')
        ->assertJsonMissingPath('data.employee.religion_code')
        ->assertJsonMissingPath('data.employee.employment_status_code');

    expect($coach->employee->refresh()->only(['full_name', 'phone', 'address', 'birth_place', 'gender', 'religion']))
        ->toBe([
            'full_name' => 'Nama sdasd',
            'phone' => '08123456789',
            'address' => 'asdasd',
            'birth_place' => 'Bandung',
            'gender' => 'perempuan',
            'religion' => 'islam',
        ])
        ->and($coach->employee->birth_date->toDateString())->toBe('1990-05-20')
        ->and($this->coach->fresh()->email)->toBe('coach.baru@example.com');
});

test('coach team students include usable profile photo URLs', function (): void {
    Storage::fake('s3');
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $this->coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $photoPath = 'students/photos/team-student.webp';
    Storage::disk('s3')->put($photoPath, 'photo');
    $student->student->update(['photo_path' => $photoPath]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'squad_id' => $squad->id,
    ]);
    $token = $this->coach->createToken('coach-team-students')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads/' . $squad->id . '/students')
        ->assertOk()
        ->assertJsonStructure(['data' => [['name', 'photo_path']]])
        ->assertJsonPath('data.0.photo_path', fn (mixed $photo): bool => is_string($photo)
            && str_starts_with($photo, 'http')
            && $photo !== $photoPath)
        ->assertJsonMissingPath('data.0.id')
        ->assertJsonMissingPath('data.0.email');
});

test('coach squad endpoints include only the age class name', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Under 12',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $this->coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $token = $this->coach->createToken('coach-squads')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads')
        ->assertOk()
        ->assertJsonPath('data.0.age_class.name', 'Under 12')
        ->assertJsonMissingPath('data.0.age_class.id')
        ->assertJsonMissingPath('data.0.age_class.code')
        ->assertJsonMissingPath('data.0.age_class.age');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads?page=1&per_page=15')
        ->assertOk()
        ->assertJsonPath('data.data.0.age_class.name', 'Under 12')
        ->assertJsonMissingPath('data.data.0.age_class.id');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads/' . $squad->id)
        ->assertOk()
        ->assertJsonPath('data.age_class.name', 'Under 12')
        ->assertJsonMissingPath('data.age_class.id');
});

test('coach squad endpoints reject malformed squad UUIDs', function (): void {
    $token = $this->coach->createToken('coach-squad-invalid-id')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads/1a08206-158a-7033-8d04-58369488a635')
        ->assertNotFound()
        ->assertJsonPath('error_code', 'RESOURCE_NOT_FOUND');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/squads/1a08206-158a-7033-8d04-58369488a635/students')
        ->assertNotFound()
        ->assertJsonPath('error_code', 'RESOURCE_NOT_FOUND');
});
