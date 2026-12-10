<?php

use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\Employee;
use App\Models\Squad;
use App\Models\Tenant;

test('name-based identifiers include the tenant prefix and remain unique', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Bina Banua']);
    $ageClass = AgeClass::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Kelompok Usia 12',
        'age' => 12,
        'is_active' => true,
    ]);
    $secondAgeClass = AgeClass::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Kelompok Usia 13',
        'age' => 13,
        'is_active' => true,
    ]);
    $squad = Squad::query()->create([
        'tenant_id' => $tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Utama',
        'is_active' => true,
    ]);
    $secondSquad = Squad::query()->create([
        'tenant_id' => $tenant->id,
        'age_class_id' => $secondAgeClass->id,
        'name' => 'Tim Utama',
        'is_active' => true,
    ]);
    $billType = BillType::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Iuran Bulanan',
        'default_amount' => 500000,
        'billing_cycle' => 'four_monthly',
        'is_active' => true,
    ]);
    $employee = Employee::query()->create([
        'tenant_id' => $tenant->id,
        'full_name' => 'Budi Santoso',
        'is_active' => true,
    ]);

    expect($ageClass->code)->toMatch('/^[a-z0-9_]+_66\d{4}$/')
        ->and($secondAgeClass->code)->toMatch('/^[a-z0-9_]+_66\d{4}$/')
        ->and($ageClass->code)->not->toBe($secondAgeClass->code)
        ->and($squad->code)->toMatch('/^tim_utama_66\d{4}$/')
        ->and($secondSquad->code)->toMatch('/^tim_utama_66\d{4}$/')
        ->and($squad->code)->not->toBe($secondSquad->code)
        ->and($billType->code)->toMatch('/^iuran_bulanan_66\d{4}$/')
        ->and($employee->employee_number)->toMatch('/^official_66\d{4}$/');
});
