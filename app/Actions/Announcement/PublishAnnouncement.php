<?php

namespace App\Actions\Announcement;

use App\Exceptions\ApiException;
use App\Models\Announcement;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PublishAnnouncement
{
    public function __invoke(Announcement $announcement, User $publisher): Announcement
    {
        if ($publisher->tenant_id === null
            || (string) $announcement->tenant_id !== (string) $publisher->tenant_id
            || (! $publisher->hasRole('admin') && ! $publisher->hasPermission('announcement.publish'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mempublikasikan announcement', 403);
        }

        return DB::transaction(function () use ($announcement, $publisher): Announcement {
            $announcement = Announcement::query()
                ->whereKey($announcement->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($announcement->status === 'published') {
                return $announcement;
            }

            $announcement->load('targets');
            $announcement->update(['status' => 'published', 'published_at' => now()]);
            $publisherName = $publisher->getFilamentName();

            foreach ($this->recipients($announcement) as $recipient) {
                Notification::query()->create([
                    'tenant_id' => $announcement->tenant_id,
                    'user_id' => $recipient->id,
                    'type' => 'announcement',
                    'title' => $announcement->translationPayload('title'),
                    'message' => $announcement->translationPayload('content'),
                    'data' => [
                        'announcement_id' => (string) $announcement->id,
                        'status' => $announcement->status,
                        'actor_name' => $publisherName,
                        'actor_label' => 'Penerbit',
                    ],
                    'source_type' => Announcement::class,
                    'source_id' => $announcement->id,
                    'created_at' => now(),
                ]);
            }

            return $announcement->refresh();
        });
    }

    /** @return Collection<int, User> */
    private function recipients(Announcement $announcement): Collection
    {
        $recipients = collect();

        foreach ($announcement->targets as $target) {
            $query = User::query()->where('tenant_id', $announcement->tenant_id);

            if ($target->target_type === 'role') {
                $query->whereExists(function ($roleQuery) use ($announcement, $target): void {
                    $roleQuery->selectRaw('1')
                        ->from('user_roles')
                        ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                        ->whereColumn('user_roles.user_id', 'users.id')
                        ->where('roles.tenant_id', $announcement->tenant_id)
                        ->where('roles.id', $target->target_id);
                });
            } elseif ($target->target_type === 'age_class') {
                $query->whereHas('student.squadMemberships.squad', fn (Builder $squadQuery): Builder => $squadQuery
                    ->where('age_class_id', $target->target_id)
                    ->whereHas('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery->where('status', 'active')));
            } elseif ($target->target_type === 'squad') {
                $query->whereHas('student.squadMemberships', function (Builder $membershipQuery) use ($target): Builder {
                    $membershipQuery->where('status', 'active');

                    if ($target->target_id !== null) {
                        $membershipQuery->where('squad_id', $target->target_id);
                    }

                    return $membershipQuery;
                });
            } elseif ($target->target_type === 'student') {
                $query->whereHas('student', function (Builder $studentQuery) use ($target): Builder {
                    if ($target->target_id !== null) {
                        $studentQuery->whereKey($target->target_id);
                    }

                    return $studentQuery;
                });
            } elseif ($target->target_type === 'employee') {
                $query->whereHas('employee', function (Builder $employeeQuery) use ($target): Builder {
                    if ($target->target_id !== null) {
                        $employeeQuery->whereKey($target->target_id);
                    }

                    return $employeeQuery;
                });
            } elseif ($target->target_type !== 'all') {
                continue;
            }

            $recipients = $recipients->merge($query->get());
        }

        if ($announcement->targets->isEmpty()) {
            return User::query()->where('tenant_id', $announcement->tenant_id)->get();
        }

        return $recipients->unique('id')->values();
    }
}
