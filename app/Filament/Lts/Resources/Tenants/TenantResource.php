<?php

namespace App\Filament\Lts\Resources\Tenants;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Lts\Resources\Tenants\Pages\EditTenant;
use App\Filament\Lts\Resources\Tenants\Pages\ListTenants;
use App\Filament\Lts\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Lts\Resources\Tenants\RelationManagers\TenantAdminUsersRelationManager;
use App\Filament\Lts\Resources\Tenants\Schemas\TenantForm;
use App\Filament\Lts\Resources\Tenants\Tables\TenantsTable;
use App\Models\Tenant;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TenantResource extends LtsResource
{
    protected static ?string $slug = 'tenants';

    protected static ?string $model = Tenant::class;

    protected static ?string $viewPermission = 'tenant-applications.view';

    protected static ?string $managePermission = 'tenant-applications.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string | UnitEnum | null $navigationGroup = 'Kelola SSB';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Daftar SSB';

    protected static ?string $modelLabel = 'SSB';

    protected static ?string $pluralModelLabel = 'Daftar SSB';

    public static function form(Schema $schema): Schema
    {
        return TenantForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantsTable::configure($table, static::class);
    }

    public static function getRelations(): array
    {
        return [
            TenantAdminUsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'view' => ViewTenant::route('/{record}'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return static::allows('tenant-applications.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows('tenant-applications.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows('tenant-applications.manage');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'zone.region',
                'users' => fn ($query) => $query
                    ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('roles.code', 'admin'))
                    ->with('employee:id,user_id,full_name')
                    ->orderByDesc('is_active')
                    ->orderBy('created_at'),
            ])
            ->withCount([
                'students',
                'employees',
                'users as active_super_admins_count' => fn (Builder $query): Builder => $query
                    ->where('is_active', true)
                    ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery
                        ->whereColumn('roles.tenant_id', 'users.tenant_id')
                        ->where('roles.code', 'admin')),
            ]);
    }
}
