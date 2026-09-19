<?php

namespace App\Filament\App\Resources\Tournaments\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Tournaments\TournamentResource;

class ManageTournaments extends ManageTenantRecords
{
    protected static string $resource = TournamentResource::class;
}
