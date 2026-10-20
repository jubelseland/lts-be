<?php

use App\Models\AgeClass;
use App\Models\PromotionRun;
use App\Models\Role;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\AutomaticSquadPromotionService;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('automatic promotion command only runs on new year unless a year is supplied', function (): void {
    Carbon::setTestNow('2026-09-04');

    $this->artisan('squads:promote-automatically', ['--tenant' => $this->tenant->id])
        ->expectsOutput('Promotion tahunan hanya dijalankan pada 1 Januari. Gunakan --year untuk menjalankan tahun tertentu.')
        ->assertExitCode(0);

    Carbon::setTestNow();
});

test('automatic promotion command catches new year in tenant timezone', function (): void {
    TenantSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'timezone' => 'Asia/Makassar',
    ]);

    Carbon::setTestNow(Carbon::parse('2026-12-31 23:30:00', 'Asia/Makassar'));

    $this->artisan('squads:promote-automatically', [
        '--tenant' => $this->tenant->id,
        '--timezone' => 'Asia/Makassar',
    ])
        ->expectsOutput('Promotion tahunan hanya dijalankan pada 1 Januari. Gunakan --year untuk menjalankan tahun tertentu.')
        ->assertExitCode(0);

    expect(PromotionRun::query()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2027-01-01 00:30:00', 'Asia/Makassar'));

    $this->artisan('squads:promote-automatically', [
        '--tenant' => $this->tenant->id,
        '--timezone' => 'Asia/Makassar',
    ])
        ->assertExitCode(0);

    expect(PromotionRun::query()->where('tenant_id', $this->tenant->id)->whereDate('effective_date', '2027-01-01')->exists())->toBeTrue();

    Carbon::setTestNow();
});

test('automatic promotion transfers every active student in a team and is safe to rerun', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_auto', 'name' => 'Under 12']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_auto', 'name' => 'Under 13']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id, 'code' => 'tim_u12_auto']);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id, 'code' => 'tim_u13_auto']);
    $students = Student::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => '2014-01-02',
    ]);
    $students->each(fn (Student $student): StudentSquadMembership => StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $fromSquad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
        'starts_at' => '2026-01-01',
    ]));
    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);
    $service = app(AutomaticSquadPromotionService::class);
    $run = $service->runForYear($this->tenant, 2027);
    $retry = $service->runForYear($this->tenant, 2027);

    expect($run)->toBeInstanceOf(PromotionRun::class)
        ->and($run->promoted_count)->toBe(2)
        ->and($retry?->id)->toBe($run->id)
        ->and(StudentSquadMembership::query()->where('squad_id', $fromSquad->id)->where('status', StudentSquadMembership::STATUS_ACTIVE)->count())->toBe(0)
        ->and(StudentSquadMembership::query()->where('squad_id', $toSquad->id)->where('status', StudentSquadMembership::STATUS_ACTIVE)->count())->toBe(2)
        ->and(StudentSquadMembership::query()->where('squad_id', $toSquad->id)->where('source', StudentSquadMembership::SOURCE_PROMOTION)->count())->toBe(2)
        ->and(PromotionRun::query()->whereDate('effective_date', '2027-01-01')->count())->toBe(1);

    $u14 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 14, 'code' => 'u_14_auto', 'name' => 'Under 14']);
    $u14Squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $u14->id, 'code' => 'tim_u14_auto']);
    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $toSquad->id,
        'to_squad_id' => $u14Squad->id,
        'is_active' => true,
    ]);
    $nextRun = $service->runForYear($this->tenant, 2028);

    expect($nextRun?->promoted_count)->toBe(2)
        ->and(StudentSquadMembership::query()->where('squad_id', $u14Squad->id)->where('status', StudentSquadMembership::STATUS_ACTIVE)->count())->toBe(2);
});

test('automatic promotion skips a team without a valid higher age destination', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_skip', 'name' => 'Under 12']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->id, 'squad_id' => $fromSquad->id, 'status' => StudentSquadMembership::STATUS_ACTIVE]);
    $run = app(AutomaticSquadPromotionService::class)->runForYear($this->tenant, 2027);

    expect($run?->promoted_count)->toBe(0)
        ->and($run?->summary['skipped'])->toHaveCount(1)
        ->and(StudentSquadMembership::query()->where('student_id', $student->id)->where('status', StudentSquadMembership::STATUS_ACTIVE)->value('squad_id'))->toBe($fromSquad->id);
});

test('automatic promotion moves only students whose actual age matches the destination age', function (): void {
    Carbon::setTestNow('2026-09-04');

    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_actual_age', 'name' => 'Under 12']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_actual_age', 'name' => 'Under 13']);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id]);
    $eligibleStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => '2014-01-02']);
    $ineligibleStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'birth_date' => '2013-01-02']);

    foreach ([$eligibleStudent, $ineligibleStudent] as $student) {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'squad_id' => $fromSquad->id,
            'status' => StudentSquadMembership::STATUS_ACTIVE,
            'starts_at' => '2026-01-01',
        ]);
    }

    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);

    $run = app(AutomaticSquadPromotionService::class)->runForYear($this->tenant, 2027);

    expect($run?->promoted_count)->toBe(1)
        ->and(StudentSquadMembership::query()
            ->where('student_id', $eligibleStudent->id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->value('squad_id'))->toBe($toSquad->id)
        ->and(StudentSquadMembership::query()
            ->where('student_id', $ineligibleStudent->id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->value('squad_id'))->toBe($fromSquad->id)
        ->and($run?->summary['skipped'])->toContain([
            'student_id' => $ineligibleStudent->id,
            'reason' => 'student_age_invalid',
            'to_squad_id' => $toSquad->id,
        ]);
});
