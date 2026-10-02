<?php

namespace App\Filament\App\Resources\MarketplaceQris;

use App\Filament\App\Resources\MarketplaceQris\Pages\ManageMarketplaceQris;
use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceQris;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class MarketplaceQrisResource extends TenantResource
{
    protected static ?string $model = MarketplaceQris::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string | UnitEnum | null $navigationGroup = 'Toko Merchandise';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'QRIS Marketplace';

    protected static ?string $modelLabel = 'QRIS Marketplace';

    protected static ?string $pluralModelLabel = 'QRIS Marketplace';

    protected static string $viewPermission = 'marketplace.qris.view';

    protected static ?string $createPermission = 'marketplace.qris.manage';

    protected static ?string $updatePermission = 'marketplace.qris.manage';

    protected static ?string $deletePermission = 'marketplace.qris.manage';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            FileUpload::make('photo_qris')
                ->label('Foto QRIS')
                ->image()
                ->disk('s3')
                ->visibility('public')
                ->directory('marketplace/qris')
                ->maxSize(ImageStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, 'marketplace/qris', 'public'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'marketplace/qris'))
                ->required(fn (string $operation): bool => $operation === 'create'),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            ImageColumn::make('photo_qris')->label('Foto QRIS')->state(fn (MarketplaceQris $record): ?string => ImageStorage::publicUrl($record->photo_qris))->square()->imageSize(80),
            TextColumn::make('created_at')->label('Dibuat')->dateTime()->timezone(fn (): string => static::tenantTimezone()),
            TextColumn::make('updated_at')->label('Diperbarui')->dateTime()->timezone(fn (): string => static::tenantTimezone()),
        ]);
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return parent::canCreate() && $user instanceof Model && ! static::getEloquentQuery()->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMarketplaceQris::route('/'),
        ];
    }
}
