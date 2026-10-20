<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Repositories\Contracts\CoachSquadAssignmentRepositoryInterface;
use App\Repositories\Contracts\SquadMembershipRepositoryInterface;
use App\Repositories\Contracts\SquadRepositoryInterface;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SquadMembershipService
{
    public function __construct(
        private SquadMembershipRepositoryInterface $memberships,
        private SquadRepositoryInterface $squads,
        private CoachSquadAssignmentRepositoryInterface $assignments,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StudentSquadMembership>
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureManage($user, 'squad.view');

        return $this->memberships->paginateForTenant(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? '-starts_at'),
        );
    }

    public function find(User $user, string $id): StudentSquadMembership
    {
        $this->ensureManage($user, 'squad.student.assign');
        $membership = $this->memberships->findByTenant($user, $id);

        if ($membership === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Membership squad tidak ditemukan', 404);
        }

        return $membership;
    }

    /**
     * Assign a student to a squad when they do not already have an active team.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function assign(User $user, Student $student, Squad $squad, array $attributes): StudentSquadMembership
    {
        $this->ensureManage($user, 'squad.student.assign');
        $startsAt = Carbon::parse($attributes['starts_at'] ?? TenantTimezone::todayForUser($user)->toDateString());

        if ((string) $student->tenant_id !== (string) $user->tenant_id
            || (string) $squad->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Siswa atau squad tidak ditemukan', 404);
        }

        $studentAge = StudentAge::fromBirthDate($student->birth_date);
        $squad->loadMissing('ageClass');

        if ($studentAge === null || $squad->ageClass?->age !== $studentAge) {
            throw new ApiException('SQUAD_AGE_MISMATCH', 'Squad tidak sesuai dengan usia siswa', 422);
        }

        return DB::transaction(function () use ($student, $squad, $startsAt, $attributes): StudentSquadMembership {
            Student::query()
                ->where('tenant_id', $student->tenant_id)
                ->whereKey($student->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $active = $this->memberships->activeForStudent($student);

            if ($active !== null) {
                throw new ApiException('MEMBERSHIP_ALREADY_ACTIVE', 'Siswa sudah memiliki tim aktif', 409);
            }

            return $this->memberships->create([
                'tenant_id' => $squad->tenant_id,
                'student_id' => $student->getKey(),
                'squad_id' => $squad->getKey(),
                'starts_at' => $startsAt->toDateString(),
                'status' => StudentSquadMembership::STATUS_ACTIVE,
                'source' => StudentSquadMembership::SOURCE_MANUAL,
                'notes' => $attributes['notes'] ?? null,
            ]);
        });
    }

    /**
     * Assign multiple students to one squad after validating their tenant and age.
     *
     * @param  array<int, string>  $studentIds
     * @param  array<string, mixed>  $attributes
     */
    public function assignMany(User $user, Squad $squad, array $studentIds, array $attributes): int
    {
        $this->ensureManage($user, 'squad.student.assign');

        $studentIds = array_values(array_unique(array_map(static fn (string | int $id): string => (string) $id, $studentIds)));
        $students = Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereIn('id', $studentIds)
            ->get();

        if ($students->count() !== count($studentIds)) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Salah satu siswa tidak ditemukan', 404);
        }

        $squad->loadMissing('ageClass');
        $squadAge = $squad->ageClass?->age;

        if ($squadAge === null || $students->contains(fn (Student $student): bool => StudentAge::fromBirthDate($student->birth_date) !== $squadAge)) {
            throw new ApiException('SQUAD_AGE_MISMATCH', 'Tim tidak sesuai dengan usia salah satu siswa', 422);
        }

        return DB::transaction(function () use ($user, $squad, $students, $attributes): int {
            foreach ($students as $student) {
                $this->assign($user, $student, $squad, $attributes);
            }

            return $students->count();
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(User $user, string $id, array $attributes): StudentSquadMembership
    {
        $membership = $this->find($user, $id);

        if ($membership->status !== StudentSquadMembership::STATUS_ACTIVE && isset($attributes['status']) && $attributes['status'] === StudentSquadMembership::STATUS_ACTIVE) {
            throw new ApiException('MEMBERSHIP_ALREADY_CLOSED', 'Membership yang sudah ditutup tidak dapat diaktifkan kembali', 409);
        }

        if (isset($attributes['ends_at']) && Carbon::parse($attributes['ends_at'])->lt($membership->starts_at)) {
            throw new ApiException('MEMBERSHIP_INVALID_RANGE', 'Tanggal selesai tidak boleh mendahului tanggal mulai', 422);
        }

        if (isset($attributes['ends_at']) && ! isset($attributes['status'])) {
            $attributes['status'] = StudentSquadMembership::STATUS_ENDED;
        }

        return $this->memberships->update($membership, $attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function assignCoach(User $user, array $attributes): CoachSquadAssignment
    {
        $this->ensureManage($user, 'squad.coach.assign');

        $squad = Squad::query()->whereKey($attributes['squad_id'])->first();

        if ($squad === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad tidak ditemukan', 404);
        }

        $coachProfile = CoachProfile::query()->whereKey($attributes['coach_profile_id'])->first();

        if ($coachProfile === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Profil pelatih tidak ditemukan', 404);
        }

        if ((string) $squad->tenant_id !== (string) $user->tenant_id
            || (string) $coachProfile->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad atau profil pelatih tidak ditemukan', 404);
        }

        return DB::transaction(function () use ($user, $squad, $coachProfile, $attributes): CoachSquadAssignment {
            Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($squad->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->assignments->activeAssignmentFor((string) $squad->getKey(), (string) $coachProfile->getKey()) !== null) {
                throw new ApiException('COACH_ALREADY_ASSIGNED', 'Pelatih ini sudah aktif pada squad tersebut', 409);
            }

            if ($this->assignments->activeForSquad((string) $squad->getKey()) !== null) {
                throw new ApiException('SQUAD_COACH_EXISTS', 'Tim ini sudah memiliki pelatih aktif. Gunakan fitur Ubah Pelatih.', 409);
            }

            CoachProfile::query()
                ->whereKey($coachProfile->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (CoachSquadAssignment::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('coach_profile_id', $coachProfile->getKey())
                ->active()
                ->exists()) {
                throw new ApiException('COACH_ALREADY_ASSIGNED', 'Pelatih ini sudah memiliki tim aktif', 409);
            }

            if (($attributes['assignment_type'] ?? CoachSquadAssignment::TYPE_HEAD) !== CoachSquadAssignment::TYPE_HEAD) {
                throw new ApiException('COACH_ASSIGNMENT_TYPE_INVALID', 'Setiap tim hanya dapat memiliki satu pelatih utama', 422);
            }

            return $this->assignments->create([
                'tenant_id' => $squad->tenant_id,
                'squad_id' => $squad->getKey(),
                'coach_profile_id' => $coachProfile->getKey(),
                'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
                'starts_at' => $attributes['starts_at'] ?? TenantTimezone::todayForUser($user)->toDateString(),
                'ends_at' => $attributes['ends_at'] ?? null,
            ]);
        });
    }

    /** @param array<string, mixed> $attributes */
    public function replaceCoach(User $user, CoachSquadAssignment $assignment, array $attributes): CoachSquadAssignment
    {
        $this->ensureManage($user, 'squad.coach.assign');

        $currentAssignment = CoachSquadAssignment::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($assignment->getKey())
            ->where('is_active', true)
            ->first();

        if ($currentAssignment === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Assignment coach aktif tidak ditemukan', 404);
        }

        $coachProfile = CoachProfile::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($attributes['coach_profile_id'] ?? null)
            ->first();

        if ($coachProfile === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Profil pelatih tidak ditemukan', 404);
        }

        if ((string) $coachProfile->getKey() === (string) $currentAssignment->coach_profile_id) {
            throw new ApiException('COACH_ALREADY_ASSIGNED', 'Pelatih ini sudah aktif pada tim tersebut', 409);
        }

        $startsAt = Carbon::parse($attributes['starts_at'] ?? TenantTimezone::todayForUser($user)->toDateString());

        if ($startsAt->lt($currentAssignment->starts_at)) {
            throw new ApiException('COACH_ASSIGNMENT_INVALID_RANGE', 'Tanggal mulai pengganti tidak boleh mendahului tanggal mulai pelatih sebelumnya', 422);
        }

        return DB::transaction(function () use ($user, $currentAssignment, $coachProfile, $startsAt): CoachSquadAssignment {
            Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($currentAssignment->squad_id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeAssignment = $this->assignments->activeForSquad((string) $currentAssignment->squad_id);

            if ($activeAssignment === null || (string) $activeAssignment->getKey() !== (string) $currentAssignment->getKey()) {
                throw new ApiException('SQUAD_COACH_CHANGED', 'Pelatih tim sudah berubah. Muat ulang halaman lalu coba lagi.', 409);
            }

            $currentAssignment->update([
                'is_active' => false,
                'ends_at' => $startsAt->toDateString(),
            ]);

            return $this->assignments->create([
                'tenant_id' => $user->tenant_id,
                'squad_id' => $currentAssignment->squad_id,
                'coach_profile_id' => $coachProfile->getKey(),
                'assignment_type' => CoachSquadAssignment::TYPE_HEAD,
                'starts_at' => $startsAt->toDateString(),
                'ends_at' => null,
            ]);
        });
    }

    public function endCoachAssignment(User $user, string $id): CoachSquadAssignment
    {
        $this->ensureManage($user, 'squad.coach.end_assignment');

        $assignment = CoachSquadAssignment::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->first();

        if ($assignment === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Assignment coach tidak ditemukan', 404);
        }

        $assignment->update(['is_active' => false, 'ends_at' => TenantTimezone::todayForUser($user)->toDateString()]);

        return $assignment->refresh();
    }

    private function ensureManage(User $user, string $permission): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }

        if (! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola squad', 403);
        }
    }
}
