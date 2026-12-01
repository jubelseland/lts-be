<?php

namespace App\Filament\App\Resources\TenantCmsProfiles;

use App\Filament\App\Resources\TenantCmsProfiles\Pages\CreateTenantCmsProfile;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\EditTenantCmsProfile;
use App\Filament\App\Resources\TenantCmsProfiles\Pages\ListTenantCmsProfiles;
use App\Filament\App\Resources\TenantCmsProfiles\Schemas\TenantCmsProfileForm;
use App\Filament\App\Resources\TenantCmsProfiles\Tables\TenantCmsProfilesTable;
use App\Filament\App\Resources\TenantResource;
use App\Models\TenantCmsProfile;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** @extends TenantResource<TenantCmsProfile> */
class TenantCmsProfileResource extends TenantResource
{
    protected static ?string $model = TenantCmsProfile::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Konten';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Profil SSB Publik';

    protected static ?string $modelLabel = 'profil SSB publik';

    protected static ?string $pluralModelLabel = 'profil SSB publik';

    protected static string $viewPermission = 'tenant.profile.view';

    protected static ?string $createPermission = 'tenant.profile.update';

    protected static ?string $updatePermission = 'tenant.profile.update';

    protected static ?string $deletePermission = 'tenant.profile.update';

    public static function form(Schema $schema): Schema
    {
        return TenantCmsProfileForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantCmsProfilesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenantCmsProfiles::route('/'),
            'create' => CreateTenantCmsProfile::route('/create'),
            'edit' => EditTenantCmsProfile::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return parent::canCreate() && ! static::getEloquentQuery()->exists();
    }
}
