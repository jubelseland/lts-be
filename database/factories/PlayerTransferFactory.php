<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\Player;
use App\Models\PlayerClubMembership;
use App\Models\PlayerTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlayerTransfer>
 */
class PlayerTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'from_membership_id' => fn (array $attributes): string => (string) PlayerClubMembership::factory()->create([
                'player_id' => $attributes['player_id'],
                'club_id' => Club::factory()->create()->getKey(),
                'started_at' => today()->subYear()->toDateString(),
                'ended_at' => null,
            ])->getKey(),
            'to_club_id' => Club::factory(),
            'effective_date' => today()->addDay()->toDateString(),
            'status' => 'pending',
            'reason' => null,
            'requested_by_lts_user_id' => null,
            'reviewed_at' => null,
            'reviewed_by_lts_user_id' => null,
            'rejection_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_lts_user_id' => null,
            'cancellation_reason' => null,
            'resulting_membership_id' => null,
        ];
    }
}
