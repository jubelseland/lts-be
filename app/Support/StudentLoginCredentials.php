<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

final class StudentLoginCredentials
{
    /**
     * @return array{username: string, password: ?string, is_default_password: bool, is_active: bool}|null
     */
    public static function for(Student $student): ?array
    {
        if ($student->user_id === null) {
            return null;
        }

        $user = User::query()
            ->where('tenant_id', $student->tenant_id)
            ->whereKey($student->user_id)
            ->first();

        if (! $user instanceof User) {
            return null;
        }

        $defaultPassword = $student->birth_date?->format('dmy');
        $isDefaultPassword = $defaultPassword !== null
            && Hash::check($defaultPassword, (string) $user->getAuthPassword());

        return [
            'username' => (string) $user->username,
            'password' => $isDefaultPassword ? $defaultPassword : null,
            'is_default_password' => $isDefaultPassword,
            'is_active' => (bool) $user->is_active,
        ];
    }

    /**
     * The identifier shown as the student's login username: the NIS/NISN when filled, otherwise the account username.
     */
    public static function loginIdentifier(Student $student): string
    {
        $credentials = self::for($student);

        if ($credentials === null) {
            return '-';
        }

        return filled($student->nisn) ? (string) $student->nisn : $credentials['username'];
    }

    public static function summary(Student $student): string
    {
        $credentials = self::for($student);

        if ($credentials === null) {
            return 'Belum memiliki akun login';
        }

        return 'Username: ' . $credentials['username'] . ' | Kata sandi: ' . ($credentials['password'] ?? 'sudah diubah');
    }

    public static function passwordLabel(Student $student): string
    {
        $credentials = self::for($student);

        if ($credentials === null) {
            return '-';
        }

        return $credentials['is_default_password']
            ? $credentials['password'] . ' (tanggal lahir, format DDMMYY)'
            : 'Sudah diubah oleh pengguna/operator, tidak dapat ditampilkan';
    }
}
