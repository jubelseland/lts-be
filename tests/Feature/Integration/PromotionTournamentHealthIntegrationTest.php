<?php

use App\Actions\Promotion\ExecutePromotion;
use App\Actions\Promotion\PreviewPromotion;
use App\Actions\Training\SaveTrainingPeriod;
use App\Exceptions\ApiException;
use App\Models\AchievementType;
use App\Models\AgeClass;
use App\Models\CoachSquadAssignment;
use App\Models\Injury;
use App\Models\PlayerAchievement;
use App\Models\PromotionRun;
use App\Models\Role;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\PlayerReportService;
use App\Services\SquadMembershipService;
use App\Services\TrainingSessionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('promotion preview and execute move a student exactly once and preserve one active membership', function (): void {
    $fromAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12]);
    $toAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13]);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $fromAge->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $toAge->id]);
    $student = Student::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $fromSquad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
        'starts_at' => '2026-01-01',
    ]);
    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);

    $preview = app(PreviewPromotion::class)($this->admin, []);
    $run = app(ExecutePromotion::class)($this->admin, [
        'effective_date' => '2027-01-01',
        'idempotency_key' => 'phase-12-promotion',
    ]);
    $retry = app(ExecutePromotion::class)($this->admin, [
        'effective_date' => '2027-01-01',
        'idempotency_key' => 'phase-12-promotion',
    ]);

    expect(collect($preview)->firstWhere('student_id', $student->id)['status'])->toBe('ready')
        ->and($run->promoted_count)->toBe(1)
        ->and($retry->id)->toBe($run->id)
        ->and(PromotionRun::query()->where('idempotency_key', 'phase-12-promotion')->count())->toBe(1)
        ->and(StudentSquadMembership::query()->where('student_id', $student->id)->where('status', 'active')->count())->toBe(1)
        ->and(StudentSquadMembership::query()->where('student_id', $student->id)->where('status', 'active')->value('squad_id'))->toBe($toSquad->id)
        ->and(StudentSquadMembership::query()->where('student_id', $student->id)->where('status', 'active')->value('source'))->toBe(StudentSquadMembership::SOURCE_PROMOTION);

    $foreignSquad = Squad::factory()->create();
    expect(fn (): mixed => app(ExecutePromotion::class)($this->admin, [
        'effective_date' => '2027-01-01',
        'idempotency_key' => 'phase-12-foreign-promotion',
        'overrides' => [['student_id' => $student->id, 'squad_id' => $foreignSquad->id]],
    ]))->toThrow(ApiException::class);
});

test('tournament roster owns tournament session eligibility and enforces XOR session owner', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $tournament = Tournament::factory()->create(['tenant_id' => $this->tenant->id]);
    $ownerSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $team = TournamentTeam::factory()->create(['tenant_id' => $this->tenant->id, 'tournament_id' => $tournament->id, 'squad_id' => $ownerSquad->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    TournamentRoster::factory()->create([
        'tenant_id' => $this->tenant->id,
        'tournament_team_id' => $team->id,
        'student_id' => $student->student->id,
        'assigned_by' => $this->admin->id,
    ]);
    $template = TrainingScheduleTemplate::factory()->forTournamentTeam()->create([
        'tenant_id' => $this->tenant->id,
        'tournament_team_id' => $team->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDay()->toDateString(),
        'day_of_week' => now()->dayOfWeekIso,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'schedule_template_id' => $template->id,
        'squad_id' => null,
        'tournament_team_id' => $team->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'training_period_id' => null,
    ]);
    $service = app(TrainingSessionService::class);

    expect(fn (): TrainingSession => $service->create($this->admin, [
        'squad_id' => $team->squad_id,
        'tournament_team_id' => $team->id,
        'session_date' => now()->addDay()->toDateString(),
        'start_time' => '16:00',
        'end_time' => '18:00',
    ]))->toThrow(ApiException::class);

    $studentToken = $student->createToken('phase-12-tournament')->plainTextToken;
    $this->withToken($studentToken)
        ->getJson('/api/v1/pwa/student/sessions/' . $session->id)
        ->assertOk();

    expect($session->squad_id)->toBeNull()
        ->and($session->tournament_team_id)->toBe($team->id);
});

test('report achievement and health referral remain tenant and student scoped', function (): void {
    Storage::fake('s3');
    $studentA = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $studentB = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $period = TrainingPeriod::factory()->create(['tenant_id' => $this->tenant->id]);
    $report = app(PlayerReportService::class)->create($this->admin, [
        'student_id' => $studentA->student->id,
        'training_period_id' => $period->id,
        'average_score' => 88.5,
        'file' => UploadedFile::fake()->create('report.pdf', 32, 'application/pdf'),
    ]);
    $achievementType = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);
    $achievement = PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentA->student->id,
        'achievement_type_id' => $achievementType->id,
    ]);
    $injury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentA->student->id,
        'status' => 'approved',
    ]);
    $studentAToken = $studentA->createToken('phase-12-health')->plainTextToken;
    $studentBToken = $studentB->createToken('phase-12-health')->plainTextToken;

    $this->withToken($studentAToken)
        ->getJson('/api/v1/pwa/student/reports/' . $report->id)
        ->assertOk()
        ->assertJsonMissingPath('data.average_score')
        ->assertJsonPath('data.file_path', fn (mixed $filePath): bool => is_string($filePath) && str_starts_with($filePath, 'http'));
    $this->app['auth']->forgetGuards();
    $this->withToken($studentAToken)->getJson('/api/v1/pwa/student/achievements/' . $achievement->id)->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($studentAToken)->getJson('/api/v1/pwa/student/injuries/' . $injury->id)->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($studentBToken)->getJson('/api/v1/pwa/student/reports/' . $report->id)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($studentBToken)->getJson('/api/v1/pwa/student/injuries/' . $injury->id)->assertNotFound();

    expect($report->average_score)->toBe('88.50')
        ->and($report->file_path)->not->toContain('report.pdf')
        ->and($injury->refresh()->status)->toBe('approved');
});

test('head coach and active training period invariants remain deterministic on repeated writes', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachA = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $coachB = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $assignments = app(SquadMembershipService::class);
    $attributes = ['squad_id' => $squad->id, 'assignment_type' => CoachSquadAssignment::TYPE_HEAD, 'starts_at' => '2026-01-01'];

    $assignments->assignCoach($this->admin, [...$attributes, 'coach_profile_id' => $coachA->coachProfile->id]);

    expect(fn (): mixed => $assignments->assignCoach($this->admin, [...$attributes, 'coach_profile_id' => $coachB->coachProfile->id]))->toThrow(ApiException::class);

    expect(fn (): mixed => $assignments->assignCoach($this->admin, [
        ...$attributes,
        'coach_profile_id' => $coachB->coachProfile->id,
        'assignment_type' => CoachSquadAssignment::TYPE_ASSISTANT,
    ]))->toThrow(ApiException::class, 'sudah memiliki pelatih aktif');

    $replacement = $assignments->replaceCoach($this->admin, $squad->coachAssignments()->firstOrFail(), [
        'coach_profile_id' => $coachB->coachProfile->id,
        'starts_at' => '2026-02-01',
    ]);
    expect($replacement->coach_profile_id)->toBe($coachB->coachProfile->id)
        ->and(CoachSquadAssignment::query()->where('squad_id', $squad->id)->where('is_active', true)->count())->toBe(1)
        ->and(CoachSquadAssignment::query()->where('squad_id', $squad->id)->where('is_active', false)->count())->toBe(1);

    $savePeriod = app(SaveTrainingPeriod::class);
    $first = $savePeriod($this->admin, [
        'name' => 'Period 2026',
        'start_date' => '2026-01-01',
        'end_date' => '2026-06-30',
        'is_active' => true,
    ]);
    $second = $savePeriod($this->admin, [
        'name' => 'Period 2027',
        'start_date' => '2027-01-01',
        'end_date' => '2027-06-30',
        'is_active' => true,
    ]);

    expect($first->refresh()->is_active)->toBeFalse()
        ->and($second->refresh()->is_active)->toBeTrue()
        ->and(TrainingPeriod::query()->where('tenant_id', $this->tenant->id)->where('is_active', true)->count())->toBe(1)
        ->and(fn (): mixed => $savePeriod($this->admin, [
            'name' => 'Overlapping Period',
            'start_date' => '2027-01-01',
            'end_date' => '2027-08-31',
            'is_active' => false,
        ]))->toThrow(ApiException::class, 'Tanggal mulai 01/01/2027 masih masuk ke periode "Period 2027" (01/01/2027 sampai 30/04/2027). Pilih tanggal mulai setelah 01/05/2027.');
});

test('a coach can only be assigned to one active squad', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $anotherSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $assignments = app(SquadMembershipService::class);

    $assignments->assignCoach($this->admin, [
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
    ]);

    expect(fn (): mixed => $assignments->assignCoach($this->admin, [
        'squad_id' => $anotherSquad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
    ]))->toThrow(ApiException::class, 'sudah memiliki tim aktif');
});

test('a coach with an ended assignment can be assigned to another squad', function (): void {
    $previousSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $newSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);

    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $previousSquad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'is_active' => true,
        'starts_at' => '2026-01-01',
        'ends_at' => '2026-02-01',
    ]);

    expect(CoachSquadAssignment::query()->active()->where('coach_profile_id', $coach->coachProfile->id)->exists())->toBeFalse();

    $assignment = app(SquadMembershipService::class)->assignCoach($this->admin, [
        'squad_id' => $newSquad->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
    ]);

    expect($assignment->coach_profile_id)->toBe($coach->coachProfile->id);
});
