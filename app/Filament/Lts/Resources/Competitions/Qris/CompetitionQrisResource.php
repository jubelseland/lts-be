<?php

namespace App\Filament\Lts\Resources\Competitions\Qris;

use App\Filament\Lts\Resources\Competitions\Qris\Pages\ManageCompetitionQris;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionQris;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class CompetitionQrisResource extends LtsResource
{
    protected static ?string $slug = 'competition-qris';

    protected static ?string $model = CompetitionQris::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan Kompetisi';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'QRIS Statis';

    protected static ?string $modelLabel = 'QRIS statis';

    protected static ?string $pluralModelLabel = 'QRIS statis';

    public static function canViewAny(): bool
    {
        return static::allows(
            'entries.view',
            'entries.manage',
            'competition-finance.view',
            'competition-finance.manage',
            'competitions.view',
            'competitions.manage',
        );
    }

    public static function canCreate(): bool
    {
        return static::allows('entries.manage', 'competition-finance.manage', 'competitions.manage')
            && ! static::getEloquentQuery()->exists();
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows('entries.manage', 'competition-finance.manage', 'competitions.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows('entries.manage', 'competition-finance.manage', 'competitions.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('QRIS Statis Pendaftaran Kompetisi')
                ->description('Unggah satu gambar QRIS statis aktif untuk pendaftaran kompetisi. Cukup ubah QRIS ini apabila ingin mengganti gambar atau detailnya.')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama QRIS')
                        ->default('QRIS Pendaftaran Kompetisi')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('merchant_name')
                        ->label('Nama merchant')
                        ->placeholder('Contoh: Liga TopSkor Indonesia')
                        ->maxLength(180),
                    FileUpload::make('photo_qris')
                        ->label('Gambar QRIS Statis')
                        ->image()
                        ->disk('s3')
                        ->visibility('public')
                        ->previewable(false)
                        ->directory('competition/qris')
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->helperText('Gunakan gambar QRIS yang jelas dan mudah dipindai. ' . ImageStorage::uploadHelperText())
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, 'competition/qris', 'public'))
                        ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'competition/qris'))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->columnSpanFull(),
                    Textarea::make('instructions')
                        ->label('Panduan pembayaran (opsional)')
                        ->placeholder('Contoh: Pindai QRIS di atas sesuai nominal tagihan, lalu unggah foto/screenshot bukti pembayaran.')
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
                ImageColumn::make('photo_qris')
                    ->label('Gambar QRIS')
                    ->disk('s3')
                    ->visibility('public')
                    ->square()
                    ->imageSize(80),
                TextColumn::make('name')
                    ->label('Nama QRIS')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('merchant_name')
                    ->label('Merchant')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('updated_at')->orderByDesc('id'))
            ->recordActions([
                EditAction::make()
                    ->modalWidth(Width::TwoExtraLarge)
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
            ])
            ->emptyStateHeading('Belum ada QRIS statis')
            ->emptyStateDescription('Tambahkan gambar QRIS statis agar SSB dapat melakukan pembayaran pendaftaran kompetisi secara langsung.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCompetitionQris::route('/'),
        ];
    }
}
