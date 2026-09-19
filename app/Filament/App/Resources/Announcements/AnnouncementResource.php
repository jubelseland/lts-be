<?php

namespace App\Filament\App\Resources\Announcements;

use App\Actions\Announcement\PublishAnnouncement;
use App\Actions\Announcement\SaveAnnouncementTarget;
use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class AnnouncementResource extends TenantResource
{
    protected static ?string $model = Announcement::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Konten';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Pengumuman';

    protected static ?string $modelLabel = 'Pengumuman';

    protected static ?string $pluralModelLabel = 'Pengumuman';

    protected static string $viewPermission = 'announcement.view';

    protected static ?string $createPermission = 'announcement.create';

    protected static ?string $updatePermission = 'announcement.update';

    protected static ?string $deletePermission = 'announcement.delete';

    protected static array $formFields = ['title_id' => 'text', 'content_id' => 'textarea', 'attachment_path' => ['type' => 'image', 'directory' => 'announcements/attachments'], 'status' => 'badge', 'expires_at' => 'datetime'];

    protected static array $tableFields = ['title_id' => 'text', 'status' => 'badge', 'published_at' => 'datetime', 'expires_at' => 'datetime'];

    protected static array $filters = ['status' => ['draft' => 'Draf', 'published' => 'Terbit']];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::announcementFormComponents());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('attachment_path')
                    ->label('Gambar')
                    ->state(fn (Announcement $record): ?string => static::imageAttachmentUrl($record))
                    ->imageSize(64)
                    ->square(),
                TextColumn::make('title_id')->label('Judul')->state(fn (Announcement $record): ?string => $record->translated('title'))->searchable(false)->sortable(false),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'draft' => 'Draf',
                        'published' => 'Terbit',
                        default => (string) $state,
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'draft' => 'gray',
                        'published' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('Dipublikasikan')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('expires_at')->label('Berakhir')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(static::$filters['status']),
            ])
            ->recordUrl(null)
            ->recordAction(null)
            ->recordActions([
                Action::make('viewAnnouncement')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat pengumuman')
                    ->url(fn (Announcement $record): string => static::getUrl('view', ['record' => $record]))
                    ->visible(fn (Announcement $record): bool => static::canView($record)),
                Action::make('publish')
                    ->label('Publikasikan')
                    ->color('success')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->iconButton()
                    ->tooltip('Publikasikan pengumuman')
                    ->requiresConfirmation()
                    ->visible(fn (Announcement $record): bool => $record->status === 'draft' && static::canPublish())
                    ->action(function (Announcement $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canPublish() && static::belongsToCurrentTenant($record), 403);

                        app(PublishAnnouncement::class)($record, $user);
                        Notification::make()->success()->title('Pengumuman dipublikasikan')->send();
                    }),
                static::deleteAnnouncementAction(),
            ]);
    }

    /** @return array<int, Component> */
    public static function announcementFormComponents(bool $isCreate = false): array
    {
        $statusComponent = Select::make('status')
            ->label('Status')
            ->options([
                'draft' => 'Draf',
                'published' => 'Terbit',
            ])
            ->default('draft')
            ->disabled()
            ->required()
            ->hidden(fn (?Model $record): bool => $record === null);

        return [
            ...($isCreate ? [] : [$statusComponent]),
            TextInput::make('title_id')->label('Judul')->required()->maxLength(200),
            RichEditorStorage::configure(
                RichEditor::make('content_id')->label('Konten')->required()->columnSpanFull(),
                'rich-editor/announcements',
            ),
            FileUpload::make('attachment_path')
                ->label('Gambar')
                ->disk('s3')
                ->visibility('private')
                ->image()
                ->maxSize(ImageStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => static::storeAttachment($file))
                ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'announcements/attachments')),
            DateTimePicker::make('expires_at')
                ->label('Berakhir')
                ->timezone(fn (): string => static::announcementTimezone())
                ->minDate(fn (): string => now(static::announcementTimezone())->addDay()->startOfDay()->format('Y-m-d H:i'))
                ->helperText('Masa berlaku paling cepat satu hari setelah hari ini.')
                ->nullable(),
            Repeater::make('targets')
                ->label('Target Pengumuman')
                ->schema([
                    Select::make('target_type')->label('Target')->options([
                        'all' => 'Semua',
                        'role' => 'Role',
                        'age_class' => 'Age Class',
                        'squad' => 'Squad',
                        'student' => 'Student',
                        'employee' => 'Official',
                    ])->required()->live(),
                    Select::make('target_id')->label('Pilih Target')
                        ->nullable()
                        ->searchable()
                        ->options(function (Get $get) {
                            $tenantId = auth()->user()?->tenant_id;

                            return match ($get('target_type')) {
                                'role' => Role::where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
                                'age_class' => AgeClass::where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
                                'squad' => Squad::where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
                                'student' => Student::where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
                                'employee' => Employee::where('tenant_id', $tenantId)->with('user')->get()->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->full_name])->toArray(),
                                default => [],
                            };
                        })
                        ->visible(fn (Get $get) => $get('target_type') !== 'all' && $get('target_type') !== null),
                ])
                ->defaultItems(1)
                ->addActionLabel('Tambah Target'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function announcementFormData(Announcement $record): array
    {
        $record->loadMissing('targets');

        return [
            'status' => $record->status,
            'title_id' => $record->translated('title'),
            'content_id' => $record->translated('content'),
            'attachment_path' => $record->attachment_path,
            'expires_at' => $record->expires_at,
            'targets' => $record->targets
                ->map(fn (Model $target): array => [
                    'target_type' => (string) $target->getAttribute('target_type'),
                    'target_id' => $target->getAttribute('target_id') === null
                        ? null
                        : (string) $target->getAttribute('target_id'),
                ])
                ->values()
                ->all(),
        ];
    }

    public static function deleteAnnouncementAction(bool $iconButton = true): DeleteAction
    {
        $action = DeleteAction::make('deleteAnnouncement')
            ->label('Hapus Pengumuman')
            ->icon(Heroicon::OutlinedTrash)
            ->tooltip('Hapus pengumuman')
            ->visible(fn (Announcement $record): bool => static::canDelete($record));

        if ($iconButton) {
            $action->iconButton();
        }

        return $action;
    }

    /** @param array<string, mixed> $data */
    public static function updateAnnouncement(Announcement $record, array $data): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && static::canEdit($record), 403);

        $shouldSyncTargets = array_key_exists('targets', $data);
        $targets = $data['targets'] ?? [];
        $announcementData = Arr::except($data, ['status', 'targets', 'published_at']);

        if (array_key_exists('attachment_path', $announcementData) && blank($announcementData['attachment_path'])) {
            $announcementData['attachment_path'] = null;
        }

        DB::transaction(function () use ($announcementData, $record, $shouldSyncTargets, $targets, $user): void {
            $record->update($announcementData);

            if (! $shouldSyncTargets) {
                return;
            }

            $record->targets()->delete();

            foreach ($targets as $target) {
                if (! is_array($target) || blank($target['target_type'] ?? null)) {
                    continue;
                }

                app(SaveAnnouncementTarget::class)($user, $record, [
                    'target_type' => (string) $target['target_type'],
                    'target_id' => filled($target['target_id'] ?? null) ? (string) $target['target_id'] : null,
                ]);
            }
        });
    }

    private static function imageAttachmentUrl(Announcement $record): ?string
    {
        $path = $record->attachment_path;

        if (blank($path) || ! Str::endsWith(Str::lower($path), ['.jpg', '.jpeg', '.png', '.webp'])) {
            return null;
        }

        return ImageStorage::temporaryUrl($path);
    }

    private static function storeAttachment(TemporaryUploadedFile $file): string
    {
        return ImageStorage::storeWithVisibility($file, 'announcements/attachments', 'private');
    }

    private static function announcementTimezone(): string
    {
        $user = auth()->user();

        return TenantTimezone::forUser($user instanceof User ? $user : null);
    }

    private static function canPublish(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('announcement.publish'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAnnouncements::route('/'),
            'view' => Pages\ViewAnnouncement::route('/{record}'),
        ];
    }
}
