<?php

namespace App\Filament\App\Resources\Squads\Pages;

use App\Filament\App\Resources\Squads\SquadResource;
use Filament\Resources\Pages\ViewRecord;

class ViewManagedSquad extends ViewRecord
{
    protected static string $resource = SquadResource::class;

    protected static ?string $title = 'Detail Manajemen Tim';

    protected static ?string $breadcrumb = 'Detail Manajemen';
}
