<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\User;
use App\Repositories\Contracts\StudentRepositoryInterface;
use App\Support\StudentPhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;

class StudentService
{
    public function __construct(
        private StudentRepositoryInterface $students,
    ) {}

    public function profile(User $user): Student
    {
        $this->ensureTenant($user);

        if (! $user->hasRole('siswa')) {
            throw new ApiException('FORBIDDEN_ROLE', 'Endpoint ini hanya untuk akun siswa', 403);
        }

        $student = $this->students->findForUser($user);

        if ($student === null) {
            throw $this->notFound();
        }

        return $student;
    }

    /** @param array<string, mixed> $attributes */
    public function updateProfile(User $user, array $attributes): Student
    {
        $hasEmail = array_key_exists('email', $attributes);
        $email = Arr::pull($attributes, 'email');
        $student = $this->students->update($this->profile($user), $attributes);

        if ($hasEmail) {
            $user->update(['email' => $email]);

            return $student->refresh()->load('user');
        }

        return $student;
    }

    public function updatePhoto(User $user, ?UploadedFile $photo): Student
    {
        $student = $this->profile($user);
        $previousPath = $student->photo_path;
        $newPath = $photo === null ? null : StudentPhotoStorage::store($photo);

        $student->update(['photo_path' => $newPath]);

        if ($previousPath !== $newPath) {
            StudentPhotoStorage::delete($previousPath);
        }

        return $student->refresh();
    }

    public function updatePassword(User $user, string $password): void
    {
        $this->profile($user);
        $user->forceFill(['password' => Hash::make($password)])->save();
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Akun belum terhubung ke SSB',
                status: 403,
            );
        }
    }

    private function notFound(): ApiException
    {
        return new ApiException(
            errorCode: 'RESOURCE_NOT_FOUND',
            message: 'Data siswa tidak ditemukan',
            status: 404,
        );
    }
}
