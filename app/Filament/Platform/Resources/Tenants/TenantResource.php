<?php

namespace App\Filament\Platform\Resources\Tenants;

use App\Filament\Platform\Resources\PlatformResource;
use App\Models\Tenant;
use App\Services\TenantSubdomainRegistry;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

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
        'subdomain' => 'text',
        'slug' => 'text',
        'status' => 'badge',
    ];

    protected static array $mobileHiddenTableFields = ['slug'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama tenant')->required()->maxLength(150),
            TextInput::make('slug')->label('Slug internal')->required()->alphaDash()->maxLength(150)->unique(ignoreRecord: true),
            TextInput::make('subdomain')
                ->label('Subdomain portal')
                ->required()
                ->maxLength(63)
                ->regex('/\\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\z/')
                ->helperText('Alamat portal: subdomain.' . config('tenancy.base_domain'))
                ->rules([
                    function (?Model $record): Closure {
                        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if (! app(TenantSubdomainRegistry::class)->isAvailableForProvisioning(
                                (string) $value,
                                $record instanceof Tenant ? (string) $record->getKey() : null,
                            )) {
                                $fail('Subdomain sudah dipakai tenant lain atau masih menunggu persetujuan.');
                            }
                        };
                    },
                ]),
            Textarea::make('address')->label('Alamat')->rows(3),
            TextInput::make('phone')->label('Telepon')->maxLength(30),
            TextInput::make('email')->label('Email')->email()->maxLength(150),
            TextInput::make('status')->label('Status')->required()->maxLength(20),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTenants::route('/'),
        ];
    }
}
