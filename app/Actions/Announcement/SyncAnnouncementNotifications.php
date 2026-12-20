<?php

namespace App\Actions\Announcement;

use App\Models\Announcement;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Keeps the notifications of a published announcement in line with it, since those rows decide who can read it.
 */
final class SyncAnnouncementNotifications
{
    public function __invoke(Announcement $announcement, User $publisher, bool $syncRecipients = true): void
    {
        $announcement->load('targets');
        $title = $announcement->translationPayload('title');
        $message = $announcement->translationPayload('content');
        $existing = Notification::query()
            ->where('tenant_id', $announcement->tenant_id)
            ->where('source_type', Announcement::class)
            ->where('source_id', $announcement->getKey())
            ->get();

        foreach ($existing as $notification) {
            if ($notification->translated('title') !== $title['id'] || $notification->translated('message') !== $message['id']) {
                $notification->update(['title' => $title, 'message' => $message]);
            }
        }

        if (! $syncRecipients) {
            return;
        }

        $recipients = $this->recipients($announcement);
        $recipientIds = $recipients->pluck('id')->all();
        $existing->whereNotIn('user_id', $recipientIds)->each->delete();
        $notifiedIds = $existing->pluck('user_id')->all();
        $publisherName = $existing->first()?->data['actor_name'] ?? $publisher->getFilamentName();

        foreach ($recipients->whereNotIn('id', $notifiedIds) as $recipient) {
            Notification::query()->create([
                'tenant_id' => $announcement->tenant_id,
                'user_id' => $recipient->id,
                'type' => 'announcement',
                'title' => $title,
                'message' => $message,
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
    }

    /** @return Collection<int, User> */
    public function recipients(Announcement $announcement): Collection
    {
        $announcement->loadMissing('targets');

        if ($announcement->targets->isEmpty()) {
            return User::query()->where('tenant_id', $announcement->tenant_id)->get();
        }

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

        return $recipients->unique('id')->values();
    }
}
