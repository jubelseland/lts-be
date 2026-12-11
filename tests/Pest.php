<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\DeploymentMode;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformSetting;
use App\Models\TenantApplication;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(TestCase::class)->in('Integration');
uses(TestCase::class)->in('Unit');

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
