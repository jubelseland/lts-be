<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Http\Request;

final class ActorContextResolver
{
    public function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException('UNAUTHENTICATED', 'Anda belum login', 401);
        }

        return $user;
    }

    public function tenantId(User $user): string
    {
        if ($user->tenant_id === null) {
            throw new ApiException('TENANT_ACCESS_DENIED', 'Akun belum terhubung ke tenant', 403);
        }

        return (string) $user->tenant_id;
    }

    public function requestedActiveActor(Request $request): ?string
    {
        $value = $request->input('active_actor') ?? $request->header('X-Active-Actor');

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! in_array($value, ['student', 'coach', 'employee'], true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Actor context tidak valid', 422);
        }

        $user = $request->user();

        if (! $user instanceof User || ! in_array($value, $this->contexts($user), true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Actor context tidak dimiliki user', 422);
        }

        return $value;
    }

    public function assertActiveActor(Request $request, User $user, string $actor): void
    {
        $activeActor = $this->requestedActiveActor($request);

        if ($activeActor === null && count($this->contexts($user)) > 1) {
            throw new ApiException('ACTIVE_ACTOR_REQUIRED', 'Pilih active actor terlebih dahulu', 422);
        }

        if ($activeActor !== null && $activeActor !== $actor) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Endpoint tidak sesuai active actor', 422);
        }
    }

    /**
     * @return list<string>
     */
    public function contexts(User $user): array
    {
        $contexts = [];

        if ($user->student !== null) {
            $contexts[] = 'student';
        }

        if ($user->coachProfile !== null && $user->hasRole('pelatih')) {
            $contexts[] = 'coach';
        }

        if ($user->employee?->tenant_id === $user->tenant_id
            && ($user->hasRole('admin') || $user->roles()->where('roles.is_system', false)->exists())) {
            $contexts[] = 'employee';
        }

        return $contexts;
    }
}
