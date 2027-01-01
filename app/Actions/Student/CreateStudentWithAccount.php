<?php

namespace App\Actions\Student;

use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\UsernameGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateStudentWithAccount
{
    public function __construct(
        private readonly UsernameGenerator $usernameGenerator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $actor, array $data): Student
    {
        $tenantId = $actor->tenant_id;

        if ($tenantId === null) {
            throw ValidationException::withMessages(['name' => 'Akun Anda belum memiliki tenant.']);
        }

        return DB::transaction(function () use ($tenantId, $data): Student {
            $this->ensureUniqueIdentifiers($tenantId, $data);

            $accountMode = (string) ($data['account_mode'] ?? 'none');
            $user = match ($accountMode) {
                'assign' => $this->findExistingAccount($tenantId, $data),
                'create' => $this->createAccount($tenantId, $data),
                'none' => null,
                default => throw ValidationException::withMessages([
                    'account_mode' => 'Pilihan akun tidak valid.',
                ]),
            };

            $student = Student::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $user?->getKey(),
                'nik' => $this->nullableString($data['nik'] ?? null),
                'nationality' => $data['nationality'] ?? Student::NATIONALITY_WNI,
                'nisn' => $this->nullableString($data['nisn'] ?? null),
                'origin_school' => $this->nullableString($data['origin_school'] ?? null),
                'name' => trim((string) $data['name']),
                'birth_date' => $data['birth_date'] ?? null,
                'birth_place' => $this->nullableString($data['birth_place'] ?? null),
                'religion' => $this->nullableString($data['religion'] ?? null),
                'gender' => $data['gender'] ?? null,
                'address' => $this->nullableString($data['address'] ?? null),
                'phone' => $this->nullableString($data['phone'] ?? null),
                'photo_path' => $data['photo_path'] ?? null,
                'join_date' => $data['join_date'] ?? null,
                'registration_status' => $data['registration_status'] ?? 'submitted',
                'registration_submitted_at' => ($data['registration_status'] ?? 'submitted') === 'submitted' ? now() : null,
                'registration_notes' => $this->nullableString($data['registration_notes'] ?? null),
                'player_status' => $data['player_status'] ?? 'pending',
            ]);

            return $student->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Student $student, array $data): Student
    {
        $tenantId = $actor->tenant_id;

        if ($tenantId === null || (string) $student->tenant_id !== (string) $tenantId) {
            throw ValidationException::withMessages(['name' => 'Siswa tidak ditemukan pada Akademi Anda.']);
        }

        return DB::transaction(function () use ($tenantId, $student, $data): Student {
            $this->ensureUniqueIdentifiers($tenantId, $data, $student);
            $hasUserEmail = array_key_exists('user_email', $data);
            $userEmail = $data['user_email'] ?? null;
            $userPassword = $data['user_password'] ?? null;

            $accountMode = (string) ($data['account_mode'] ?? 'none');
            $user = match ($accountMode) {
                'assign' => $this->findExistingAccount($tenantId, $data, $student),
                'create' => $this->createAccount($tenantId, $data),
                'none' => null,
                default => throw ValidationException::withMessages([
                    'account_mode' => 'Pilihan akun tidak valid.',
                ]),
            };

            unset($data['account_mode'], $data['account_email'], $data['account_password'], $data['user_email'], $data['user_password']);
            $data['user_id'] = $user?->getKey();

            $student->update($data);

            $userAttributes = [];

            if ($hasUserEmail) {
                $userAttributes['email'] = $userEmail;
            }

            if (filled($userPassword)) {
                $userAttributes['password'] = $userPassword;
            }

            if ($userAttributes !== [] && $user instanceof User) {
                $user->update($userAttributes);
            }

            return $student->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function findExistingAccount(string $tenantId, array $data, ?Student $student = null): User
    {
        $query = User::query()
            ->where('tenant_id', $tenantId)
            ->where(function (Builder $query) use ($student, $tenantId): void {
                if ($student !== null) {
                    $query->whereHas('student', fn (Builder $studentQuery): Builder => $studentQuery
                        ->whereKey($student->getKey()));

                    $query->orWhere(function (Builder $availableQuery) use ($tenantId): void {
                        $availableQuery
                            ->whereDoesntHave('student')
                            ->whereDoesntHave('employee')
                            ->whereNotExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                                $roleQuery
                                    ->selectRaw('1')
                                    ->from('user_roles')
                                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                                    ->whereColumn('user_roles.user_id', 'users.id')
                                    ->where('roles.tenant_id', $tenantId)
                                    ->where('roles.code', 'admin');
                            });
                    });
                } else {
                    $query
                        ->whereDoesntHave('student')
                        ->whereDoesntHave('employee')
                        ->whereNotExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                            $roleQuery
                                ->selectRaw('1')
                                ->from('user_roles')
                                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                                ->whereColumn('user_roles.user_id', 'users.id')
                                ->where('roles.tenant_id', $tenantId)
                                ->where('roles.code', 'admin');
                        });
                }
            });

        $userId = $data['user_id'] ?? null;
        $email = EmailNormalizer::normalize($data['account_email'] ?? null);

        if (filled($userId)) {
            $query->whereKey($userId);
        } elseif (filled($email)) {
            $query->where('email', $email);
        } else {
            throw ValidationException::withMessages([
                'user_id' => 'Pilih akun siswa yang sudah ada.',
            ]);
        }

        $user = $query->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'user_id' => 'Akun yang dipilih tidak tersedia atau sudah terhubung ke siswa lain.',
            ]);
        }

        $user->roles()->syncWithoutDetaching([$this->studentRole($tenantId)->getKey()]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createAccount(string $tenantId, array $data): User
    {
        $email = EmailNormalizer::normalize($data['account_email'] ?? null);
        $password = $this->nullableString($data['account_password'] ?? null);
        $name = trim((string) ($data['name'] ?? ''));
        $birthDate = $data['birth_date'] ?? null;

        if ($email !== null && User::query()->where('tenant_id', $tenantId)->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['account_email' => 'Email akun sudah digunakan.']);
        }

        $role = $this->studentRole($tenantId);

        if ($name === '' || $birthDate === null) {
            throw ValidationException::withMessages(['name' => 'Nama dan tanggal lahir siswa wajib diisi untuk membuat akun.']);
        }

        $password ??= Carbon::parse($birthDate)->format('dmy');

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $username = $this->usernameGenerator->generate($tenantId, $name);

            try {
                $user = DB::transaction(fn (): User => User::query()->create([
                    'tenant_id' => $tenantId,
                    'username' => $username,
                    'email' => $email,
                    'password' => $password,
                    'is_active' => true,
                ]));
            } catch (QueryException $exception) {
                if ($this->usernameGenerator->isCollision($exception)) {
                    continue;
                }

                if ($this->isDuplicateEmailException($exception)) {
                    throw ValidationException::withMessages(['account_email' => 'Email akun sudah digunakan.']);
                }

                throw $exception;
            }

            $user->roles()->syncWithoutDetaching([$role->getKey()]);

            return $user;
        }

        throw ValidationException::withMessages([
            'name' => 'Username otomatis tidak dapat dibuat. Silakan coba lagi.',
        ]);
    }

    private function studentRole(string $tenantId): Role
    {
        $role = Role::query()
            ->where('tenant_id', $tenantId)
            ->where('code', 'siswa')
            ->first();

        if (! $role instanceof Role) {
            throw ValidationException::withMessages(['account_mode' => 'Role siswa belum tersedia.']);
        }

        return $role;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensureUniqueIdentifiers(string $tenantId, array $data, ?Student $student = null): void
    {
        $nik = $this->nullableString($data['nik'] ?? null);
        $nisn = $this->nullableString($data['nisn'] ?? null);

        $errors = [];

        if ($nik !== null && Student::query()
            ->where('tenant_id', $tenantId)
            ->where('nik', $nik)
            ->when($student !== null, fn (Builder $query): Builder => $query->where($student->getKeyName(), '!=', $student->getKey()))
            ->exists()) {
            $errors['nik'] = 'NIK sudah digunakan oleh siswa lain.';
        }

        if ($nisn !== null && Student::query()
            ->where('tenant_id', $tenantId)
            ->where('nisn', $nisn)
            ->when($student !== null, fn (Builder $query): Builder => $query->where($student->getKeyName(), '!=', $student->getKey()))
            ->exists()) {
            $errors['nisn'] = 'NIS/NISN sudah digunakan oleh siswa lain.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return filled($value) ? (string) $value : null;
    }

    private function isDuplicateEmailException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $message = Str::lower($exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            && str_contains($message, 'email');
    }
}
