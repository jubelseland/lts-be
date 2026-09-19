<?php

namespace App\Filament\Platform\Resources\Tenants;

use App\Filament\Platform\Resources\PlatformResource;
use App\Models\Tenant;

class TenantResource extends PlatformResource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $navigationLabel = 'Tenants';

    protected static ?string $modelLabel = 'tenant';

    protected static ?string $pluralModelLabel = 'tenants';

    protected static array $formFields = [
        'name' => 'text',
        'slug' => 'text',
        'address' => 'textarea',
        'phone' => 'text',
        'email' => 'text',
        'status' => 'text',
    ];

    protected static array $tableFields = [
        'name' => 'text',
        'slug' => 'text',
        'status' => 'badge',
    ];

    protected static array $mobileHiddenTableFields = ['slug'];

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTenants::route('/'),
        ];
    }
}
