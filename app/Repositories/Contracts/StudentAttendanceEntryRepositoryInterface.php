<?php

namespace App\Repositories\Contracts;

use App\Models\StudentAttendanceEntry;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

interface StudentAttendanceEntryRepositoryInterface
{
    public function findByTenant(User $user, string $id): ?StudentAttendanceEntry;

    public function findBySessionAndStudent(string $sessionId, string $studentId): ?StudentAttendanceEntry;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): StudentAttendanceEntry;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(StudentAttendanceEntry $entry, array $attributes): StudentAttendanceEntry;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StudentAttendanceEntry>
     */
    public function paginateForStudent(string $tenantId, string $studentId, array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StudentAttendanceEntry>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function statusCounts(string $tenantId, array $filters): array;

    /**
     * @param  list<string>  $sessionIds
     * @return array<string, int>
     */
    public function recordedCountsBySessionIds(array $sessionIds): array;

    /** @return Collection<int, StudentAttendanceEntry> */
    public function forSession(string $sessionId): Collection;

    /**
     * @param  array<string, mixed>  $filters
     * @return LazyCollection<int, StudentAttendanceEntry>
     */
    public function lazyForExport(string $tenantId, array $filters): LazyCollection;
}
