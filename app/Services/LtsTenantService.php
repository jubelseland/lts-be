<?php

namespace App\Services;

use App\Enums\CmsPublicationStatus;
use App\Models\Employee;
use App\Models\LtsUser;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PhoneRegistry;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\TenantCmsProfile;
use App\Models\TenantSetting;
use App\Models\User;
use App\Support\EmailNormalizer;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LtsTenantService
{
    public function __construct(
        private readonly TenantSystemRoleProvisioner $roleProvisioner,
        private readonly LocalTenantDomainRegistrar $localDomainRegistrar,
        private readonly LtsTenantAdminAccountService $adminAccountService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, LtsUser | PlatformUser $actor): Tenant
    {
        $name = trim((string) ($data['name'] ?? ''));
        $subdomain = Str::lower(trim((string) ($data['subdomain'] ?? '')));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Nama SSB wajib diisi.']);
        }

        if (! app(TenantSubdomainRegistry::class)->isAvailableForProvisioning($subdomain)) {
            throw ValidationException::withMessages(['subdomain' => 'Subdomain sudah dipakai SSB lain atau masih menunggu persetujuan.']);
        }

        $adminName = trim((string) ($data['admin_name'] ?? ''));
        $adminEmail = EmailNormalizer::normalize($data['admin_email'] ?? null);
        $adminPassword = (string) ($data['admin_password'] ?? '');
        $wantsInitialAdmin = $adminName !== '' || $adminEmail !== null || $adminPassword !== '';

        if ($wantsInitialAdmin) {
            if ($adminName === '') {
                throw ValidationException::withMessages(['admin_name' => 'Nama Super Admin wajib diisi jika menambahkan akun admin awal.']);
            }

            if ($adminEmail === null || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(['admin_email' => 'Email Super Admin wajib diisi dan harus valid.']);
            }

            if ($adminPassword !== '' && mb_strlen($adminPassword) < 8) {
                throw ValidationException::withMessages(['admin_password' => 'Kata sandi minimal 8 karakter.']);
            }

            if (User::query()->where('email', $adminEmail)->exists()) {
                throw ValidationException::withMessages(['admin_email' => 'Email ini sudah digunakan akun SSB lain.']);
            }
        }

        $tenant = DB::transaction(function () use ($data, $name, $subdomain): Tenant {
            if (Permission::query()->doesntExist()) {
                app(PermissionSeeder::class)->run();
            }

            $tenant = Tenant::query()->create([
                'name' => $name,
                'short_name' => filled($data['short_name'] ?? null)
                    ? trim((string) $data['short_name'])
                    : Str::limit($name, 80, ''),
                'slug' => $this->uniqueSlug($subdomain !== '' ? $subdomain : $name),
                'subdomain' => $subdomain,
                'status' => (string) ($data['status'] ?? 'active'),
                'academy_code' => filled($data['academy_code'] ?? null) ? trim((string) $data['academy_code']) : null,
                'owner_name' => filled($data['owner_name'] ?? null) ? trim((string) $data['owner_name']) : null,
                'email' => EmailNormalizer::normalize($data['email'] ?? null),
                'phone' => filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null,
                'main_city' => filled($data['main_city'] ?? null) ? trim((string) $data['main_city']) : null,
                'main_province' => filled($data['main_province'] ?? null) ? trim((string) $data['main_province']) : null,
                'main_address' => filled($data['main_address'] ?? null) ? trim((string) $data['main_address']) : null,
                'address' => filled($data['main_address'] ?? null) ? trim((string) $data['main_address']) : null,
            ]);

            $this->roleProvisioner->provision($tenant);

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

            return $tenant;
        });

        if ($wantsInitialAdmin && $adminEmail !== null) {
            $this->adminAccountService->createSuperAdmin($tenant, [
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => $adminPassword,
                'is_active' => true,
            ], $actor);
        }

        $this->localDomainRegistrar->register((string) $tenant->subdomain);

        Log::notice('Operator created SSB tenant.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
            'subdomain' => $tenant->subdomain,
        ]);

        return $tenant;
    }

    /**
     * Delete a tenant when it has no operational data; returns an error message when blocked.
     */
    public function delete(Tenant $tenant, LtsUser | PlatformUser $actor): ?string
    {
        if ($this->hasOperationalData($tenant)) {
            return 'SSB tidak dapat dihapus karena sudah memiliki data siswa, tim, kompetisi, atau transaksi. Gunakan status Nonaktif atau Ditangguhkan.';
        }

        try {
            DB::transaction(function () use ($tenant): void {
                $tenantId = (string) $tenant->getKey();

                if (Schema::hasTable('tenant_applications')) {
                    TenantApplication::query()
                        ->where('tenant_id', $tenantId)
                        ->update(['tenant_id' => null]);
                }

                if (Schema::hasTable('payment_methods')) {
                    PaymentMethod::query()->where('tenant_id', $tenantId)->delete();
                }

                if (Schema::hasTable('tenant_cms_profiles')) {
                    TenantCmsProfile::query()->where('tenant_id', $tenantId)->delete();
                }

                if (Schema::hasTable('tenant_settings')) {
                    TenantSetting::query()->where('tenant_id', $tenantId)->delete();
                }

                if (Schema::hasTable('phone_registries')) {
                    PhoneRegistry::query()->where('tenant_id', $tenantId)->delete();
                }

                Employee::query()->where('tenant_id', $tenantId)->delete();

                $roleIds = DB::table('roles')->where('tenant_id', $tenantId)->pluck('id')->all();

                if ($roleIds !== []) {
                    DB::table('role_permissions')->whereIn('role_id', $roleIds)->delete();
                    DB::table('user_roles')->whereIn('role_id', $roleIds)->delete();
                    DB::table('roles')->whereIn('id', $roleIds)->delete();
                }

                User::query()->where('tenant_id', $tenantId)->delete();

                $tenant->delete();
            });
        } catch (QueryException) {
            return 'SSB tidak dapat dihapus karena masih terhubung dengan data lain di sistem. Gunakan status Nonaktif atau Ditangguhkan.';
        }

        Log::notice('Operator deleted SSB tenant.', [
            'operator_id' => (string) $actor->getKey(),
            'operator_type' => $actor->getMorphClass(),
            'tenant_id' => (string) $tenant->getKey(),
        ]);

        return null;
    }

    private function hasOperationalData(Tenant $tenant): bool
    {
        $tenantId = (string) $tenant->getKey();

        return $tenant->students()->exists()
            || $tenant->tournamentTeams()->exists()
            || (Schema::hasTable('squads') && DB::table('squads')->where('tenant_id', $tenantId)->exists())
            || (Schema::hasTable('competition_entries') && DB::table('competition_entries')->where('tenant_id', $tenantId)->exists())
            || (Schema::hasTable('finance_bills') && DB::table('finance_bills')->where('tenant_id', $tenantId)->exists())
            || (Schema::hasTable('tournaments') && DB::table('tournaments')->where('tenant_id', $tenantId)->exists())
            || (Schema::hasTable('marketplace_orders') && DB::table('marketplace_orders')->where('tenant_id', $tenantId)->exists());
    }

    private function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'ssb';
        $slug = $base;
        $counter = 2;

        while (Tenant::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
