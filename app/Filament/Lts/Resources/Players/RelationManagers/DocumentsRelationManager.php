<?php

namespace App\Filament\Lts\Resources\Players\RelationManagers;

use App\Enums\PlayerDocumentType;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerDocument;
use App\Services\PlayerDocumentStorage;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('players.verify');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('type')->label('Jenis')->badge(),
            TextColumn::make('label')->label('Keterangan')->placeholder('—'),
            TextColumn::make('original_name')->label('Berkas')->limit(36)->tooltip(fn (PlayerDocument $record): string => $record->original_name),
            TextColumn::make('created_at')->label('Diunggah')->dateTime('d M Y H:i')->sortable(),
        ])->headerActions([
            Action::make('addDocument')->label('Tambah Dokumen')->schema([
                Select::make('type')->label('Jenis dokumen')->options(PlayerDocumentType::class)->required(),
                TextInput::make('label')->label('Keterangan')->maxLength(180),
                FileUpload::make('file')->label('Dokumen')->acceptedFileTypes([
                    'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
                ])->maxSize(10240)->storeFiles(false)->required()
                    ->helperText('PDF, JPEG, PNG, atau WebP. Maksimal 10 MB.'),
                DatePicker::make('issued_at')->label('Tanggal terbit')->native(false),
                DatePicker::make('expires_at')->label('Tanggal kedaluwarsa')->native(false),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000),
            ])->visible(fn (): bool => auth('lts')->user()?->hasPermission('players.verify') ?? false)
                ->action(function (array $data, PlayerDocumentStorage $storage): void {
                    $file = $data['file'] ?? null;
                    $player = $this->getOwnerRecord();
                    $actor = auth('lts')->user();

                    if (! $file instanceof UploadedFile || ! $player instanceof Player || ! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['file' => 'Pilih dokumen yang valid.']);
                    }

                    $storage->store(
                        $player,
                        $actor,
                        PlayerDocumentType::from($data['type']),
                        $file,
                        $data['label'] ?? null,
                        $data['issued_at'] ?? null,
                        $data['expires_at'] ?? null,
                        $data['notes'] ?? null,
                    );
                }),
        ])->recordActions([
            Action::make('download')->label('Unduh')->icon('heroicon-o-arrow-down-tray')
                ->url(fn (PlayerDocument $record): string => route('lts.player-documents.download', ['document' => $record]))
                ->visible(fn (): bool => auth('lts')->user()?->hasAnyPermission('players.verify', 'rosters.verify') ?? false),
        ])->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada dokumen pemain')
            ->emptyStateDescription('Dokumen pendukung hanya dapat diakses oleh petugas verifikasi.');
    }
}
