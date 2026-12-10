<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

class StudentMembershipHistoryRelationManager extends StudentMembershipsRelationManager
{
    protected static ?string $title = 'Riwayat Siswa';

    protected static bool $showHistory = true;
}
