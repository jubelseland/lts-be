<?php

namespace App\Actions\TenantApplications;

use App\Enums\CmsPublicationStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Services\DeploymentModePolicy;
use App\Services\EmployeeService;
use App\Services\LocalTenantDomainRegistrar;
use App\Services\SubscriptionService;
use App\Services\TenantSubdomainRegistry;
use App\Services\TenantSystemRoleProvisioner;
use App\Support\EmailNormalizer;
use Database\Seeders\PermissionSeeder;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProvisionTenantAccount
{
    public function __construct(
        private readonly TenantSystemRoleProvisioner $roleProvisioner,
        private readonly LocalTenantDomainRegistrar $localDomainRegistrar,
        private readonly SubscriptionService $subscriptions,
        private readonly DeploymentModePolicy $deploymentMode,
    ) {}

    /** @param array{name: string, email: string} $data */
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

        return DB::transaction(function () use ($application, $name, $email): User {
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

            if (! app(TenantSubdomainRegistry::class)->isAvailableForProvisioning(
                $lockedApplication->subdomain,
                exceptApplicationId: (string) $lockedApplication->getKey(),
            )) {
                throw ValidationException::withMessages(['status' => 'Subdomain sudah digunakan tenant lain. Perbarui subdomain sebelum membuat akun.']);
            }

            if (Permission::query()->doesntExist()) {
                app(PermissionSeeder::class)->run();
            }

            $tenant = Tenant::query()->create([
                'name' => $lockedApplication->academy_name,
                'short_name' => Str::limit(trim($lockedApplication->academy_name), 80, ''),
                'slug' => $this->tenantSlug($lockedApplication),
                'subdomain' => $lockedApplication->subdomain,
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
                'password' => Str::random(64),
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
            $this->sendPasswordSetupLink($user);

            $subdomain = (string) $tenant->subdomain;
            DB::afterCommit(function () use ($subdomain): void {
                $this->localDomainRegistrar->register($subdomain);
            });

            return $user->refresh()->load('roles');
        });
    }

    private function startSubscription(TenantApplication $application, Tenant $tenant): void
    {
        $plan = $application->subscriptionPlan;

        if ($plan === null || $application->billing_cycle === null || ! $this->deploymentMode->subscriptionBillingEnabled()) {
            return;
        }

        $this->subscriptions->start($tenant, $plan, $application->billing_cycle, $application->month_count ?? 1);
    }

    private function tenantSlug(TenantApplication $application): string
    {
        $slug = Str::slug($application->subdomain);

        if (Tenant::query()->where('slug', $slug)->exists()) {
            return Str::limit($slug, 140, '') . '-' . Str::lower(Str::random(8));
        }

        return $slug;
    }

    private function sendPasswordSetupLink(User $user): void
    {
        $panel = Filament::getPanel('ssb');
        $token = Password::broker($panel->getAuthPasswordBroker())->createToken($user);
        $notification = new ResetPasswordNotification($token);
        $notification->url = $panel->getResetPasswordUrl($token, $user);

        Notification::sendNow($user, $notification);
    }
}
