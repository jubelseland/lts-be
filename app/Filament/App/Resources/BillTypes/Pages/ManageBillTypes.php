<?php

namespace App\Filament\App\Resources\BillTypes\Pages;

use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;

class ManageBillTypes extends ManageTenantRecords
{
    protected static string $resource = BillTypeResource::class;
}
