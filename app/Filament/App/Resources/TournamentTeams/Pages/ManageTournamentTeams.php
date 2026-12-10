<?php

namespace App\Filament\App\Resources\TournamentTeams\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;

class ManageTournamentTeams extends ManageTenantRecords
{
    protected static string $resource = TournamentTeamResource::class;
}
