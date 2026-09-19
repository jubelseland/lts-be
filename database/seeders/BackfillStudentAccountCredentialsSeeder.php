<?php

namespace Database\Seeders;

use App\Models\Student;
use App\Support\UsernameGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class BackfillStudentAccountCredentialsSeeder extends Seeder
{
    public function run(): void
    {
        $usernameGenerator = app(UsernameGenerator::class);

        Student::query()
            ->with('user')
            ->whereNotNull('birth_date')
            ->orderBy('id')
            ->get()
            ->each(function (Student $student) use ($usernameGenerator): void {
                $user = $student->user;

                if ($user === null) {
                    return;
                }

                if (blank($user->username)) {
                    $user->username = $usernameGenerator->generate(
                        (string) $student->tenant_id,
                        $student->name,
                    );
                }

                $user->password = Hash::make(Carbon::parse($student->birth_date)->format('dmy'));
                $user->is_active = true;
                $user->save();
            });
    }
}
