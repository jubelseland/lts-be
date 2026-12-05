<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\User;
use App\Services\StudentDocumentService;
use App\Support\DocumentStorage;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class StudentDocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Dokumen';

    protected static ?string $modelLabel = 'Dokumen';

    protected static ?string $pluralModelLabel = 'Dokumen';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Student
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('student.document.manage'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        $student = $this->getOwnerRecord();

        return $table
            ->columns([
                TextColumn::make('document_type')
                    ->label('Jenis dokumen')
                    ->state(fn (StudentDocument $record): ?string => StudentDocument::documentTypeLabel($record->document_type, $record->student?->nationality))
                    ->badge(),
                TextColumn::make('original_name')
                    ->label('File')
                    ->state(fn (StudentDocument $record): string => $record->original_name ?: basename($record->file_path))
                    ->searchable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->with('student:id,tenant_id,nationality')
                ->orderByDesc('created_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('createDocument')
                    ->label('Upload Dokumen')
                    ->modalHeading('Upload Dokumen')
                    ->modalSubmitActionLabel('Upload')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (): array => $this->formComponents(false))
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data, Action $action) use ($student): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $student instanceof Student, 403);

                        try {
                            app(StudentDocumentService::class)->createForAdmin($user, $student, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal mengunggah dokumen')
                                ->body($exception->getMessage())
                                ->send();

                            $action->halt();
                        }

                        Notification::make()
                            ->success()
                            ->title('Dokumen berhasil diunggah')
                            ->send();

                        $this->refreshRelationTable(resetPage: true);
                    }),
            ])
            ->recordActions([
                Action::make('viewDocument')
                    ->label('Lihat dokumen')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat dokumen')
                    ->url(fn (StudentDocument $record): ?string => DocumentStorage::temporaryUrl($record->file_path, $record->original_name, $record->mime_type))
                    ->openUrlInNewTab()
                    ->visible(fn (StudentDocument $record): bool => static::canManage() && filled($record->file_path)),
                Action::make('editDocument')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah dokumen')
                    ->modalHeading('Ubah Dokumen')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (): array => $this->formComponents(true))
                    ->fillForm(fn (StudentDocument $record): array => $record->only([
                        'document_type',
                        'file_path',
                        'original_name',
                    ]))
                    ->visible(fn (StudentDocument $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === (string) $student?->getKey())
                    ->action(function (StudentDocument $record, array $data, Action $action) use ($student): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $student instanceof Student, 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id
                            && (string) $record->student_id === (string) $student->getKey(), 404);

                        try {
                            app(StudentDocumentService::class)->updateForAdmin($user, $record, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal memperbarui dokumen')
                                ->body($exception->getMessage())
                                ->send();

                            $action->halt();
                        }

                        Notification::make()
                            ->success()
                            ->title('Dokumen berhasil diperbarui')
                            ->send();

                        $this->refreshRelationTable();
                    }),
                Action::make('deleteDocument')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus dokumen')
                    ->modalHeading('Hapus Dokumen')
                    ->requiresConfirmation()
                    ->visible(fn (StudentDocument $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === (string) $student?->getKey())
                    ->action(function (StudentDocument $record) use ($student): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $student instanceof Student, 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id
                            && (string) $record->student_id === (string) $student->getKey(), 404);

                        try {
                            app(StudentDocumentService::class)->deleteForAdmin($user, $record);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menghapus dokumen')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Dokumen berhasil dihapus')
                            ->send();

                        $this->refreshRelationTable();
                    }),
            ]);
    }

    private function refreshRelationTable(bool $resetPage = false): void
    {
        if ($resetPage) {
            $this->resetPage();
        }

        $this->flushCachedTableRecords();
        $this->forceRender();
    }

    /** @return array<int, Component> */
    private function formComponents(bool $isEdit = false): array
    {
        $student = isset($this->ownerRecord) ? $this->getOwnerRecord() : null;
        $uploadedTypes = $student instanceof Student
            ? $student->documents()->pluck('document_type')->all()
            : [];
        $options = collect(StudentDocument::documentTypeOptions($student?->nationality))
            ->map(fn (string $label, string $type): string => in_array($type, $uploadedTypes, true)
                ? $label . ' (File sudah ter-upload)'
                : $label)
            ->all();
        $allowedTypes = array_keys(StudentDocument::documentTypeOptions($student?->nationality));

        return [
            Select::make('document_type')
                ->label('Jenis dokumen')
                ->options($options)
                ->native(false)
                ->disableOptionWhen(fn (string $value, Get $get): bool => in_array($value, $uploadedTypes, true) && $value !== $get('document_type'))
                ->disabled($isEdit)
                ->dehydrated()
                ->required()
                ->rules($isEdit ? [] : [
                    Rule::in($allowedTypes),
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($student): void {
                        if (! $student instanceof Student || blank($value)) {
                            return;
                        }

                        if ($student->documents()->where('document_type', $value)->exists()) {
                            $fail('File untuk jenis dokumen ini sudah ter-upload. Gunakan fitur ubah dokumen.');
                        }
                    },
                ])
                ->validationMessages([
                    'required' => 'Jenis dokumen wajib dipilih.',
                    'in' => 'Jenis dokumen tidak valid.',
                ]),
            FileUpload::make('file_path')
                ->label('File')
                ->disk('s3')
                ->visibility('private')
                ->previewable(false)
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->helperText(DocumentStorage::uploadHelperText())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'students/documents'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'students/documents'))
                ->storeFileNamesIn('original_name')
                ->required()
                ->validationMessages([
                    'required' => 'File dokumen wajib diunggah.',
                    'max' => 'Ukuran file dokumen melebihi batas maksimal.',
                    'mimetypes' => 'Format file dokumen tidak didukung.',
                ]),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('student.document.manage'));
    }
}
