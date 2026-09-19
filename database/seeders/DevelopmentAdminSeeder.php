<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DevelopmentAdminSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
        $email = env('SSB_DEV_ADMIN_EMAIL', 'demo@gmail.com');
        $password = env('SSB_DEV_ADMIN_PASSWORD', 'password');

        $admin = User::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'email' => $email],
            [
                'password' => Hash::make($password),
                'is_active' => true,
            ],
        );

        $adminRole = Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->firstOrFail();
        $adminRole->update(['name' => 'Super Admin']);
        $admin->roles()->syncWithoutDetaching([$adminRole->id]);
        $adminRole->permissions()->sync(Permission::query()->pluck('id')->all());

        Employee::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $admin->id],
            [
                'employee_number' => $this->employeeNumber($tenant->id, $admin->id),
                'full_name' => 'Demo Administrator',
                'employment_status' => 'active',
                'is_active' => true,
            ],
        );
    }

    private function employeeNumber(string $tenantId, string $userId): string
    {
        $existingEmployeeNumber = Employee::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->value('employee_number');

        if (filled($existingEmployeeNumber)) {
            return $existingEmployeeNumber;
        }

        $baseNumber = env('SSB_DEV_ADMIN_EMPLOYEE_NUMBER', 'DEV-ADMIN-001');
        $employeeNumber = $baseNumber;
        $suffix = 1;

        while (Employee::query()
            ->where('tenant_id', $tenantId)
            ->where('employee_number', $employeeNumber)
            ->exists()) {
            $suffix++;
            $employeeNumber = preg_replace('/\d+$/', str_pad((string) $suffix, 3, '0', STR_PAD_LEFT), $baseNumber)
                ?? $baseNumber . '-' . str_pad((string) $suffix, 3, '0', STR_PAD_LEFT);
        }

        return $employeeNumber;
    }
}
