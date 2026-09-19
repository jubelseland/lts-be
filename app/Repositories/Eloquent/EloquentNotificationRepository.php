<?php

namespace App\Repositories\Eloquent;

use App\Models\Notification;
use App\Models\User;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentNotificationRepository implements NotificationRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Notification>
     */
    public function paginateForUser(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return $this->accessibleQuery($user)
            ->when(isset($filters['read']), function (Builder $query) use ($filters): Builder {
                return $filters['read']
                    ? $query->whereNotNull('read_at')
                    : $query->whereNull('read_at');
            })
            ->when(isset($filters['status']), function (Builder $query) use ($filters): Builder {
                return $filters['status'] === 'read'
                    ? $query->whereNotNull('read_at')
                    : $query->whereNull('read_at');
            })
            ->orderBy('created_at', $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForUser(User $user, string $id): ?Notification
    {
        return $this->accessibleQuery($user)->whereKey($id)->first();
    }

    public function markAsRead(Notification $notification): void
    {
        $notification->forceFill(['read_at' => now()])->save();
    }

    public function unreadCount(User $user): int
    {
        return $this->accessibleQuery($user)
            ->whereNull('read_at')
            ->count();
    }

    public function markAllAsRead(User $user): int
    {
        return $this->accessibleQuery($user)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function delete(Notification $notification): void
    {
        $notification->delete();
    }

    public function deleteAllForUser(User $user): int
    {
        return $this->accessibleQuery($user)->delete();
    }

    /** @return Builder<Notification> */
    private function accessibleQuery(User $user): Builder
    {
        return Notification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey());
    }
}
