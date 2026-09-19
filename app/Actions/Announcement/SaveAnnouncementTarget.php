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
    /** @param array{target_type: string, target_id?: string|null} $data */
    public function __invoke(User $user, Announcement $announcement, array $data): Model
    {
        if ($user->tenant_id === null
            || (string) $announcement->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('announcement.update'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola target announcement', 403);
        }

        $type = $data['target_type'];
        $targetId = $data['target_id'] ?? null;

        if ($type === 'all') {
            if ($targetId !== null) {
                throw new ApiException('INVALID_ANNOUNCEMENT_TARGET', 'Target all tidak boleh memiliki target_id', 422);
            }
        } else {
            $modelClass = match ($type) {
                'role' => Role::class,
                'age_class' => AgeClass::class,
                'squad' => Squad::class,
                'student' => Student::class,
                'employee' => Employee::class,
                default => null,
            };

            if ($modelClass === null || $targetId === null || $modelClass::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($targetId)
                ->doesntExist()) {
                throw new ApiException('INVALID_ANNOUNCEMENT_TARGET', 'Target announcement tidak ditemukan pada tenant ini', 422);
            }
        }

        return $announcement->targets()->create([
            'tenant_id' => $user->tenant_id,
            'target_type' => $type,
            'target_id' => $targetId,
            'created_at' => now(),
        ]);
    }
}
