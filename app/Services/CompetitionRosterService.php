<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\Student;
use App\Models\TournamentTeam;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionRosterService
{
    public function __construct(private readonly CompetitionRosterEligibilityService $eligibility) {}

    public function addStudent(CompetitionEntry $entry, Student $student, LtsUser $actor, ?int $jerseyNumber = null): CompetitionRoster
    {
        $this->authorize($actor, 'rosters.manage');

        return DB::transaction(function () use ($entry, $student, $actor, $jerseyNumber): CompetitionRoster {
            $lockedEntry = CompetitionEntry::query()->lockForUpdate()->with('tournamentTeam')->whereKey((string) $entry->getKey())->firstOrFail();

            if ($lockedEntry->tournament_team_id === null || $lockedEntry->tenant_id === null) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Roster siswa hanya dapat dikelola melalui tim turnamen SSB.']);
            }

            $lockedStudent = Student::query()->lockForUpdate()->whereKey((string) $student->getKey())->firstOrFail();

            if ((string) $lockedStudent->tenant_id !== (string) $lockedEntry->tenant_id
                || ! $lockedEntry->tournamentTeam?->rosters()->where('student_id', $lockedStudent->getKey())->exists()) {
                throw ValidationException::withMessages(['student_id' => 'Pilih siswa yang tercatat pada roster tim turnamen peserta.']);
            }

            return $this->add($lockedEntry, $lockedStudent, $actor, $jerseyNumber);
        });
    }

    public function add(CompetitionEntry $entry, Student $student, LtsUser $actor, ?int $jerseyNumber = null): CompetitionRoster
    {
        $this->authorize($actor, 'rosters.manage');
        $competitionId = $entry->category()->value('competition_id');

        try {
            return DB::transaction(function () use ($competitionId, $entry, $student, $jerseyNumber): CompetitionRoster {
                $lockedEntry = CompetitionEntry::query()->lockForUpdate()->with(['category.competition', 'tournamentTeam'])->whereKey((string) $entry->getKey())->firstOrFail();
                Competition::query()->lockForUpdate()->whereKey((string) $competitionId)->firstOrFail();
                $this->lockParticipant($lockedEntry);
                CompetitionCategory::query()->lockForUpdate()->whereKey($lockedEntry->competition_category_id)->firstOrFail();
                $lockedStudent = Student::query()->lockForUpdate()->whereKey((string) $student->getKey())->firstOrFail();
                $this->assertEligible($this->eligibility->check($lockedEntry, $lockedStudent));
                $this->validateJerseyNumber($jerseyNumber);

                $alreadyRegistered = CompetitionRoster::query()
                    ->where('competition_entry_id', $lockedEntry->getKey())
                    ->where('student_id', $lockedStudent->getKey())
                    ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                    ->exists();

                if ($alreadyRegistered) {
                    throw ValidationException::withMessages(['student_id' => 'Siswa sudah terdaftar pada roster tim ini.']);
                }

                return CompetitionRoster::query()->create([
                    'competition_entry_id' => $lockedEntry->getKey(),
                    'student_id' => $lockedStudent->getKey(),
                    'jersey_number' => $jerseyNumber,
                ]);
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'competition_rosters_one_active_student_per_entry')) {
                throw ValidationException::withMessages(['student_id' => 'Siswa sudah terdaftar pada roster tim ini.']);
            }

            throw $exception;
        }
    }

    public function verify(CompetitionRoster $roster, LtsUser $actor, ?string $notes = null): CompetitionRoster
    {
        $this->authorize($actor, 'rosters.verify');
        $entryId = $roster->competition_entry_id;
        $competitionId = $roster->entry()->with('category')->firstOrFail()->category->competition_id;

        return DB::transaction(function () use ($entryId, $competitionId, $roster, $actor, $notes): CompetitionRoster {
            $lockedEntry = CompetitionEntry::query()->lockForUpdate()->whereKey($entryId)->firstOrFail();
            Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $this->lockParticipant($lockedEntry);
            CompetitionCategory::query()->lockForUpdate()->whereKey($lockedEntry->competition_category_id)->firstOrFail();
            $record = CompetitionRoster::query()->lockForUpdate()->with(['entry.category.competition', 'entry.tournamentTeam', 'student'])->whereKey((string) $roster->getKey())->firstOrFail();
            Student::query()->lockForUpdate()->whereKey($record->student_id)->firstOrFail();
            $this->requireStatus($record, CompetitionRosterStatus::Pending);
            $this->requireApprovedEntry($record->entry);
            $result = $this->eligibility->check($record->entry, $record->student, $record);
            $this->assertEligible($result);

            $record->forceFill([
                'status' => CompetitionRosterStatus::Verified,
                'reviewed_at' => now(),
                'reviewed_by_lts_user_id' => $actor->getKey(),
                'verification_notes' => $notes,
            ]);
            $record->authorizeLifecycleTransition();
            $record->save();

            return $record->refresh()->load(['student', 'reviewer']);
        });
    }

    public function verifyPendingForEntryApproval(CompetitionEntry $entry, LtsUser $reviewer): void
    {
        if ($entry->status !== CompetitionEntryStatus::Approved) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Roster hanya dapat diverifikasi otomatis setelah pendaftaran disetujui.']);
        }

        DB::transaction(function () use ($entry, $reviewer): void {
            $lockedEntry = CompetitionEntry::query()
                ->lockForUpdate()
                ->with(['category.competition', 'tenant', 'tournamentTeam'])
                ->whereKey((string) $entry->getKey())
                ->firstOrFail();

            $rosters = CompetitionRoster::query()
                ->lockForUpdate()
                ->where('competition_entry_id', $lockedEntry->getKey())
                ->where('status', CompetitionRosterStatus::Pending)
                ->orderBy('id')
                ->get();

            foreach ($rosters as $roster) {
                $student = Student::query()->lockForUpdate()->whereKey((string) $roster->student_id)->firstOrFail();
                $result = $this->eligibility->check($lockedEntry, $student, $roster);
                $this->assertEligible($result);

                $roster->forceFill([
                    'status' => CompetitionRosterStatus::Verified,
                    'reviewed_at' => now(),
                    'reviewed_by_lts_user_id' => $reviewer->getKey(),
                    'verification_notes' => 'Diverifikasi otomatis saat pendaftaran kompetisi disetujui.',
                ]);
                $roster->authorizeLifecycleTransition();
                $roster->save();
            }
        });
    }

    public function reject(CompetitionRoster $roster, LtsUser $actor, string $reason): CompetitionRoster
    {
        $this->authorize($actor, 'rosters.verify');
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Alasan penolakan wajib diisi.']);
        }

        $entryId = $roster->competition_entry_id;
        $competitionId = $roster->entry()->with('category')->firstOrFail()->category->competition_id;

        return DB::transaction(function () use ($entryId, $competitionId, $roster, $actor, $reason): CompetitionRoster {
            CompetitionEntry::query()->lockForUpdate()->whereKey($entryId)->firstOrFail();
            Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $record = CompetitionRoster::query()->lockForUpdate()->with('entry.category')->whereKey((string) $roster->getKey())->firstOrFail();
            $this->requireStatus($record, CompetitionRosterStatus::Pending);
            $this->requireApprovedEntry($record->entry);
            $this->assertRegistrationPhase($record->entry->category->competition);
            $record->forceFill([
                'status' => CompetitionRosterStatus::Rejected,
                'rejection_reason' => $reason,
                'reviewed_at' => now(),
                'reviewed_by_lts_user_id' => $actor->getKey(),
            ]);
            $record->authorizeLifecycleTransition();
            $record->save();
            app(SsbWorkflowNotificationService::class)->competitionRosterRemoved((string) $record->getKey());

            return $record;
        });
    }

    public function withdraw(CompetitionRoster $roster, LtsUser $actor, string $reason): CompetitionRoster
    {
        $this->authorize($actor, 'rosters.manage');
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['withdrawal_reason' => 'Alasan penarikan wajib diisi.']);
        }

        $entryId = $roster->competition_entry_id;
        $competitionId = $roster->entry()->with('category')->firstOrFail()->category->competition_id;

        return DB::transaction(function () use ($entryId, $competitionId, $roster, $actor, $reason): CompetitionRoster {
            CompetitionEntry::query()->lockForUpdate()->whereKey($entryId)->firstOrFail();
            $competition = Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $record = CompetitionRoster::query()->lockForUpdate()->with('entry')->whereKey((string) $roster->getKey())->firstOrFail();

            if (! in_array($record->status, [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified], true)) {
                throw ValidationException::withMessages(['status' => 'Roster ini tidak dapat ditarik lagi.']);
            }

            $this->requireApprovedEntry($record->entry);
            $this->assertRegistrationPhase($competition);
            app(MatchLineupService::class)->assertRosterCanWithdraw($record);
            $record->forceFill([
                'status' => CompetitionRosterStatus::Withdrawn,
                'withdrawn_at' => now(),
                'withdrawn_by_lts_user_id' => $actor->getKey(),
                'withdrawal_reason' => $reason,
            ]);
            $record->authorizeLifecycleTransition();
            $record->save();
            app(SsbWorkflowNotificationService::class)->competitionRosterRemoved((string) $record->getKey());

            return $record;
        });
    }

    private function assertEligible(CompetitionRosterEligibilityResult $result, string $field = 'student_id'): void
    {
        if (! $result->eligible) {
            throw ValidationException::withMessages([$field => implode(' ', $result->failureMessages())]);
        }
    }

    private function assertRegistrationPhase(Competition $competition): void
    {
        if ($competition->status !== CompetitionStatus::Registration) {
            throw ValidationException::withMessages(['status' => 'Roster hanya dapat diubah selama masa pendaftaran kompetisi.']);
        }
    }

    private function authorize(LtsUser $actor, string $permission): void
    {
        if (! $actor->is_active || ! $actor->hasPermission($permission)) {
            abort(403);
        }
    }

    private function requireStatus(CompetitionRoster $roster, CompetitionRosterStatus $status): void
    {
        if ($roster->status !== $status) {
            throw ValidationException::withMessages(['status' => 'Status roster sudah berubah atau tidak mendukung tindakan ini.']);
        }
    }

    private function requireApprovedEntry(CompetitionEntry $entry): void
    {
        if ($entry->status !== CompetitionEntryStatus::Approved) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Roster hanya dapat diproses untuk peserta yang disetujui.']);
        }
    }

    private function validateJerseyNumber(?int $number): void
    {
        if ($number !== null && ($number < 1 || $number > 99)) {
            throw ValidationException::withMessages(['jersey_number' => 'Nomor punggung harus antara 1 dan 99.']);
        }
    }

    private function lockParticipant(CompetitionEntry $entry): void
    {
        if ($entry->tournament_team_id !== null) {
            TournamentTeam::query()->lockForUpdate()
                ->where('tenant_id', $entry->tenant_id)
                ->whereKey($entry->tournament_team_id)
                ->firstOrFail();

            return;
        }

        throw ValidationException::withMessages(['tournament_team_id' => 'Pendaftaran wajib menggunakan Tim Kompetisi SSB.']);
    }
}
