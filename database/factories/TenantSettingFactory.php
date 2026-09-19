<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TenantSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantSetting> */
class TenantSettingFactory extends Factory
{
    protected $model = TenantSetting::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'timezone' => 'Asia/Makassar'];
    }
}
