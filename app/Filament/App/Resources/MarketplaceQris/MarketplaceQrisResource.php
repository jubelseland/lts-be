<?php

namespace App\Filament\App\Resources\MarketplaceQris;

use App\Filament\App\Resources\MarketplaceQris\Pages\ManageMarketplaceQris;
use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceQris;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
            Section::make('QRIS Marketplace')
                ->description('Unggah satu gambar QRIS aktif. Saat mengganti gambar, file QRIS lama akan dibersihkan otomatis.')
                ->schema([
                    FileUpload::make('photo_qris')
                        ->label('Foto QRIS')
                        ->image()
                        ->disk('s3')
                        ->visibility('public')
                        ->previewable(false)
                        ->directory('marketplace/qris')
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->helperText('Gunakan gambar QRIS yang jelas dan mudah dipindai. ' . ImageStorage::uploadHelperText())
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, 'marketplace/qris', 'public'))
                        ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'marketplace/qris'))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->columnSpanFull(),
                ])
                ->columns(1)
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            ImageColumn::make('photo_qris')->label('Foto QRIS')->disk('s3')->visibility('public')->square()->imageSize(80),
            TextColumn::make('created_at')->label('Dibuat')->dateTime()->timezone(fn (): string => static::tenantTimezone()),
            TextColumn::make('updated_at')->label('Diperbarui')->dateTime()->timezone(fn (): string => static::tenantTimezone()),
        ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('updated_at')->orderByDesc('id'))
            ->recordActions([
                EditAction::make()
                    ->modalWidth(Width::TwoExtraLarge)
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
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
