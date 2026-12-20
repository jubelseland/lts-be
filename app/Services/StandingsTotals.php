<?php

namespace App\Services;

use App\Models\CompetitionEntry;

final class StandingsTotals
{
    public int $played = 0;

    public int $wins = 0;

    public int $draws = 0;

    public int $losses = 0;

    public int $goalsFor = 0;

    public int $goalsAgainst = 0;

    public int $points = 0;

    public int $fairPlayPoints = 0;

    public function __construct(public CompetitionEntry $entry) {}
}
