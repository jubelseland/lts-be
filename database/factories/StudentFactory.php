<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Student> */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'user_id' => null, 'nik' => fake()->numerify('################'), 'nationality' => Student::NATIONALITY_WNI, 'nisn' => fake()->numerify('############'), 'name' => fake()->name(), 'birth_date' => fake()->dateTimeBetween('-18 years', '-6 years')->format('Y-m-d'), 'birth_place' => fake()->city(), 'religion' => 'islam', 'gender' => fake()->randomElement(['male', 'female']), 'address' => fake()->address(), 'phone' => fake()->unique()->numerify('+6281#########'), 'photo_path' => null, 'join_date' => null, 'registration_status' => 'submitted', 'registration_submitted_at' => now(), 'registration_reviewed_at' => null, 'registration_reviewed_by' => null, 'registration_notes' => null, 'player_status' => 'pending'];
    }

    public function active(): static
    {
        return $this->state(['registration_status' => 'accepted', 'player_status' => 'active'])
            ->afterCreating(function (Student $student): void {
                $user = $student->user;

                if ($user === null) {
                    $user = UserFactory::new()->create(['tenant_id' => $student->tenant_id]);
                    $student->update(['user_id' => $user->id]);
                }

                $role = Role::query()->where('tenant_id', $student->tenant_id)->where('code', 'siswa')->first();
                $role?->users()->syncWithoutDetaching([$user->id]);
            });
    }
}
