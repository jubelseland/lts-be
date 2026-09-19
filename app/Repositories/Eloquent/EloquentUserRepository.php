<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Support\EmailNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EloquentUserRepository implements UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = User::query()
            ->where('tenant_id', $user->tenant_id);

        [$column, $direction] = $this->parseSort($sort);

        return $query
            ->orderBy($column, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findByEmail(string $email): ?User
    {
        $email = EmailNormalizer::normalize($email) ?? '';

        return $this->authQuery()
            ->where('email', $email)
            ->first();
    }

    public function findByLogin(string $login): ?User
    {
        $login = str_contains($login, '@')
            ? (EmailNormalizer::normalize($login) ?? '')
            : Str::lower(trim($login));

        return $this->authQuery()
            ->where(function (Builder $query) use ($login): void {
                $query
                    ->where('email', $login)
                    ->orWhere('username', $login)
                    ->orWhereHas('student', function (Builder $studentQuery) use ($login): void {
                        $studentQuery->where('nisn', $login);
                    });
            })
            ->first();
    }

    private function authQuery(): Builder
    {
        return User::query()->with(['roles.permissions', 'student.user', 'student.guardians', 'employee.coachProfile.squads', 'coachProfile.squads']);
    }

    public function loadAuthContext(User $user): User
    {
        $user->load(['roles.permissions', 'student.user', 'student.guardians', 'employee.coachProfile.squads', 'coachProfile.squads']);

        return $user;
    }

    public function findByTenant(User $user, string $id): ?User
    {
        return User::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User
    {
        $user = new User;
        $user->forceFill($attributes);
        $user->save();

        return $user->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        $user->forceFill($attributes);
        $user->save();

        return $user->refresh();
    }

    /**
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    private function parseSort(string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['created_at', 'email'], true)) {
            $column = 'created_at';
            $direction = 'desc';
        }

        return [$column, $direction];
    }
}
