<?php

namespace Database\Seeders;

use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\DemoSeedingGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LtsDevelopmentAccountSeeder extends Seeder
{
    public function run(LtsAuthorizationSynchronizer $synchronizer): void
    {
        DemoSeedingGuard::assertAllowed('The LTS development account seeder');

        $password = DemoSeedingGuard::password('lts_password');

        $synchronizer->sync();

        DB::transaction(function () use ($password): void {
            $role = LtsRole::query()
                ->where('key', 'superadmin')
                ->lockForUpdate()
                ->firstOrFail();

            $email = 'lts@gmail.com';
            $activeSuperAdmin = LtsUser::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('lts_roles.id', $role->getKey()))
                ->where('email', '!=', $email)
                ->exists();

            if ($activeSuperAdmin) {
                throw new RuntimeException('An active LTS Super Admin already exists; the development account was not seeded.');
            }

            $user = LtsUser::query()->firstOrNew(['email' => $email]);
            $user->name = 'LTS Developer';
            $user->password = $password;
            $user->is_active = true;
            $user->save();
            $user->roles()->syncWithoutDetaching([$role->getKey()]);
        });
    }
}
