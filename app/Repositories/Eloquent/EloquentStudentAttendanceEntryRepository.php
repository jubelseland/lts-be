<?php

namespace App\Repositories\Eloquent;

use App\Models\StudentAttendanceEntry;
use App\Models\User;
use App\Repositories\Contracts\StudentAttendanceEntryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class EloquentStudentAttendanceEntryRepository implements StudentAttendanceEntryRepositoryInterface
{
    public function findByTenant(User $user, string $id): ?StudentAttendanceEntry
    {
        return StudentAttendanceEntry::query()
            ->where('student_attendance_entries.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with(['student', 'trainingSession.squad', 'recordedBy'])
            ->first();
    }

    public function findBySessionAndStudent(string $sessionId, string $studentId): ?StudentAttendanceEntry
    {
        return StudentAttendanceEntry::query()
            ->withoutGlobalScopes()
            ->where('training_session_id', $sessionId)
            ->where('student_id', $studentId)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $attributes): StudentAttendanceEntry
    {
        return StudentAttendanceEntry::query()->create($attributes)->load(['student', 'trainingSession.squad', 'recordedBy']);
    }

    public function update(StudentAttendanceEntry $entry, array $attributes): StudentAttendanceEntry
    {
        $entry->update($attributes);

        return $entry->refresh()->load(['student', 'trainingSession.squad', 'recordedBy']);
    }

    /** @return LengthAwarePaginator<int, StudentAttendanceEntry> */
    public function paginateForStudent(string $tenantId, string $studentId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->filteredQuery($tenantId, array_merge($filters, ['student_id' => $studentId]))
            ->with(['trainingSession.squad', 'recordedBy'])
            ->orderByDesc('checked_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return LengthAwarePaginator<int, StudentAttendanceEntry> */
    public function paginateForTenant(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->filteredQuery((string) $user->tenant_id, $filters)
            ->with(['student', 'trainingSession.squad', 'recordedBy'])
            ->orderByDesc('checked_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array<string, int> */
    public function statusCounts(string $tenantId, array $filters): array
    {
        $counts = $this->filteredQuery($tenantId, $filters)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $result = [];

        foreach (StudentAttendanceEntry::statuses() as $status) {
            $result[$status] = (int) ($counts[$status] ?? 0);
        }

        $result['total'] = array_sum($result);

        return $result;
    }

    /** @return array<string, int> */
    public function recordedCountsBySessionIds(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }

        return StudentAttendanceEntry::query()
            ->withoutGlobalScopes()
            ->whereIn('training_session_id', $sessionIds)
            ->selectRaw('training_session_id, count(*) as aggregate')
            ->groupBy('training_session_id')
            ->pluck('aggregate', 'training_session_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /** @return Collection<int, StudentAttendanceEntry> */
    public function forSession(string $sessionId): Collection
    {
        return StudentAttendanceEntry::query()
            ->withoutGlobalScopes()
            ->where('training_session_id', $sessionId)
            ->with('student')
            ->get();
    }

    /** @return LazyCollection<int, StudentAttendanceEntry> */
    public function lazyForExport(string $tenantId, array $filters): LazyCollection
    {
        return $this->filteredQuery($tenantId, $filters)
            ->with(['student', 'trainingSession.squad', 'recordedBy'])
            ->orderBy('checked_at')
            ->lazyById();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentAttendanceEntry>
     */
    private function filteredQuery(string $tenantId, array $filters): Builder
    {
        $query = StudentAttendanceEntry::query()
            ->withoutGlobalScopes()
            ->where('student_attendance_entries.tenant_id', $tenantId);

        if (isset($filters['student_id'])) {
            $query->where('student_id', $filters['student_id']);
        }

        if (isset($filters['squad_id'])) {
            $query->whereHas('trainingSession', function (Builder $session) use ($filters): void {
                $session->withoutGlobalScopes()->where('squad_id', $filters['squad_id']);
            });
        }

        if (isset($filters['training_session_id'])) {
            $query->where('training_session_id', $filters['training_session_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['from'])) {
            $query->whereHas('trainingSession', function (Builder $session) use ($filters): void {
                $session->withoutGlobalScopes()->whereDate('session_date', '>=', $filters['from']);
            });
        }

        if (isset($filters['to'])) {
            $query->whereHas('trainingSession', function (Builder $session) use ($filters): void {
                $session->withoutGlobalScopes()->whereDate('session_date', '<=', $filters['to']);
            });
        }

        return $query;
    }
}
