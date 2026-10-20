<?php

use App\Services\PhoneBackfillPlanner;

function phoneSource(array $overrides = []): array
{
    return array_merge([
        'source_table' => 'students',
        'source_id' => 'source-1',
        'field' => 'phone',
        'tenant_id' => 'tenant-1',
        'raw_phone' => '+16502530000',
        'identity_key' => 'student:source-1',
        'ownership_clear' => true,
        'ownership_note' => 'Clear owner',
        'canonical_identity_id' => null,
        'related_coach_profile_ids' => [],
    ], $overrides);
}

it('classifies deterministic backfill candidates and preserves proven mirrors', function (): void {
    $sources = [
        phoneSource(['source_id' => 'student-mirror', 'identity_key' => 'user:shared-user', 'raw_phone' => '+14155552671']),
        phoneSource([
            'source_table' => 'employees',
            'source_id' => 'employee-mirror',
            'identity_key' => 'user:shared-user',
            'raw_phone' => '+14155552671',
            'related_coach_profile_ids' => ['coach-profile-1'],
        ]),
        phoneSource([
            'source_id' => 'student-linked',
            'identity_key' => 'student:linked',
            'canonical_identity_id' => 'canonical-shared',
        ]),
        phoneSource([
            'source_table' => 'employees',
            'source_id' => 'employee-linked',
            'identity_key' => 'employee:linked',
            'canonical_identity_id' => 'canonical-shared',
        ]),
        phoneSource(['source_id' => 'student-new', 'identity_key' => 'student:new', 'raw_phone' => '+442070313000']),
        phoneSource([
            'source_table' => 'employees',
            'source_id' => 'employee-existing',
            'identity_key' => 'employee:existing',
            'raw_phone' => '+33612345678',
            'canonical_identity_id' => 'canonical-1',
        ]),
        phoneSource(['source_id' => 'no-phone', 'identity_key' => 'student:no-phone', 'raw_phone' => null]),
    ];

    $plan = app(PhoneBackfillPlanner::class)->plan($sources);
    $records = collect($plan['records'])->keyBy('source_id');

    expect($records['student-mirror']['classification'])->toBe('NEEDS_MANUAL_REVIEW')
        ->and($records['employee-mirror']['classification'])->toBe('NEEDS_MANUAL_REVIEW')
        ->and($records['employee-mirror']['related_coach_profile_ids'])->toBe(['coach-profile-1'])
        ->and($records['student-linked']['classification'])->toBe('VERIFIED_MIRROR')
        ->and($records['employee-linked']['classification'])->toBe('VERIFIED_MIRROR')
        ->and($records['student-new']['classification'])->toBe('READY_NEW_IDENTITY')
        ->and($records['employee-existing']['classification'])->toBe('READY_EXISTING_IDENTITY')
        ->and($records['no-phone']['classification'])->toBe('NO_PHONE')
        ->and($plan['summary']['proven_mirrored_profile_groups'])->toBe(1);
});

it('flags a phone-bearing profile when a shared user has a phone-less opposing profile', function (): void {
    $sources = [
        phoneSource([
            'source_id' => 'student-shared',
            'identity_key' => 'user:shared-user',
            'raw_phone' => '+14155552671',
        ]),
        phoneSource([
            'source_table' => 'employees',
            'source_id' => 'employee-shared',
            'identity_key' => 'user:shared-user',
            'raw_phone' => null,
        ]),
    ];

    $plan = app(PhoneBackfillPlanner::class)->plan($sources);
    $records = collect($plan['records'])->keyBy('source_id');

    expect($records['student-shared']['classification'])->toBe('NEEDS_MANUAL_REVIEW')
        ->and($records['employee-shared']['classification'])->toBe('NO_PHONE')
        ->and($plan['summary']['records_ready_for_backfill'])->toBe(0);
});

it('blocks ambiguous, invalid, tenant-contact, and duplicate guardian ownership while keeping HealthPartner ownership distinct', function (): void {
    $sources = [
        phoneSource(['source_id' => 'ambiguous', 'identity_key' => 'student:ambiguous', 'raw_phone' => '081234567890']),
        phoneSource(['source_id' => 'invalid', 'identity_key' => 'student:invalid', 'raw_phone' => 'not-a-phone']),
        phoneSource([
            'source_table' => 'tenants',
            'source_id' => 'tenant-1',
            'field' => 'phone',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '+12025550123',
            'identity_key' => 'tenant-organization:tenant-1',
            'ownership_clear' => false,
        ]),
        phoneSource([
            'source_table' => 'tenants',
            'source_id' => 'tenant-1',
            'field' => 'admin_contacts[0].number',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '+12025550123',
            'identity_key' => 'tenant-contact:tenant-1:0',
            'ownership_clear' => false,
        ]),
        phoneSource([
            'source_table' => 'health_partners',
            'source_id' => 'health-1',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '+14155552671',
            'identity_key' => 'health-partner:health-1',
            'ownership_clear' => true,
        ]),
        phoneSource([
            'source_table' => 'student_guardians',
            'source_id' => 'guardian-1',
            'raw_phone' => '+12125550100',
            'identity_key' => 'guardian:guardian-1',
        ]),
        phoneSource([
            'source_table' => 'student_guardians',
            'source_id' => 'guardian-2',
            'raw_phone' => '+1 (212) 555-0100',
            'identity_key' => 'guardian:guardian-2',
        ]),
    ];

    $plan = app(PhoneBackfillPlanner::class)->plan($sources);
    $records = collect($plan['records'])->keyBy('source_id');
    expect($records['ambiguous']['classification'])->toBe('AMBIGUOUS_REGION')
        ->and($records['invalid']['classification'])->toBe('INVALID_PHONE')
        ->and($records['tenant-1']['classification'])->toBe('DUPLICATE_CONFLICT')
        ->and($records['health-1']['classification'])->toBe('READY_NEW_IDENTITY')
        ->and($records['guardian-1']['classification'])->toBe('DUPLICATE_CONFLICT')
        ->and($records['guardian-2']['classification'])->toBe('DUPLICATE_CONFLICT')
        ->and($plan['summary']['duplicate_ownership_conflict_groups'])->toBe(2)
        ->and($plan['summary']['contacts_requiring_manual_classification'])->toBe(2);
});

it('reports a tenant organization and admin contact with the same phone as distinct-owner conflict', function (): void {
    $sources = [
        phoneSource([
            'source_table' => 'tenants',
            'source_id' => 'tenant-1',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '+6281234567890',
            'identity_key' => 'tenant-organization:tenant-1',
        ]),
        phoneSource([
            'source_table' => 'tenants',
            'source_id' => 'tenant-1',
            'field' => 'admin_contacts[0].number',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '+62 812 3456 7890',
            'identity_key' => 'tenant-contact:tenant-1:0',
            'ownership_clear' => false,
            'ownership_note' => 'Kontak admin memerlukan tinjauan manual.',
        ]),
    ];

    $plan = app(PhoneBackfillPlanner::class)->plan($sources);

    expect(collect($plan['records'])->pluck('classification')->all())
        ->toBe(['DUPLICATE_CONFLICT', 'DUPLICATE_CONFLICT'])
        ->and($plan['summary']['duplicate_ownership_conflict_groups'])->toBe(1)
        ->and($plan['summary']['proven_mirrored_profile_groups'])->toBe(0);
});

it('masks numbers and returns the same plan for the same input', function (): void {
    $source = phoneSource(['raw_phone' => '+16502530000']);
    $planner = app(PhoneBackfillPlanner::class);

    $firstPlan = $planner->plan([$source]);
    $secondPlan = $planner->plan([$source]);

    expect($firstPlan)->toBe($secondPlan)
        ->and($firstPlan['records'][0]['masked_phone'])->toBe('+*******0000')
        ->and(json_encode($firstPlan))->not->toContain('+16502530000');
});
