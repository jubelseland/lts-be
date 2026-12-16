<?php

namespace App\Actions\Announcement;

use App\Exceptions\ApiException;
use App\Models\AgeClass;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class SaveAnnouncementTarget
{
    public const ALL_TARGETS_KEY = '__all__';

    /** @param array{target_type: string, target_id?: string|array<int, string>|null} $data */
    public function __invoke(User $user, Announcement $announcement, array $data): Model
    {
        $mayManageTargets = $user->hasRole('admin')
            || $user->hasPermission('announcement.update')
            || ($announcement->wasRecentlyCreated && $user->hasPermission('announcement.create'));

        if ($user->tenant_id === null
            || (string) $announcement->tenant_id !== (string) $user->tenant_id
            || ! $mayManageTargets) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola target announcement', 403);
        }

        $type = $data['target_type'];
        $targetId = $data['target_id'] ?? null;

        if ($type === 'all') {
            if ($targetId !== null) {
                throw new ApiException('INVALID_ANNOUNCEMENT_TARGET', 'Target all tidak boleh memiliki target_id', 422);
            }

            return $announcement->targets()->create([
                'tenant_id' => $user->tenant_id,
                'target_type' => $type,
                'target_id' => null,
                'created_at' => now(),
            ]);
        }

        $modelClass = match ($type) {
            'role' => Role::class,
            'age_class' => AgeClass::class,
            'squad' => Squad::class,
            'student' => Student::class,
            'employee' => Employee::class,
            default => null,
        };

        $targetIds = is_array($targetId) ? $targetId : [$targetId];
        $targetIds = collect($targetIds)
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values()
            ->all();

        $supportsAllTarget = in_array($type, ['squad', 'student', 'employee'], true);
        $hasAllTarget = in_array(self::ALL_TARGETS_KEY, $targetIds, true)
            || ($supportsAllTarget && $targetId === null);

        if ($hasAllTarget) {
            $targetIds = [null];
        }

        if ($modelClass === null || $targetIds === []) {
            throw new ApiException('INVALID_ANNOUNCEMENT_TARGET', 'Target announcement tidak ditemukan pada tenant ini', 422);
        }

        $createdTarget = null;

        foreach ($targetIds as $selectedTargetId) {
            if ($selectedTargetId !== null && $modelClass::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($selectedTargetId)
                ->doesntExist()) {
                throw new ApiException('INVALID_ANNOUNCEMENT_TARGET', 'Target announcement tidak ditemukan pada tenant ini', 422);
            }

            $createdTarget = $announcement->targets()->create([
                'tenant_id' => $user->tenant_id,
                'target_type' => $type,
                'target_id' => $selectedTargetId,
                'created_at' => now(),
            ]);
        }

        return $createdTarget;
    }
}
