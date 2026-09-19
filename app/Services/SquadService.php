<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Squad;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Repositories\Contracts\SquadRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SquadService
{
    public function __construct(
        private SquadRepositoryInterface $squads,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Squad>
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureTenant($user);
        $this->ensureCanView($user);

        if ($user->hasRole('pelatih') && ! $user->hasRole('admin')) {
            $filters['coach_profile_id'] = $user->coachProfile?->getKey();
        }

        return $this->squads->paginateForTenant(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? 'name'),
        );
    }

    public function find(User $user, string $id): Squad
    {
        $this->ensureTenant($user);
        $this->ensureCanView($user);
        $squad = $this->squads->findByTenant($user, $id);

        if ($squad === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad tidak ditemukan', 404);
        }

        $this->ensureCoachScope($user, $squad);

        return $squad;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StudentSquadMembership>
     */
    public function players(User $user, string $id, array $filters): LengthAwarePaginator
    {
        $squad = $this->find($user, $id);

        if (! $user->can('viewPlayers', $squad)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat roster squad', 403);
        }

        return $this->squads->playersForSquad($squad, (int) ($filters['per_page'] ?? 25));
    }

    /**
     * Squad history of the signed in student account.
     *
     * @return Collection<int, StudentSquadMembership>
     */
    public function forStudentAccount(User $user): Collection
    {
        $this->ensureTenant($user);

        $student = $user->student;

        if ($student === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Akun ini tidak terhubung dengan data siswa', 404);
        }

        return $student->squadMemberships()
            ->with('squad')
            ->orderByDesc('starts_at')
            ->get();
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }
    }

    private function ensureCanView(User $user): void
    {
        if (! $user->can('viewAny', Squad::class)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat data squad', 403);
        }
    }

    private function ensureCoachScope(User $user, Squad $squad): void
    {
        if (! $user->hasRole('pelatih') || $user->hasRole('admin')) {
            return;
        }

        $inScope = $user->coachProfile?->squadAssignments()
            ->active()
            ->where('squad_id', $squad->getKey())
            ->exists() ?? false;

        if (! $inScope) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad tidak ditemukan', 404);
        }
    }
}
