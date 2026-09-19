<?php

namespace App\Filament\App\Resources\StudentFeeOverrides\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\StudentFeeOverrides\StudentFeeOverrideResource;

class ManageStudentFeeOverrides extends ManageTenantRecords
{
    protected static string $resource = StudentFeeOverrideResource::class;
}
