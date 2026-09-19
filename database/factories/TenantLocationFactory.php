<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TenantLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantLocation> */
class TenantLocationFactory extends Factory
{
    protected $model = TenantLocation::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Lokasi 1',
            'slot' => 1,
            'address' => fake()->address(),
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'postal_code' => '40132',
            'maps_place_id' => null,
            'maps_formatted_address' => null,
            'maps_embed_url' => null,
            'maps_latitude' => -6.2000000,
            'maps_longitude' => 106.8166667,
        ];
    }
}
