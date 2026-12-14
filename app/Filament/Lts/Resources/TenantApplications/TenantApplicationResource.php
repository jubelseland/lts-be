<?php

namespace App\Filament\Lts\Resources\TenantApplications;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Filament\Lts\Resources\TenantApplications\Schemas\TenantApplicationInfolist;
use App\Filament\Lts\Resources\TenantApplications\Tables\TenantApplicationsTable;
use App\Models\TenantApplication;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TenantApplicationResource extends LtsResource
{
    protected static ?string $slug = 'tenant-applications';

    protected static ?string $model = TenantApplication::class;

    protected static ?string $viewPermission = 'tenant-applications.view';

    protected static ?string $managePermission = 'tenant-applications.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string | UnitEnum | null $navigationGroup = 'Kelola SSB';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Pendaftaran SSB';

    protected static ?string $modelLabel = 'pendaftaran SSB';

    protected static ?string $pluralModelLabel = 'pendaftaran SSB';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return TenantApplicationsTable::configure($table, static::class);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TenantApplicationInfolist::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenantApplications::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows('tenant-applications.manage');
    }

    public static function getNavigationBadge(): ?string
    {
        $pendingApplications = TenantApplication::query()
            ->where('status', TenantApplication::STATUS_PENDING)
            ->count();

        return $pendingApplications > 0 ? (string) $pendingApplications : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['reviewer', 'platformReviewer']);
    }
}
