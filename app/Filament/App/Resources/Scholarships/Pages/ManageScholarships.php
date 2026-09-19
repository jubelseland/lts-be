<?php

namespace App\Filament\App\Resources\Scholarships\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Scholarships\ScholarshipResource;

class ManageScholarships extends ManageTenantRecords
{
    protected static string $resource = ScholarshipResource::class;
}
