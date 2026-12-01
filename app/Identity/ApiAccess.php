<?php

namespace App\Identity;

use App\Exceptions\ApiException;
use App\Models\User;

final class ApiAccess
{
    public static function assert(User $user, bool $allowAdmin = false): void
    {
        $student = $user->relationLoaded('student') ? $user->student : $user->student()->first();

        if ($student !== null && ($student->registration_status !== 'accepted' || $student->player_status !== 'active')) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Akun siswa baru dapat digunakan setelah pendaftaran diterima dan status pemain aktif',
                status: 403,
            );
        }

        $roleNames = $user->roleNames();

        if (in_array('admin', $roleNames, true) && ! $allowAdmin) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Akun admin hanya dapat mengakses PWA Employee',
                status: 403,
            );
        }

        if (! self::hasApiRole($user, $roleNames)) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Anda tidak memiliki akses ke aplikasi PWA',
                status: 403,
            );
        }
    }

    /**
     * @param  list<string>  $roleNames
     */
    private static function hasApiRole(User $user, array $roleNames): bool
    {
        foreach ($roleNames as $roleName) {
            if (in_array($roleName, ['admin', 'pelatih', 'siswa'], true)) {
                return true;
            }
        }

        return $user->employee !== null
            && $user->roles()->where('roles.is_system', false)->exists();
    }
}
