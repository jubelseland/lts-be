<?php

namespace App\Filament\App\Resources\TournamentMatches\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\TournamentMatches\TournamentMatchResource;

class ManageTournamentMatches extends ManageTenantRecords
{
    protected static string $resource = TournamentMatchResource::class;
}
