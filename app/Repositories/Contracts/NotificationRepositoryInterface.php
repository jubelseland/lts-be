<?php

namespace App\Repositories\Contracts;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificationRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Notification>
     */
    public function paginateForUser(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findForUser(User $user, string $id): ?Notification;

    public function markAsRead(Notification $notification): void;

    public function unreadCount(User $user): int;

    public function markAllAsRead(User $user): int;

    public function delete(Notification $notification): void;

    public function deleteAllForUser(User $user): int;
}
