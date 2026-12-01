<?php

namespace Database\Factories;

use App\Enums\PlayerDocumentType;
use App\Models\Player;
use App\Models\PlayerDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlayerDocument>
 */
class PlayerDocumentFactory extends Factory
{
    protected $model = PlayerDocument::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'type' => PlayerDocumentType::Other,
            'label' => null,
            'original_name' => 'evidence.pdf',
            'file_path' => 'players/' . fake()->uuid() . '/' . fake()->uuid() . '.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'issued_at' => null,
            'expires_at' => null,
            'notes' => null,
            'created_by_lts_user_id' => null,
        ];
    }
}
