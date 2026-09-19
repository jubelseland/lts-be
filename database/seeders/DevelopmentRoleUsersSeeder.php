<?php

namespace Database\Seeders;

use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\UsernameGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DevelopmentRoleUsersSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();

        $coach = $this->account(
            tenant: $tenant,
            roleCode: 'pelatih',
            name: 'Development Coach',
            email: env('SSB_DEV_COACH_EMAIL', 'dev-coach@ssb.test'),
            password: env('SSB_DEV_COACH_PASSWORD', 'password'),
        );

        $employee = Employee::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $coach->id],
            [
                'employee_number' => 'DEV-COACH-001',
                'full_name' => 'Development Coach',
                'employment_status' => 'active',
                'is_active' => true,
            ],
        );

        CoachProfile::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'employee_id' => $employee->id],
            [
                'license_number' => 'DEV-LIC-001',
            ],
        );

        $studentName = 'Development Student';
        $studentBirthDate = '2012-01-01';
        $student = $this->account(
            tenant: $tenant,
            roleCode: 'siswa',
            name: $studentName,
            email: env('SSB_DEV_STUDENT_EMAIL', 'dev-student@ssb.test'),
            password: Carbon::parse($studentBirthDate)->format('dmy'),
            username: $this->username($tenant, $studentName),
        );

        Student::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $student->id],
            [
                'name' => $studentName,
                'birth_date' => $studentBirthDate,
                'gender' => 'male',
                'join_date' => now()->toDateString(),
                'registration_status' => 'accepted',
                'registration_submitted_at' => now(),
                'player_status' => 'active',
            ],
        );
    }

    private function account(
        Tenant $tenant,
        string $roleCode,
        string $name,
        string $email,
        string $password,
        ?string $username = null,
    ): User {
        $user = User::query()->firstOrNew([
            'tenant_id' => $tenant->id,
            'email' => $email,
        ]);
        $user->password = Hash::make($password);
        $user->is_active = true;

        if (filled($username) && blank($user->username)) {
            $user->username = $username;
        }

        $user->save();

        $role = Role::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', $roleCode)
            ->firstOrFail();

        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function username(Tenant $tenant, string $name): string
    {
        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', env('SSB_DEV_STUDENT_EMAIL', 'dev-student@ssb.test'))
            ->first();

        return $user?->username ?? app(UsernameGenerator::class)->generate((string) $tenant->id, $name);
    }
}
