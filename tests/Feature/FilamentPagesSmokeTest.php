<?php

use App\Models\HomeBanner;
use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;

test('admin can visit home-banners page without 500 error', function () {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Admin',
    ]);

    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'is_active' => true,
    ]);
    $user->roles()->attach($adminRole->id);

    HomeBanner::factory()->create([
        'tenant_id' => $tenant->id,
        'image_path' => 'home-banners/test.webp',
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)->get('/app/home-banners?tenant=' . $tenant->id);

    $response->assertSuccessful();
});

test('admin can visit player-reports page without 500 error', function () {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Admin',
    ]);

    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'is_active' => true,
    ]);
    $user->roles()->attach($adminRole->id);

    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $tenant->id,
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    PlayerReport::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'training_period_id' => $period->id,
        'file_path' => 'students/reports/test.pdf',
    ]);

    $response = $this->actingAs($user)->get('/app/player-reports?tenant=' . $tenant->id);

    $response->assertSuccessful();
});
