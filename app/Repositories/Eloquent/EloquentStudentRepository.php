<?php

namespace App\Repositories\Eloquent;

use App\Models\Student;
use App\Models\User;
use App\Repositories\Contracts\StudentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentStudentRepository implements StudentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Student>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = Student::query()
            ->where('tenant_id', $user->tenant_id);

        if (isset($filters['status'])) {
            $query->where('player_status', $filters['status']);
        }

        [$column, $direction] = $this->parseSort($sort);

        return $query
            ->orderBy($column, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findAccessibleById(User $user, string $id): ?Student
    {
        $query = Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($id);

        if ($user->hasRole('siswa')) {
            $query->where('user_id', $user->getKey());
        }

        return $query->first();
    }

    public function findByTenant(User $user, string $id): ?Student
    {
        return Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->first();
    }

    public function findForUser(User $user): ?Student
    {
        return Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey())
            ->with(['guardians', 'user'])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Student
    {
        return Student::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Student $student, array $attributes): Student
    {
        $student->update($attributes);

        return $student->refresh();
    }

    public function delete(Student $student): void
    {
        $student->delete();
    }

    /**
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    private function parseSort(string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['created_at', 'name', 'birth_date', 'join_date', 'player_status'], true)) {
            $column = 'created_at';
            $direction = 'desc';
        }

        return [$column, $direction];
    }
}
