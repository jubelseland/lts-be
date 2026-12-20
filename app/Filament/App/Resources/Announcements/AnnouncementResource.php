<?php

namespace App\Filament\App\Resources\Announcements;

use App\Actions\Announcement\PublishAnnouncement;
use App\Actions\Announcement\SaveAnnouncementTarget;
use App\Actions\Announcement\SyncAnnouncementNotifications;
use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\Notification as NotificationRecord;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use App\Support\TenantTimezone;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class AnnouncementResource extends TenantResource
{
    public const ALL_TARGETS_KEY = SaveAnnouncementTarget::ALL_TARGETS_KEY;

    /** @var array<int, string> */
    private const MULTI_TARGET_TYPES = ['squad', 'student', 'employee'];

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
                TextColumn::make('title_id')
                    ->label('Judul')
                    ->state(fn (Announcement $record): ?string => $record->translated('title'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $searchQuery) use ($search): void {
                        $searchQuery
                            ->where('title->id', 'like', "%{$search}%")
                            ->orWhere('title->en', 'like', "%{$search}%");
                    }))
                    ->sortable(false),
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
                TextColumn::make('targets_count')
                    ->label('Jumlah target')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')->label('Dipublikasikan')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('expires_at')->label('Berakhir')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(static::$filters['status']),
                SelectFilter::make('target_type')
                    ->label('Target pengumuman')
                    ->options([
                        'all' => 'Semua pengguna',
                        'role' => 'Peran',
                        'age_class' => 'Kelompok usia',
                        'squad' => 'Tim',
                        'student' => 'Siswa',
                        'employee' => 'Official/Pelatih',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $announcementQuery): Builder => $announcementQuery->whereHas(
                            'targets',
                            fn (Builder $targetQuery): Builder => $targetQuery->where('target_type', $data['value']),
                        ),
                    )),
                SelectFilter::make('validity')
                    ->label('Masa berlaku')
                    ->options([
                        'active' => 'Belum berakhir',
                        'expired' => 'Sudah berakhir',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->where(fn (Builder $validityQuery): Builder => $validityQuery
                            ->whereNull('expires_at')
                            ->orWhere('expires_at', '>=', now())),
                        'expired' => $query->whereNotNull('expires_at')->where('expires_at', '<', now()),
                        default => $query,
                    }),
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
                static::publishAnnouncementAction(),
                static::deleteAnnouncementAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus pengumuman')
                        ->visible(fn (): bool => static::canDeleteAny()),
                ]),
            ]);
    }

    /** @return array<int, Component> */
    public static function announcementFormComponents(bool $isCreate = false, ?CarbonInterface $savedExpiry = null): array
    {
        return [
            Section::make('1. Isi pengumuman')
                ->schema([
                    TextInput::make('title_id')
                        ->label('Judul')
                        ->placeholder('Contoh: Jadwal latihan libur akhir tahun')
                        ->helperText('Tampil sebagai judul notifikasi di aplikasi. Maksimal 200 karakter.')
                        ->required()
                        ->maxLength(200),
                    RichEditorStorage::configure(
                        RichEditor::make('content_id')->label('Isi pengumuman')->required()->columnSpanFull(),
                        'rich-editor/announcements',
                    ),
                    FileUpload::make('attachment_path')
                        ->label('Gambar (opsional)')
                        ->disk('s3')
                        ->visibility('private')
                        ->image()
                        ->previewable(false)
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->helperText(ImageStorage::uploadHelperText())
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => static::storeAttachment($file))
                        ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'announcements/attachments')),
                ])
                ->columnSpanFull(),
            Section::make('2. Penerima')
                ->description('Hanya pengguna yang dipilih di sini yang menerima notifikasi dan bisa membaca pengumuman.')
                ->schema([
                    Repeater::make('targets')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('target_type')
                                ->label('Kirim ke')
                                ->options(fn (Get $get): array => static::targetTypeOptions($get))
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set): mixed => $set('target_id', null)),
                            Select::make('target_id')->label('Pilih penerima')
                                ->nullable()
                                ->searchable()
                                ->multiple(fn (Get $get): bool => in_array($get('target_type'), self::MULTI_TARGET_TYPES, true))
                                ->options(fn (Get $get): array => static::targetOptions($get))
                                ->required(fn (Get $get): bool => $get('target_type') !== 'all' && $get('target_type') !== null)
                                ->live()
                                ->visible(fn (Get $get): bool => $get('target_type') !== 'all' && $get('target_type') !== null),
                        ])
                        ->columns(2)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->reorderable(false)
                        ->validationMessages([
                            'min' => 'Pilih minimal satu target pengumuman.',
                        ])
                        ->disabled(fn (?Model $record): bool => $record instanceof Announcement
                            && $record->status === 'published'
                            && ! static::canPublish())
                        ->addActionLabel('Tambah penerima')
                        ->addable(fn (Repeater $component): bool => ! static::hasGlobalAllTargetValues($component->getRawState())),
                ])
                ->columnSpanFull(),
            Section::make('3. Waktu tayang')
                ->schema([
                    DateTimePicker::make('expires_at')
                        ->label('Tampil sampai (opsional)')
                        ->timezone(fn (): string => static::announcementTimezone())
                        ->seconds(false)
                        ->minDate(fn (): string => static::minimumExpiry($savedExpiry))
                        ->validationMessages([
                            'after_or_equal' => 'Masa berlaku paling cepat satu hari setelah hari ini.',
                        ])
                        ->helperText('Kosongkan jika tidak ada batas waktu. Paling cepat besok.')
                        ->nullable(),
                    ...($isCreate ? [
                        Toggle::make('publish_now')
                            ->label('Publikasikan sekarang')
                            ->helperText('Aktif: langsung dikirim ke penerima. Nonaktif: disimpan sebagai draf dan bisa diterbitkan nanti.')
                            ->default(false)
                            ->visible(fn (): bool => static::canPublish()),
                    ] : []),
                ])
                ->columnSpanFull(),
        ];
    }

    public static function publishAnnouncementAction(bool $iconButton = true): Action
    {
        $action = Action::make('publish')
            ->label('Publikasikan')
            ->color('success')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->tooltip('Publikasikan pengumuman')
            ->requiresConfirmation()
            ->modalHeading('Publikasikan pengumuman?')
            ->modalDescription(fn (Announcement $record): string => static::publishDescription($record))
            ->visible(fn (Announcement $record): bool => $record->status === 'draft' && static::canPublish())
            ->action(function (Announcement $record): void {
                $user = auth()->user();
                abort_unless($user instanceof User && static::canPublish() && static::belongsToCurrentTenant($record), 403);

                if ($record->expires_at?->isPast()) {
                    Notification::make()
                        ->danger()
                        ->title('Pengumuman belum dipublikasikan')
                        ->body('Masa berlakunya sudah lewat. Ubah tanggal "Tampil sampai" lalu simpan dulu.')
                        ->send();

                    return;
                }

                app(PublishAnnouncement::class)($record, $user);
                $record->refresh();

                Notification::make()
                    ->success()
                    ->title('Pengumuman dipublikasikan')
                    ->body('Dikirim ke ' . static::notifiedCount($record) . ' pengguna.')
                    ->send();
            });

        return $iconButton ? $action->iconButton() : $action;
    }

    public static function notifiedCount(Announcement $record): int
    {
        return NotificationRecord::query()
            ->where('tenant_id', $record->tenant_id)
            ->where('source_type', Announcement::class)
            ->where('source_id', $record->getKey())
            ->count();
    }

    private static function publishDescription(Announcement $record): string
    {
        $count = app(SyncAnnouncementNotifications::class)->recipients($record)->count();

        if ($count === 0) {
            return 'Belum ada pengguna yang cocok dengan penerima yang dipilih, jadi tidak ada yang akan menerima pengumuman ini.';
        }

        return "Pengumuman akan dikirim ke {$count} pengguna dan tidak bisa dikembalikan menjadi draf.";
    }

    /**
     * Tomorrow at the earliest, except that an already saved expiry may be kept so old announcements stay editable.
     */
    private static function minimumExpiry(?CarbonInterface $savedExpiry): string
    {
        $timezone = static::announcementTimezone();
        $minimum = CarbonImmutable::now($timezone)->addDay()->startOfDay();

        if ($savedExpiry !== null && $savedExpiry->lt($minimum)) {
            $minimum = CarbonImmutable::instance($savedExpiry)->setTimezone($timezone);
        }

        return $minimum->format('Y-m-d H:i');
    }

    /**
     * @return array<string, mixed>
     */
    public static function announcementFormData(Announcement $record): array
    {
        $record->loadMissing('targets');

        $formTargets = [];
        $multiTargetIndexes = [];

        foreach ($record->targets as $target) {
            $targetType = (string) $target->getAttribute('target_type');
            $targetId = $target->getAttribute('target_id');

            if (in_array($targetType, self::MULTI_TARGET_TYPES, true)) {
                if (! array_key_exists($targetType, $multiTargetIndexes)) {
                    $multiTargetIndexes[$targetType] = count($formTargets);
                    $formTargets[] = [
                        'target_type' => $targetType,
                        'target_id' => [],
                    ];
                }

                $formTargets[$multiTargetIndexes[$targetType]]['target_id'][] = $targetId === null
                    ? self::ALL_TARGETS_KEY
                    : (string) $targetId;

                continue;
            }

            $formTargets[] = [
                'target_type' => $targetType,
                'target_id' => $targetId === null ? null : (string) $targetId,
            ];
        }

        return [
            'status' => $record->status,
            'title_id' => $record->translated('title'),
            'content_id' => $record->translated('content'),
            'attachment_path' => $record->attachment_path,
            'expires_at' => $record->expires_at,
            'targets' => $formTargets,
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
            $previousTargets = static::targetSignature($record);
            $record->update($announcementData);

            if ($shouldSyncTargets) {
                $record->targets()->delete();

                foreach ($targets as $target) {
                    if (! is_array($target) || blank($target['target_type'] ?? null)) {
                        continue;
                    }

                    app(SaveAnnouncementTarget::class)($user, $record, [
                        'target_type' => (string) $target['target_type'],
                        'target_id' => $target['target_id'] ?? null,
                    ]);
                }
            }

            if ($record->status === 'published') {
                app(SyncAnnouncementNotifications::class)(
                    $record,
                    $user,
                    syncRecipients: $previousTargets !== static::targetSignature($record),
                );
            }
        });
    }

    /** @return array<int, string> */
    private static function targetSignature(Announcement $record): array
    {
        return $record->targets()
            ->get()
            ->map(fn (Model $target): string => $target->getAttribute('target_type') . ':' . $target->getAttribute('target_id'))
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<string, string> */
    private static function targetTypeOptions(Get $get): array
    {
        $currentType = (string) ($get('target_type') ?? '');
        $targets = static::repeaterTargets($get);
        $options = [
            'all' => 'Semua pengguna',
            'squad' => 'Tim',
            'student' => 'Siswa',
            'employee' => 'Official / Pelatih',
        ];

        $hasAllTarget = collect($targets)->contains(fn (mixed $target): bool => is_array($target) && ($target['target_type'] ?? null) === 'all');
        $hasSpecificTarget = collect($targets)->contains(fn (mixed $target): bool => is_array($target)
            && filled($target['target_type'] ?? null)
            && ($target['target_type'] ?? null) !== 'all');

        if (($hasAllTarget || $hasSpecificTarget) && $currentType !== 'all') {
            unset($options['all']);
        }

        if ($hasAllTarget && $currentType !== 'all') {
            unset($options['squad'], $options['student'], $options['employee']);
        }

        foreach (self::MULTI_TARGET_TYPES as $targetType) {
            if (static::hasAllTargetForType($targets, $targetType) && $currentType !== $targetType) {
                unset($options[$targetType]);
            }
        }

        if (in_array($currentType, ['role', 'age_class'], true)) {
            $options = [$currentType => $currentType === 'role' ? 'Role' : 'Kelompok usia'] + $options;
        }

        return $options;
    }

    /** @return array<string, string> */
    private static function targetOptions(Get $get): array
    {
        $targetType = (string) ($get('target_type') ?? '');
        $tenantId = auth()->user()?->tenant_id;
        $targets = static::repeaterTargets($get);
        $currentIds = static::normalizeTargetIds($get('target_id'));
        $selectedIds = array_diff(static::selectedTargetIds($targets, $targetType), $currentIds);

        $options = match ($targetType) {
            'role' => Role::query()->where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
            'age_class' => AgeClass::query()->where('tenant_id', $tenantId)->pluck('name', 'id')->toArray(),
            'squad' => Squad::query()
                ->with('ageClass')
                ->where('tenant_id', $tenantId)
                ->get()
                ->filter(fn (Squad $squad): bool => ! in_array((string) $squad->getKey(), $selectedIds, true))
                ->mapWithKeys(fn (Squad $squad): array => [
                    $squad->getKey() => ($squad->ageClass?->name ?? 'Tanpa kelompok usia') . ' - ' . $squad->name,
                ])
                ->toArray(),
            'student' => Student::query()
                ->where('tenant_id', $tenantId)
                ->whereNotIn('id', $selectedIds)
                ->pluck('name', 'id')
                ->toArray(),
            'employee' => Employee::query()
                ->where('tenant_id', $tenantId)
                ->with('user')
                ->whereNotIn('id', $selectedIds)
                ->get()
                ->mapWithKeys(fn (Employee $employee): array => [$employee->getKey() => $employee->full_name])
                ->toArray(),
            default => [],
        };

        if (! in_array($targetType, self::MULTI_TARGET_TYPES, true)) {
            return $options;
        }

        $allLabel = match ($targetType) {
            'squad' => 'Semua tim',
            'student' => 'Semua siswa',
            'employee' => 'Semua official',
        };

        return [self::ALL_TARGETS_KEY => $allLabel, ...$options];
    }

    /** @return array<int, array<string, mixed>> */
    private static function repeaterTargets(Get $get): array
    {
        $targets = $get('../../targets');

        return is_array($targets) ? $targets : [];
    }

    /** @param array<int, array<string, mixed>> $targets */
    /** @return array<int, string> */
    private static function selectedTargetIds(array $targets, string $targetType): array
    {
        $selectedIds = [];

        foreach ($targets as $target) {
            if (($target['target_type'] ?? null) !== $targetType) {
                continue;
            }

            foreach (static::normalizeTargetIds($target['target_id'] ?? null) as $targetId) {
                if ($targetId !== self::ALL_TARGETS_KEY) {
                    $selectedIds[] = $targetId;
                }
            }
        }

        return array_values(array_unique($selectedIds));
    }

    /** @param array<int, array<string, mixed>> $targets */
    private static function hasAllTargetForType(array $targets, string $targetType): bool
    {
        foreach ($targets as $target) {
            if (($target['target_type'] ?? null) !== $targetType) {
                continue;
            }

            if (in_array(self::ALL_TARGETS_KEY, static::normalizeTargetIds($target['target_id'] ?? null), true)) {
                return true;
            }
        }

        return false;
    }

    private static function hasGlobalAllTargetValues(mixed $targets): bool
    {
        if (! is_array($targets)) {
            return false;
        }

        foreach ($targets as $target) {
            if (($target['target_type'] ?? null) === 'all'
                || (in_array($target['target_type'] ?? null, self::MULTI_TARGET_TYPES, true)
                    && static::hasAllTargetForType([$target], (string) $target['target_type']))) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private static function normalizeTargetIds(mixed $targetId): array
    {
        $targetIds = is_array($targetId) ? $targetId : [$targetId];

        return collect($targetIds)
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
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

    public static function canPublish(): bool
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

    public static function getNavigationBadge(): ?string
    {
        $draftAnnouncementCount = static::getEloquentQuery()
            ->where('status', 'draft')
            ->count();

        return $draftAnnouncementCount > 0 ? (string) $draftAnnouncementCount : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount('targets')
            ->orderByRaw('CASE WHEN published_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('announcements.published_at')
            ->orderByDesc('announcements.created_at')
            ->orderByDesc('announcements.id');
    }
}
