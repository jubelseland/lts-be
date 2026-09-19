<?php

use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Forms\Components\Select;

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

test('student account field only shows unused users with the siswa role', function (): void {
    $studentRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'siswa')->firstOrFail();
    $coachRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();

    $availableUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $availableUser->roles()->attach($studentRole);

    $usedUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $usedUser->roles()->attach($studentRole);
    $usedStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $usedUser->id,
    ]);

    $coachUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser->roles()->attach($coachRole);

    $adminStudentUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $adminStudentUser->roles()->attach([$studentRole->id, Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id')]);

    $field = StudentForm::accountField();
    $modifyQuery = (new ReflectionProperty(Select::class, 'modifyRelationshipQueryUsing'))->getValue($field);
    $query = User::query();
    $modifyQuery($query, null);

    expect($query->pluck('id')->all())
        ->toContain($availableUser->id)
        ->not->toContain($usedUser->id)
        ->not->toContain($coachUser->id)
        ->not->toContain($adminStudentUser->id);

    $editQuery = User::query();
    $modifyQuery($editQuery, $usedStudent);

    expect($editQuery->pluck('id')->all())->toContain($usedUser->id);
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
