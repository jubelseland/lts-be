<?php

namespace App\Actions\Student;

use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\UsernameGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviewStudentRegistration
{
    public function __construct(
        private readonly UsernameGenerator $usernameGenerator,
    ) {}

    public function __invoke(Student $student, User $admin, string $decision): Student
    {
        if ($admin->tenant_id === null || (string) $student->tenant_id !== (string) $admin->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Student tidak ditemukan', 404);
        }

        if (! in_array($decision, ['review', 'accept', 'reject'], true)) {
            throw new ApiException('REGISTRATION_INVALID_DECISION', 'Keputusan pendaftaran tidak valid', 422);
        }

        $permission = match ($decision) {
            'review' => 'student.registration.review',
            'accept' => 'student.registration.accept',
            'reject' => 'student.registration.reject',
        };

        if (! $admin->hasRole('admin') && ! $admin->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mereview pendaftaran siswa', 403);
        }

        return DB::transaction(function () use ($student, $admin, $decision): Student {
            $record = Student::query()
                ->where('tenant_id', $admin->tenant_id)
                ->whereKey($student->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($decision === 'review') {
                if ($record->registration_status !== 'submitted') {
                    throw new ApiException('REGISTRATION_INVALID_STATE', 'Status pendaftaran tidak dapat direview', 422);
                }

                $record->update([
                    'registration_status' => 'under_review',
                    'registration_reviewed_at' => now(),
                    'registration_reviewed_by' => $admin->id,
                ]);

                return $record->refresh();
            }

            if ($record->registration_status === 'rejected' && $decision === 'reject') {
                return $record;
            }

            if ($record->registration_status === 'accepted' && $decision === 'accept' && $record->user_id !== null) {
                return $record;
            }

            if (! in_array($record->registration_status, ['submitted', 'under_review', 'accepted'], true)) {
                throw new ApiException('REGISTRATION_INVALID_STATE', 'Status pendaftaran tidak dapat direview', 422);
            }

            $record->update([
                'registration_status' => $decision === 'accept' ? 'accepted' : 'rejected',
                'player_status' => 'pending',
                'registration_reviewed_at' => now(),
                'registration_reviewed_by' => $admin->id,
            ]);

            if ($decision === 'accept') {
                if ($record->user_id === null) {
                    $account = $this->createStudentAccount($admin->tenant_id, $record);
                    $record->update(['user_id' => $account->id]);
                }

                User::query()
                    ->where('tenant_id', $admin->tenant_id)
                    ->whereKey($record->user_id)
                    ->update(['is_active' => true]);
            }

            return $record->refresh();
        });
    }

    private function createStudentAccount(string $tenantId, Student $student): User
    {
        if ($student->birth_date === null) {
            throw ValidationException::withMessages([
                'birth_date' => 'Tanggal lahir siswa wajib diisi untuk membuat akun.',
            ]);
        }

        $role = Role::query()
            ->where('tenant_id', $tenantId)
            ->where('code', 'siswa')
            ->firstOrFail();

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $username = $this->usernameGenerator->generateFromBirthDate($tenantId, $student->birth_date);

            try {
                $account = DB::transaction(fn (): User => User::query()->create([
                    'tenant_id' => $tenantId,
                    'username' => $username,
                    'email' => null,
                    'password' => $student->birth_date?->format('dmy'),
                    'is_active' => false,
                ]));
            } catch (QueryException $exception) {
                if ($this->usernameGenerator->isCollision($exception)) {
                    continue;
                }

                throw $exception;
            }

            $account->roles()->syncWithoutDetaching([$role->id]);

            return $account;
        }

        throw ValidationException::withMessages([
            'name' => 'Username otomatis tidak dapat dibuat. Silakan coba lagi.',
        ]);
    }
}
