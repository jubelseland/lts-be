<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LtsUser;
use App\Models\Permission;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\EmailNormalizer;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LtsTenantAdminAccountService
{
    public function __construct(
        private readonly TenantSystemRoleProvisioner $roleProvisioner,
        private readonly EmployeeNumberService $employeeNumbers,
    ) {}

    /** @param array<string, mixed> $data */
    public function createSuperAdmin(Tenant $tenant, array $data, LtsUser | PlatformUser $actor): User
    {
        $this->authorizeActor($actor);
        $name = trim((string) ($data['name'] ?? ''));
        $email = EmailNormalizer::normalize($data['email'] ?? null);
        $password = (string) ($data['password'] ?? '');
        $isActive = (bool) ($data['is_active'] ?? true);

        if ($name === '' || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => 'Nama Super Admin wajib diisi dan maksimal 150 karakter.']);
        }

        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 150) {
            throw ValidationException::withMessages(['email' => 'Alamat email Super Admin tidak valid.']);
        }

        if ($password !== '' && mb_strlen($password) < 8) {
            throw ValidationException::withMessages(['password' => 'Kata sandi minimal 8 karakter.']);
        }

        $sendSetupLink = $password === '';

        $user = DB::transaction(function () use ($tenant, $name, $email, $password, $isActive, $sendSetupLink): User {
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Email ini sudah digunakan akun SSB lain. Gunakan email yang berbeda.']);
            }

            $adminRole = $this->ensureAdminRole($tenant);

            $user = User::query()->create([
                'tenant_id' => $tenant->getKey(),
                'email' => $email,
                'password' => $sendSetupLink ? Str::random(64) : $password,
                'is_active' => $isActive,
            ]);

            $user->roles()->sync([$adminRole->getKey()]);

            Employee::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $user->getKey(),
                'employee_number' => $this->employeeNumbers->nextNumber((string) $tenant->getKey(), 'admin'),
                'full_name' => $name,
                'employment_status' => $isActive ? 'active' : 'inactive',
                'is_active' => $isActive,
            ]);

            return $user->refresh()->load(['roles', 'employee']);
        });

        if ($sendSetupLink) {
            $this->dispatchPasswordSetupLink($user);
        }

        Log::notice('Operator created SSB Super Admin account.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
            'user_id' => (string) $user->getKey(),
        ]);

        return $user;
    }

    /** @param array<string, mixed> $data */
    public function updateSuperAdmin(Tenant $tenant, User $target, array $data, LtsUser | PlatformUser $actor): User
    {
        $this->authorizeActor($actor);
        $this->assertTargetBelongsToTenant($tenant, $target);

        $name = trim((string) ($data['name'] ?? ''));
        $email = EmailNormalizer::normalize($data['email'] ?? null);
        $password = (string) ($data['password'] ?? '');
        $isActive = (bool) ($data['is_active'] ?? $target->is_active);

        if ($name === '' || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => 'Nama Super Admin wajib diisi dan maksimal 150 karakter.']);
        }

        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 150) {
            throw ValidationException::withMessages(['email' => 'Alamat email Super Admin tidak valid.']);
        }

        if ($password !== '' && mb_strlen($password) < 8) {
            throw ValidationException::withMessages(['password' => 'Kata sandi minimal 8 karakter.']);
        }

        $updated = DB::transaction(function () use ($tenant, $target, $name, $email, $password, $isActive): User {
            $duplicateEmail = User::query()
                ->where('email', $email)
                ->whereKeyNot($target->getKey())
                ->exists();

            if ($duplicateEmail) {
                throw ValidationException::withMessages(['email' => 'Email ini sudah digunakan akun SSB lain.']);
            }

            $attributes = [
                'email' => $email,
                'is_active' => $isActive,
            ];

            if ($password !== '') {
                $attributes['password'] = $password;
            }

            $target->forceFill($attributes)->save();

            $employee = $target->employee()->first();

            if ($employee instanceof Employee) {
                $employee->forceFill([
                    'full_name' => $name,
                    'is_active' => $isActive,
                    'employment_status' => $isActive ? 'active' : 'inactive',
                ])->save();
            } else {
                Employee::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'user_id' => $target->getKey(),
                    'employee_number' => $this->employeeNumbers->nextNumber((string) $tenant->getKey(), 'admin'),
                    'full_name' => $name,
                    'employment_status' => $isActive ? 'active' : 'inactive',
                    'is_active' => $isActive,
                ]);
            }

            return $target->refresh()->load(['roles', 'employee']);
        });

        Log::notice('Operator updated SSB Super Admin account.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
            'user_id' => (string) $updated->getKey(),
        ]);

        return $updated;
    }

    public function sendPasswordResetLink(Tenant $tenant, User $target, LtsUser | PlatformUser $actor): void
    {
        $this->authorizeActor($actor);
        $this->assertTargetBelongsToTenant($tenant, $target);

        if (blank($target->email)) {
            throw ValidationException::withMessages(['email' => 'Akun ini belum memiliki alamat email untuk pengiriman tautan reset kata sandi.']);
        }

        $this->dispatchPasswordSetupLink($target);

        Log::notice('Operator sent password reset link for SSB Super Admin account.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
            'user_id' => (string) $target->getKey(),
        ]);
    }

    public function deleteSuperAdmin(Tenant $tenant, User $target, LtsUser | PlatformUser $actor): void
    {
        $this->authorizeActor($actor);
        $this->assertTargetBelongsToTenant($tenant, $target);

        if (! $target->canBeDeletedBy()) {
            throw ValidationException::withMessages(['account' => $target->deletionRestrictionMessage()]);
        }

        $target->delete();

        Log::notice('Operator deleted SSB Super Admin account.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
            'user_id' => (string) $target->getKey(),
        ]);
    }

    private function ensureAdminRole(Tenant $tenant): Role
    {
        $existing = Role::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('code', 'admin')
            ->first();

        if ($existing instanceof Role) {
            return $existing;
        }

        if (Permission::query()->exists()) {
            $this->roleProvisioner->provision($tenant);

            return Role::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('code', 'admin')
                ->firstOrFail();
        }

        return Role::query()->create([
            'tenant_id' => $tenant->getKey(),
            'code' => 'admin',
            'name' => 'Administrator',
            'is_system' => true,
        ]);
    }

    private function dispatchPasswordSetupLink(User $user): void
    {
        $panel = Filament::getPanel('ssb');
        $token = Password::broker($panel->getAuthPasswordBroker())->createToken($user);
        $notification = new ResetPasswordNotification($token);
        $notification->url = $panel->getResetPasswordUrl($token, $user);

        Notification::sendNow($user, $notification);
    }

    private function authorizeActor(LtsUser | PlatformUser $actor): void
    {
        abort_unless(
            $actor->is_active && ($actor instanceof PlatformUser || $actor->hasPermission('tenant-applications.manage')),
            403,
        );
    }

    private function assertTargetBelongsToTenant(Tenant $tenant, User $target): void
    {
        abort_unless(
            (string) $target->tenant_id === (string) $tenant->getKey()
                && $target->hasRole('admin'),
            403,
        );
    }
}
