<?php

namespace App\Filament\App\Resources\CoachAttendances\Pages;

use App\Filament\App\Resources\CoachAttendances\CoachAttendanceResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;

class ManageCoachAttendances extends ManageTenantRecords
{
    protected static string $resource = CoachAttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
