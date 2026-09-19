<?php

namespace App\Actions\Employee;

use App\Filament\App\Resources\Roles\RoleResource;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\User;
use App\Services\EmployeeService;
use App\Services\SquadMembershipService;
use App\Support\EmailNormalizer;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateEmployeeWithAccount
{
    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, array $data): Employee
    {
        $tenantId = $actor->tenant_id;

        if ($tenantId === null) {
            throw ValidationException::withMessages(['full_name' => 'Akun Anda belum memiliki tenant.']);
        }

        return DB::transaction(function () use ($actor, $tenantId, $data): Employee {
            $role = $this->resolveRole($actor, $data);
            $user = match ((string) ($data['account_mode'] ?? '')) {
                'assign' => $this->findExistingAccount($tenantId, $data),
                'create' => $this->createAccount($tenantId, $data),
                default => throw ValidationException::withMessages([
                    'account_mode' => 'Pilih apakah akan menghubungkan akun atau membuat akun baru.',
                ]),
            };

            $employee = app(EmployeeService::class)->create($actor, [
                'tenant_id' => $tenantId,
                'user_id' => $user->getKey(),
                'nik' => $this->nullableString($data['nik'] ?? null),
                'ktp_number' => $this->nullableString($data['ktp_number'] ?? null),
                'kta_number' => $this->nullableString($data['kta_number'] ?? null),
                'full_name' => trim((string) $data['full_name']),
                'phone' => $this->nullableString($data['phone'] ?? null),
                'address' => $this->nullableString($data['address'] ?? null),
                'birth_date' => $data['birth_date'] ?? null,
                'birth_place' => $this->nullableString($data['birth_place'] ?? null),
                'gender' => $data['gender'] ?? null,
                'religion' => $data['religion'] ?? null,
                'join_date' => $data['join_date'] ?? null,
                'employment_status' => $data['employment_status'] ?? 'active',
                'is_active' => ($data['employment_status'] ?? 'active') === 'active',
            ], $role->code);

            if ($employee->coachProfile !== null && $role->code !== 'pelatih') {
                throw ValidationException::withMessages([
                    'role_id' => 'Employee yang sudah memiliki Profil Coach harus tetap menggunakan role Pelatih.',
                ]);
            }

            $user->roles()->sync([$role->getKey()]);
            $user->forgetPermissionCache();

            if ($role->code === 'pelatih') {
                $coachProfile = CoachProfile::query()->updateOrCreate(
                    ['tenant_id' => $tenantId, 'employee_id' => $employee->getKey()],
                    ['license_number' => $this->nullableString($data['license_number'] ?? null)],
                );

                $this->assignSquad($actor, $coachProfile, $data['squad_code'] ?? null);
            } elseif (filled($data['squad_code'] ?? null)) {
                throw ValidationException::withMessages([
                    'squad_code' => 'Kode tim hanya dapat diisi untuk role Pelatih.',
                ]);
            }

            return $employee->refresh()->load(['user', 'coachProfile']);
        });
    }

    /** @param array<string, mixed> $data */
    private function resolveRole(User $actor, array $data): Role
    {
        $roleId = $data['role_id'] ?? null;
        $roleName = trim((string) ($data['role_name'] ?? $data['peran'] ?? ''));

        $role = filled($roleId)
            ? Role::query()->where('tenant_id', $actor->tenant_id)->whereKey($roleId)->first()
            : null;

        if ($role === null && $roleName !== '') {
            $code = Str::slug($roleName, '_');
            $role = Role::query()
                ->where('tenant_id', $actor->tenant_id)
                ->where('code', $code)
                ->first();

            if ($role === null) {
                if (! $actor->hasRole('admin') && ! $actor->hasPermission('role.create')) {
                    throw ValidationException::withMessages(['role_name' => 'Anda tidak memiliki izin membuat role baru.']);
                }

                if (in_array($code, ['admin', 'siswa'], true) || $code === '') {
                    throw ValidationException::withMessages(['role_name' => 'Nama role Official tidak valid.']);
                }

                $role = Role::query()->create([
                    'tenant_id' => $actor->tenant_id,
                    'code' => $code,
                    'name' => $roleName,
                    'is_system' => false,
                ]);
                $role->permissions()->sync(RoleResource::defaultPermissionIds());
            }
        }

        if (! $role instanceof Role || in_array($role->code, ['admin', 'siswa'], true)) {
            throw ValidationException::withMessages(['role_id' => 'Pilih role Official yang valid.']);
        }

        return $role;
    }

    /** @param array<string, mixed> $data */
    private function findExistingAccount(string $tenantId, array $data): User
    {
        $query = User::query()
            ->where('tenant_id', $tenantId)
            ->whereDoesntHave('student')
            ->whereNotExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                $roleQuery
                    ->selectRaw('1')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('roles.tenant_id', $tenantId)
                    ->where('roles.code', 'admin');
            })
            ->whereDoesntHave('employee');

        $email = EmailNormalizer::normalize($data['account_email'] ?? null);

        if (filled($data['user_id'] ?? null)) {
            $query->whereKey($data['user_id']);
        } elseif (filled($email)) {
            $query->where('email', $email);
        } else {
            throw ValidationException::withMessages(['user_id' => 'Pilih akun pengguna yang sudah ada.']);
        }

        $user = $query->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['user_id' => 'Akun tidak tersedia atau sudah digunakan.']);
        }

        return $user;
    }

    /** @param array<string, mixed> $data */
    private function createAccount(string $tenantId, array $data): User
    {
        $email = EmailNormalizer::normalize($data['account_email'] ?? null) ?? '';
        $password = (string) ($data['account_password'] ?? '');

        if ($email === '') {
            throw ValidationException::withMessages(['account_email' => 'Email akun wajib diisi.']);
        }

        if ($password === '') {
            throw ValidationException::withMessages(['account_password' => 'Kata sandi akun wajib diisi.']);
        }

        if (User::query()->where('tenant_id', $tenantId)->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['account_email' => 'Email akun sudah digunakan.']);
        }

        return User::query()->create([
            'tenant_id' => $tenantId,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);
    }

    private function assignSquad(User $actor, CoachProfile $coachProfile, mixed $squadCode): void
    {
        $squadCode = $this->nullableString($squadCode);

        if ($squadCode === null) {
            return;
        }

        if (str_contains($squadCode, ',')) {
            throw ValidationException::withMessages([
                'squad_code' => 'Satu pelatih hanya dapat dihubungkan ke satu kode tim aktif.',
            ]);
        }

        $squad = Squad::query()
            ->where('tenant_id', $actor->tenant_id)
            ->where('code', $squadCode)
            ->first();

        if ($squad === null) {
            throw ValidationException::withMessages([
                'squad_code' => "Kode tim {$squadCode} tidak ditemukan pada SSB ini.",
            ]);
        }

        app(SquadMembershipService::class)->assignCoach($actor, [
            'squad_id' => $squad->getKey(),
            'coach_profile_id' => $coachProfile->getKey(),
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return filled($value) ? (string) $value : null;
    }
}
