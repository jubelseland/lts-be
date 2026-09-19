<?php

namespace App\Filament\App\Resources\InjuryReferrals\Pages;

use App\Filament\App\Resources\InjuryReferrals\InjuryReferralResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;

class ManageInjuryReferrals extends ManageTenantRecords
{
    protected static string $resource = InjuryReferralResource::class;
}
