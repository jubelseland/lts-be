<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

class CoachAssignmentHistoryRelationManager extends CoachAssignmentsRelationManager
{
    protected static ?string $title = 'Riwayat Pelatih';

    protected static bool $showHistory = true;
}
