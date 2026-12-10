<?php

namespace Database\Seeders;

use App\Enums\CompetitionTemplateFormat;
use App\Models\CompetitionTemplate;
use Illuminate\Database\Seeder;

class CompetitionTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        CompetitionTemplate::query()->updateOrCreate(
            ['key' => CompetitionTemplate::CUP_SINGLE_MATCH],
            [
                'name' => 'CUP Knockout Satu Pertandingan',
                'format' => CompetitionTemplateFormat::SingleMatch,
                'description' => 'Setiap pasangan bertemu satu kali. Tim yang kalah langsung gugur.',
                'is_active' => true,
            ],
        );

        CompetitionTemplate::query()->updateOrCreate(
            ['key' => CompetitionTemplate::CUP_HOME_AWAY],
            [
                'name' => 'CUP Knockout Kandang–Tandang',
                'format' => CompetitionTemplateFormat::HomeAway,
                'description' => 'Setiap pasangan bertemu dua kali. Pemenang ditentukan dari skor agregat.',
                'is_active' => true,
            ],
        );

        CompetitionTemplate::query()->updateOrCreate(
            ['key' => CompetitionTemplate::LEAGUE_SINGLE_ROUND],
            [
                'name' => 'Liga Satu Putaran',
                'format' => CompetitionTemplateFormat::LeagueSingleRound,
                'description' => 'Setiap tim dalam grup bertemu satu kali. Peringkat ditentukan dari klasemen.',
                'is_active' => true,
            ],
        );

        CompetitionTemplate::query()->updateOrCreate(
            ['key' => CompetitionTemplate::LEAGUE_HOME_AWAY],
            [
                'name' => 'Liga Kandang dan Tandang',
                'format' => CompetitionTemplateFormat::LeagueHomeAway,
                'description' => 'Setiap tim dalam grup bertemu dua kali, masing-masing sekali kandang dan tandang.',
                'is_active' => true,
            ],
        );
    }
}
