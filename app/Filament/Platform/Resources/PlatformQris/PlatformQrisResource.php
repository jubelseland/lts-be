<?php

namespace App\Filament\Platform\Resources\PlatformQris;

use App\Enums\PlatformQrisUsage;
use App\Filament\Platform\Resources\PlatformQris\Pages\ManagePlatformQris;
use App\Filament\Platform\Resources\PlatformResource;
use App\Models\PlatformQris;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class PlatformQrisResource extends PlatformResource
{
    protected static ?string $slug = 'platform-qris';

    protected static ?string $model = PlatformQris::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string | UnitEnum | null $navigationGroup = 'Pengaturan Pembayaran';

    protected static ?string $navigationLabel = 'QRIS Platform';

    protected static ?string $modelLabel = 'QRIS platform';

    protected static ?string $pluralModelLabel = 'QRIS platform';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('QRIS Platform')
                ->description('QRIS milik platform. Siswa membayar tagihan SSB, dan SSB membayar langganan, ke QRIS yang dipilih untuk kegunaan itu lalu mengunggah bukti pembayaran.')
                ->schema([
                    TextInput::make('name')->label('Nama QRIS')->default('QRIS Pembayaran Tagihan')->required()->maxLength(120),
                    TextInput::make('merchant_name')->label('Nama merchant')->maxLength(180),
                    CheckboxList::make('usages')
                        ->label('Dipakai untuk')
                        ->options(PlatformQrisUsage::class)
                        ->default([PlatformQrisUsage::StudentBill->value])
                        ->helperText('Satu QRIS aktif per kegunaan. Kegunaan yang dipilih di sini dilepas dari QRIS lain.')
                        ->columns(2)
                        ->columnSpanFull(),
                    FileUpload::make('photo_qris')
                        ->label('Gambar QRIS')
                        ->image()
                        ->disk('s3')
                        ->visibility('public')
                        ->previewable(false)
                        ->directory(PlatformQris::IMAGE_DIRECTORY)
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->helperText('Gunakan gambar QRIS yang jelas dan mudah dipindai. ' . ImageStorage::uploadHelperText())
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, PlatformQris::IMAGE_DIRECTORY, 'public'))
                        ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, PlatformQris::IMAGE_DIRECTORY))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->columnSpanFull(),
                    Textarea::make('instructions')
                        ->label('Panduan pembayaran (opsional)')
                        ->rows(2)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo_qris')->label('Gambar QRIS')->disk('s3')->visibility('public')->square()->imageSize(80),
                TextColumn::make('name')->label('Nama QRIS')->searchable(),
                TextColumn::make('merchant_name')->label('Merchant')->placeholder('—'),
                TextColumn::make('usages')
                    ->label('Dipakai untuk')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PlatformQrisUsage::from($state)->getLabel())
                    ->placeholder('Tidak dipakai'),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d M Y H:i')->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('updated_at')->orderByDesc('id'))
            ->recordActions([
                EditAction::make()->modalWidth(Width::TwoExtraLarge),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Belum ada QRIS platform')
            ->emptyStateDescription('Tambahkan gambar QRIS agar tagihan siswa dan langganan SSB dapat dibayar dengan unggah bukti pembayaran.');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePlatformQris::route('/')];
    }
}
