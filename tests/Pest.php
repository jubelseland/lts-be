<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\DeploymentMode;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformQris;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\TenantApplication;
use App\Models\User;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// An installation migrates into SaaS mode. Tests start with no mode chosen and pick the one they cover.
uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(fn () => PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => null, 'version' => 0]))
    ->in('Feature');
uses(TestCase::class)->in('Integration');
uses(TestCase::class)->in('Unit');

/**
 * The billing cycles of a plan, written as [months => price].
 *
 * @param  array<int, int>  $prices
 * @return list<array{months: int, price: int}>
 */
function cycles(array $prices): array
{
    return array_map(fn (int $months, int $price): array => ['months' => $months, 'price' => $price], array_keys($prices), $prices);
}

function enableSubscriptionBilling(): void
{
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::SaaSMultiTenant->value,
    ]);
}

function tenantApplicationSuperAdmin(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $user;
}

function validTenantApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'academy_name' => 'SSB Garuda Muda',
        'subdomain' => 'garuda-muda',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@garudamuda.example',
        'phone' => '+6281234567890',
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
        'address' => 'Jl. Lapangan Bola No. 1',
        'website' => 'https://garudamuda.example',
        'message' => 'Kami ingin bergabung dengan Liga Top Skor.',
        'privacy_consent' => '1',
    ], $overrides);
}

function makeTenantApplication(array $overrides = []): TenantApplication
{
    $data = validTenantApplicationPayload([
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
        ...$overrides,
    ]);
    unset($data['privacy_consent']);
    $data['privacy_consent_at'] = now();

    return TenantApplication::query()->create($data);
}

function seedTenantApplicationRegionData(): void
{
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
}

function subscriptionAdmin(string $tenantId, string $roleCode = 'admin'): User
{
    $role = Role::query()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => $roleCode],
        ['name' => ucfirst($roleCode), 'is_system' => true],
    );
    $user = User::factory()->create(['tenant_id' => $tenantId]);
    $user->roles()->sync([$role->getKey()]);

    return $user;
}

function subscriptionQris(): PlatformQris
{
    return PlatformQris::query()->create(['name' => 'QRIS Langganan', 'photo_qris' => 'platform-qris/langganan.webp', 'usages' => ['subscription']]);
}
