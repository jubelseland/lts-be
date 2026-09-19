<?php

namespace Database\Factories;

use App\Models\HealthPartner;
use App\Models\Injury;
use App\Models\InjuryReferral;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InjuryReferral> */
class InjuryReferralFactory extends Factory
{
    protected $model = InjuryReferral::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'injury_id' => Injury::factory(), 'health_partner_id' => HealthPartner::factory(), 'referral_date' => now()->toDateString(), 'status' => 'referred', 'referred_by' => User::factory(), 'document_path' => null, 'follow_up_notes' => null];
    }
}
