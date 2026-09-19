<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'email' => fake()->unique()->safeEmail(), 'password' => Hash::make('password'), 'is_active' => true, 'last_login_at' => null];
    }

    public function asCoach(): static
    {
        return $this->afterCreating(function (User $user): void {
            $employee = EmployeeFactory::new()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id]);
            CoachProfileFactory::new()->create(['tenant_id' => $user->tenant_id, 'employee_id' => $employee->id]);
            $role = Role::query()->where('tenant_id', $user->tenant_id)->where('code', 'pelatih')->first();
            $role?->users()->syncWithoutDetaching([$user->id]);
        });
    }

    public function asStudent(): static
    {
        return $this->afterCreating(function (User $user): void {
            $student = StudentFactory::new()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'registration_status' => 'accepted', 'player_status' => 'active']);
            $role = Role::query()->where('tenant_id', $user->tenant_id)->where('code', 'siswa')->first();
            $role?->users()->syncWithoutDetaching([$user->id]);
        });
    }
}
