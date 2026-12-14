<?php

namespace App\Filament\Platform\Resources\Tenants;

use App\Filament\Lts\Resources\Tenants\TenantResource as LtsTenantResource;
use App\Filament\Platform\Concerns\AuthorizesPlatformOperator;

class TenantResource extends LtsTenantResource
{
    use AuthorizesPlatformOperator;

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'view' => Pages\ViewTenant::route('/{record}'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
