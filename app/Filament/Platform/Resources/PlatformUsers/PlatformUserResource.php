<?php

namespace App\Filament\Platform\Resources\PlatformUsers;

use App\Filament\Platform\Resources\PlatformResource;
use App\Models\PlatformUser;

class PlatformUserResource extends PlatformResource
{
    protected static ?string $model = PlatformUser::class;

    protected static ?string $navigationLabel = 'Platform Users';

    protected static ?string $modelLabel = 'platform user';

    protected static ?string $pluralModelLabel = 'platform users';

    protected static array $formFields = [
        'name' => 'text',
        'email' => 'text',
        'password' => 'password',
        'is_active' => 'boolean',
    ];

    protected static array $tableFields = [
        'name' => 'text',
        'email' => 'text',
        'is_active' => 'badge',
        'last_login_at' => 'datetime',
    ];

    protected static array $mobileHiddenTableFields = ['email', 'last_login_at'];

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePlatformUsers::route('/'),
        ];
    }
}
