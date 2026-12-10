<?php

use App\Services\PhoneConflictAudit;
use App\Services\PhoneNumberNormalizer;

function phoneAuditSource(
    string $table,
    string $id,
    ?string $tenantId,
    string $phone,
    string $identity,
    string $confidence = 'confirmed',
): array {
    return [
        'source_table' => $table,
        'source_id' => $id,
        'field' => 'phone',
        'tenant_id' => $tenantId,
        'raw_phone' => $phone,
        'identity_key' => $identity,
        'ownership_confidence' => $confidence,
    ];
}

it('distinguishes confirmed identity mirrors from cross-table and cross-tenant ownership conflicts', function (): void {
    $sources = [
        phoneAuditSource('students', 'student-1', 'tenant-1', '0812 3456 7890', 'user:user-1'),
        phoneAuditSource('employees', 'employee-1', 'tenant-1', '+6281234567890', 'user:user-1'),
        phoneAuditSource('tenants', 'tenant-2', 'tenant-2', '081234567890', 'tenant:tenant-2'),
        phoneAuditSource('student_guardians', 'guardian-1', 'tenant-3', '6281234567890', 'guardian:guardian-1', 'review'),
    ];
    $audit = new PhoneConflictAudit(new PhoneNumberNormalizer);
    $report = $audit->audit($sources, 'ID');

    expect($report['nonempty'])->toBe(4)
        ->and($report['normalized'])->toBe(4)
        ->and($report['equivalent_format_groups'])->toBe(1)
        ->and($report['confirmed_identity_mirror_groups'])->toBe(0)
        ->and($report['possible_cross_table_collisions'])->toBe(1)
        ->and($report['possible_cross_tenant_collisions'])->toBe(1)
        ->and($report['needs_review_ownership_groups'])->toBe(1)
        ->and($report['collision_groups'][0]['classification'])->toBe('NEEDS_REVIEW')
        ->and($report['collision_groups'][0]['phone'])->not->toContain('081234567890');
});

it('counts a verified mirrored phone as one identity claim and masks its number', function (): void {
    $sources = [
        phoneAuditSource('students', 'student-1', 'tenant-1', '081234567890', 'user:user-1'),
        phoneAuditSource('employees', 'employee-1', 'tenant-1', '+6281234567890', 'user:user-1'),
    ];
    $audit = new PhoneConflictAudit(new PhoneNumberNormalizer);

    $report = $audit->audit($sources, 'ID');

    expect($report['confirmed_identity_mirror_groups'])->toBe(1)
        ->and($report['possible_cross_table_collisions'])->toBe(0)
        ->and($report['collision_groups'])->toBe([])
        ->and($sources[0]['raw_phone'])->toBe('081234567890');
});

it('classifies local numbers without explicit audit region as ambiguous instead of guessing', function (): void {
    $sources = [phoneAuditSource('students', 'student-1', 'tenant-1', '081234567890', 'student:student-1')];
    $audit = new PhoneConflictAudit(new PhoneNumberNormalizer);

    $report = $audit->audit($sources);

    expect($report['nonempty'])->toBe(1)
        ->and($report['normalized'])->toBe(0)
        ->and($report['ambiguous_region'])->toBe(1)
        ->and($report['invalid'])->toBe(0)
        ->and($report['collision_groups'])->toBe([]);
});

it('does not mutate source records during the read-only conflict analysis', function (): void {
    $sources = [
        phoneAuditSource('tenants', 'tenant-1', 'tenant-1', '+6281234567890', 'tenant:tenant-1'),
        phoneAuditSource('health_partners', 'partner-1', 'tenant-2', '+6281234567890', 'health_partner:partner-1'),
    ];
    $before = $sources;
    $audit = new PhoneConflictAudit(new PhoneNumberNormalizer);

    $audit->audit($sources, 'ID');

    expect($sources)->toBe($before);
});
