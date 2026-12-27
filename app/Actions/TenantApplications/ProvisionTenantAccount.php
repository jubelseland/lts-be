<?php

namespace App\Actions\TenantApplications;

use App\Enums\CmsPublicationStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Notifications\TenantAccountReadyNotification;
use App\Services\DeploymentModePolicy;
use App\Services\EmployeeService;
use App\Services\SubscriptionService;
use App\Services\TenantSlugRegistry;
use App\Services\TenantSystemRoleProvisioner;
use App\Support\EmailNormalizer;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates the tenant, its Super Admin account and public page for an approved application,
 * then emails the admin their sign-in details once the transaction commits.
 */
class ProvisionTenantAccount
{
    public function __construct(
        private readonly TenantSystemRoleProvisioner $roleProvisioner,
        private readonly SubscriptionService $subscriptions,
        private readonly DeploymentModePolicy $deploymentMode,
    ) {}

    /** @param array{name: string, email: string, password: string} $data */
    public function __invoke(TenantApplication $application, array $data): User
    {
        $name = trim($data['name']);
        $email = EmailNormalizer::normalize($data['email']);

        if ($name === '' || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => 'Nama admin wajib diisi dan maksimal 150 karakter.']);
        }

        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Alamat email admin tidak valid.']);
        }

        $password = (string) ($data['password'] ?? '');

        if (mb_strlen($password) < 8) {
            throw ValidationException::withMessages(['password' => 'Kata sandi awal minimal 8 karakter.']);
        }

        return DB::transaction(function () use ($application, $name, $email, $password): User {
            $lockedApplication = TenantApplication::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedApplication->status !== TenantApplication::STATUS_APPROVED) {
                throw ValidationException::withMessages(['status' => 'Akun hanya dapat dibuat untuk pendaftaran yang disetujui.']);
            }

            if ($lockedApplication->tenant_id !== null) {
                throw ValidationException::withMessages(['status' => 'Tenant dan akun untuk pendaftaran ini sudah dibuat.']);
            }

            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Email ini sudah digunakan akun SSB lain. Gunakan email admin yang berbeda.']);
            }

            if (! app(TenantSlugRegistry::class)->isAvailableForProvisioning(
                $lockedApplication->slug,
                exceptApplicationId: (string) $lockedApplication->getKey(),
            )) {
                throw ValidationException::withMessages(['status' => 'Slug sudah digunakan tenant lain. Perbarui slug sebelum membuat akun.']);
            }

            if (Permission::query()->doesntExist()) {
                app(PermissionSeeder::class)->run();
            }

            $tenant = Tenant::query()->create([
                'name' => $lockedApplication->academy_name,
                'short_name' => Str::limit(trim($lockedApplication->academy_name), 80, ''),
                'slug' => $lockedApplication->slug,
                'owner_name' => $lockedApplication->contact_name,
                'description' => filled($lockedApplication->message) ? trim((string) $lockedApplication->message) : null,
                'address' => $lockedApplication->address,
                'main_address' => $lockedApplication->address,
                'main_province_code' => $lockedApplication->province_code,
                'main_province' => $lockedApplication->province,
                'main_regency_code' => $lockedApplication->regency_code,
                'main_city' => $lockedApplication->city,
                'main_district_code' => $lockedApplication->district_code,
                'main_district' => $lockedApplication->district,
                'main_village_code' => $lockedApplication->village_code,
                'main_village' => $lockedApplication->village,
                'main_postal_code' => $lockedApplication->postal_code,
                'phone' => $lockedApplication->phone,
                'email' => $email,
                'status' => 'active',
            ]);

            $this->roleProvisioner->provision($tenant);
            $this->startSubscription($lockedApplication, $tenant);

            TenantCmsProfile::query()->firstOrCreate(
                ['tenant_id' => $tenant->getKey()],
                [
                    'vision' => 'Membina pesepak bola usia dini yang berkarakter, disiplin, dan berprestasi.',
                    'missions' => [
                        ['text' => 'Menyelenggarakan program latihan terstruktur sesuai kelompok usia.'],
                        ['text' => 'Mengembangkan teknik dasar, sportivitas, dan mental bertanding.'],
                    ],
                    'curriculum' => 'Kurikulum Pembinaan Usia Dini',
                    'registration_open' => true,
                    'registration_label' => 'Pendaftaran Dibuka',
                    'status' => CmsPublicationStatus::Published,
                    'published_at' => now(),
                ],
            );

            $adminRole = Role::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('code', 'admin')
                ->firstOrFail();

            $user = User::query()->create([
                'tenant_id' => $tenant->getKey(),
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->roles()->sync([$adminRole->getKey()]);
            app(EmployeeService::class)->create($user, [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $user->getKey(),
                'full_name' => $name,
                'address' => $lockedApplication->address,
            ], 'admin');

            $lockedApplication->forceFill(['tenant_id' => $tenant->getKey()])->save();

            $user->notify(new TenantAccountReadyNotification(
                academyName: $lockedApplication->academy_name,
                adminName: $name,
                loginEmail: $email,
                initialPassword: $password,
                loginUrl: route('filament.ssb.auth.login'),
                publicPageUrl: route('ssb.detail', ['slug' => $tenant->slug]),
            ));

            return $user->refresh()->load('roles');
        });
    }

    private function startSubscription(TenantApplication $application, Tenant $tenant): void
    {
        $plan = $application->subscriptionPlan;

        if ($plan === null || $application->month_count === null || ! $this->deploymentMode->subscriptionBillingEnabled()) {
            return;
        }

        $this->subscriptions->start($tenant, $plan, $application->month_count);
    }
}
