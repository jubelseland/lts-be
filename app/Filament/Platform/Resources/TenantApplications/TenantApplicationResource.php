<?php

namespace App\Filament\Platform\Resources\TenantApplications;

use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource as LtsTenantApplicationResource;
use App\Filament\Platform\Concerns\AuthorizesPlatformOperator;

class TenantApplicationResource extends LtsTenantApplicationResource
{
    use AuthorizesPlatformOperator;

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenantApplications::route('/'),
        ];
    }
}
