<?php

namespace App\Console\Commands;

use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\EmailNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class BootstrapLtsSuperadmin extends Command
{
    protected $signature = 'lts:bootstrap-superadmin';

    protected $description = 'Securely provision the first LTS Super Admin account.';

    public function handle(LtsAuthorizationSynchronizer $synchronizer): int
    {
        if (LtsUser::query()->where('is_active', true)->whereHas('roles', fn ($query) => $query->where('lts_roles.key', 'superadmin'))->exists()) {
            $this->components->error('An active LTS Super Admin already exists. Manage accounts in /lts.');

            return self::FAILURE;
        }

        $synchronizer->sync();

        $name = trim((string) $this->ask('Super Admin name'));
        $email = EmailNormalizer::normalize((string) $this->ask('Super Admin email'));
        $existing = LtsUser::query()->where('email', $email)->first();
        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
        ], [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('lts_users', 'email')->ignore($existing?->getKey())],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        if ($existing && ! $this->confirm('Attach the protected Super Admin role to this existing LTS account and activate it?', false)) {
            $this->components->info('Bootstrap cancelled.');

            return self::SUCCESS;
        }

        $password = (string) $this->secret('Password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        if (mb_strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
            $this->components->error('The password must contain at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        if (! $this->confirm('Create or attach the active LTS Super Admin account?', false)) {
            $this->components->info('Bootstrap cancelled.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($existing, $name, $email, $password): void {
                $role = LtsRole::query()->where('key', 'superadmin')->lockForUpdate()->firstOrFail();

                if (LtsUser::query()->where('is_active', true)->whereHas('roles', fn ($query) => $query->where('lts_roles.id', $role->getKey()))->exists()) {
                    throw new RuntimeException('An active LTS Super Admin was created during bootstrap.');
                }

                $user = $existing ?? new LtsUser;
                $user->name = $name;
                $user->email = $email;
                $user->password = $password;
                $user->is_active = true;
                $user->save();
                $user->roles()->syncWithoutDetaching([$role->getKey()]);
            });
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Active LTS Super Admin provisioned. The password was not displayed or logged.');

        return self::SUCCESS;
    }
}
