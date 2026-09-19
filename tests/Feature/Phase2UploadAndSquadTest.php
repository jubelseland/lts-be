<?php

use App\Exceptions\ApiException;
use App\Filament\App\Resources\Students\RelationManagers\StudentSquadMembershipsRelationManager;
use App\Models\AgeClass;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
});

test('images are converted to webp and stored on s3', function (): void {
    Storage::fake('s3');

    $path = ImageStorage::store(UploadedFile::fake()->image('banner.png'), 'home-banners');

    expect($path)->toStartWith('home-banners/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($path);
    expect(Storage::disk('s3')->mimeType($path))->toBe('image/webp');
});

test('student squad options only show matching age and unowned active squads', function (): void {
    $this->actingAs($this->admin);

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(11)->toDateString(),
    ]);
    $matchingAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 11]);
    $otherAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12]);
    $availableSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $matchingAge->id]);
    $ownedSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $matchingAge->id]);
    $wrongAgeSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $otherAge->id]);

    $ownedSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $options = StudentSquadMembershipsRelationManager::availableSquadOptions($student->refresh());

    expect($options)->toHaveKey($availableSquad->id)
        ->not->toHaveKey($ownedSquad->id)
        ->not->toHaveKey($wrongAgeSquad->id);
});

test('squad assignment rejects a squad from a different age class', function (): void {
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(11)->toDateString(),
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12])->id,
    ]);

    expect(fn (): mixed => app(SquadMembershipService::class)->assign($this->admin, $student, $squad, [
        'starts_at' => now()->toDateString(),
    ]))->toThrow(ApiException::class, 'Squad tidak sesuai dengan usia siswa');
});

test('student has no squad options when no squad matches the age', function (): void {
    $this->actingAs($this->admin);

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(11)->toDateString(),
    ]);

    expect(StudentSquadMembershipsRelationManager::availableSquadOptions($student))->toBe([]);
});
