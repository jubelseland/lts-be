<?php

namespace Database\Seeders;

use App\Models\FeaturedSsb;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Registers Bina Banua FC as a showcase SSB: listed on the landing page (and pickable in its CMS), linking to its own website, and hidden from every other feature.
 */
class BinaBanuaSsbSeeder extends Seeder
{
    public const SLUG = 'bina-banua';

    public function run(): void
    {
        $tenant = Tenant::withLandingOnly()->firstOrNew(['slug' => self::SLUG]);
        $isNew = ! $tenant->exists;

        $tenant->fill([
            'name' => 'Bina Banua FC',
            'short_name' => 'Bina Banua',
            'main_province_code' => '31',
            'main_province' => 'DKI Jakarta',
            'main_regency_code' => '31.74',
            'main_city' => 'Jakarta Selatan',
            'main_address' => 'Lapangan Blok S, Jl. Birah III No. 8, Kebayoran Baru, Jakarta Selatan',
            'logo_path' => $tenant->logo_path ?: asset('images/landing/bb-logo.webp'),
            'external_url' => 'https://binnabanuafc.com/',
            'is_landing_only' => true,
            'status' => 'active',
        ])->save();

        if ($isNew && FeaturedSsb::query()->exists()) {
            FeaturedSsb::query()->firstOrCreate(['tenant_id' => $tenant->getKey()], ['sort_order' => 0]);
        }
    }
}
