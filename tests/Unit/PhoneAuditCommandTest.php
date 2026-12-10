<?php

use App\Services\PhoneConflictAuditSourceReader;

it('prints global phone audit collisions with masked phones and stable source ids', function (): void {
    $reader = Mockery::mock(PhoneConflictAuditSourceReader::class);
    $reader->shouldReceive('read')->once()->andReturn([
        [
            'source_table' => 'students',
            'source_id' => 'student-1',
            'field' => 'phone',
            'tenant_id' => 'tenant-1',
            'raw_phone' => '081234567890',
            'identity_key' => 'student:student-1',
            'ownership_confidence' => 'confirmed',
        ],
        [
            'source_table' => 'student_guardians',
            'source_id' => 'guardian-1',
            'field' => 'phone',
            'tenant_id' => 'tenant-2',
            'raw_phone' => '+6281234567890',
            'identity_key' => 'guardian:guardian-1',
            'ownership_confidence' => 'review',
        ],
    ]);
    $this->app->instance(PhoneConflictAuditSourceReader::class, $reader);

    $this->artisan('phones:audit-global', ['--region' => 'ID'])
        ->expectsOutputToContain('Nonempty: 2')
        ->expectsOutputToContain('NEEDS_REVIEW')
        ->expectsOutputToContain('students#student-1')
        ->expectsOutputToContain('student_guardians#guardian-1')
        ->doesntExpectOutputToContain('+6281234567890')
        ->assertExitCode(0);
});

it('rejects an invalid audit region without reading any phone rows', function (): void {
    $reader = Mockery::mock(PhoneConflictAuditSourceReader::class);
    $reader->shouldNotReceive('read');
    $this->app->instance(PhoneConflictAuditSourceReader::class, $reader);

    $this->artisan('phones:audit-global', ['--region' => 'ZZ'])
        ->expectsOutputToContain('Region tidak valid')
        ->assertExitCode(1);
});
