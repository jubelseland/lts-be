<?php

namespace App\Filament\App\Resources\PlayerAchievements;

use App\Filament\App\Resources\TenantResource;
use App\Models\AchievementType;
use App\Models\PlayerAchievement;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** @extends TenantResource<PlayerAchievement> */
class PlayerAchievementResource extends TenantResource
{
    protected static ?string $model = PlayerAchievement::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Rapor & Prestasi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Daftar Prestasi';

    protected static ?string $modelLabel = 'Prestasi';

    protected static ?string $pluralModelLabel = 'Prestasi';

    protected static string $viewPermission = 'achievement.view';

    protected static ?string $createPermission = 'achievement.create';

    protected static ?string $updatePermission = 'achievement.update';

    protected static ?string $deletePermission = 'achievement.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Select::make('type')
                ->label('Jenis penerima')
                ->options([PlayerAchievement::TYPE_INDIVIDUAL => 'Individu', PlayerAchievement::TYPE_TEAM => 'Tim'])
                ->default(PlayerAchievement::TYPE_INDIVIDUAL)
                ->live()
                ->required()
                ->afterStateUpdated(function (Set $set): void {
                    $set('student_id', null);
                    $set('squad_id', null);
                }),
            Select::make('squad_id')
                ->label('Tim')
                ->options(fn (): array => static::squadOptions())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_TEAM)
                ->visible(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_TEAM),
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()->where('tenant_id', auth()->user()?->tenant_id)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_INDIVIDUAL)
                ->visible(fn (Get $get): bool => $get('type') === PlayerAchievement::TYPE_INDIVIDUAL),
            Select::make('achievement_type_id')->label('Jenis prestasi')->options(fn (): array => AchievementType::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            TextInput::make('title')->label('Judul')->required()->maxLength(200),
            TextInput::make('level')->label('Tingkat')->maxLength(100),
            TextInput::make('organizer')->label('Penyelenggara')->maxLength(150),
            TextInput::make('location')->label('Lokasi prestasi')->maxLength(200),
            DatePicker::make('achievement_date')->label('Tanggal')->required(),
            TextInput::make('rank')->label('Peringkat')->maxLength(50),
            FileUpload::make('certificate_path')
                ->label('Sertifikat')
                ->image()
                ->disk('s3')
                ->visibility('private')
                ->previewable(false)
                ->maxSize(ImageStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                ->helperText(ImageStorage::uploadHelperText())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, 'students/certificates', 'private'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, 'students/certificates')),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')->label('Penerima')->formatStateUsing(fn (?string $state): ?string => $state === PlayerAchievement::TYPE_TEAM ? 'Tim' : 'Individu')->badge(),
                TextColumn::make('squad.name')->label('Tim')->state(fn (PlayerAchievement $record): ?string => static::squadDisplayName($record->squad))->placeholder('-'),
                TextColumn::make('age_class')
                    ->label('Kelompok usia')
                    ->state(fn (PlayerAchievement $record): ?string => $record->type === PlayerAchievement::TYPE_TEAM
                        ? null
                        : static::studentAgeClassName($record->student))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.name')->label('Siswa')->state(fn (PlayerAchievement $record): ?string => static::studentDisplayName($record))->placeholder('-')->searchable()->sortable(),
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('achievementType.name')->label('Jenis')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('achievement_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('rank')->label('Peringkat')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Penerima')
                    ->options([
                        PlayerAchievement::TYPE_INDIVIDUAL => 'Individu',
                        PlayerAchievement::TYPE_TEAM => 'Tim',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyTypeFilter($query, $data['value'] ?? null)),
                SelectFilter::make('squad_id')
                    ->label('Tim')
                    ->options(fn (): array => Squad::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => static::applySquadFilter($query, $data['value'] ?? null)),
                SelectFilter::make('achievement_type_id')
                    ->label('Jenis prestasi')
                    ->options(fn (): array => AchievementType::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => static::applyAchievementTypeFilter($query, $data['value'] ?? null)),
                static::dateRangeFilter()->columnSpanFull(),
            ])
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::Large)
            ->recordActions([
                Action::make('viewCertificate')
                    ->label('Lihat sertifikat')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat sertifikat')
                    ->url(fn (PlayerAchievement $record): ?string => static::certificateUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (PlayerAchievement $record): bool => static::canView($record) && filled($record->certificate_path)),
                EditAction::make()
                    ->label('Ubah Prestasi')
                    ->icon(Heroicon::OutlinedPencil)
                    ->iconButton()
                    ->tooltip('Ubah prestasi')
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->label('Hapus Prestasi')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus prestasi')
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteAchievements')
                        ->label('Hapus prestasi terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('achievement.delete'), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof PlayerAchievement)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof PlayerAchievement && static::canDelete($record),
                            );

                            $deletableRecords->each(fn (PlayerAchievement $record): mixed => $record->delete());

                            $deletedCount = $deletableRecords->count();
                            $blockedCount = $totalRecords - $deletedCount;
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} prestasi")
                                ->body($blockedCount > 0 ? "{$blockedCount} prestasi tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('achievement.delete')),
                ]),
            ]);
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    private static function certificateUrl(PlayerAchievement $record): ?string
    {
        $path = $record->certificate_path;

        if (blank($path)) {
            return null;
        }

        return str_ends_with(strtolower($path), '.webp')
            ? ImageStorage::temporaryUrl($path)
            : DocumentStorage::temporaryUrl($path);
    }

    /** @return Builder<PlayerAchievement> */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'achievementType',
            'squad.ageClass',
            'student.squadMemberships' => function (HasMany $membershipQuery): void {
                $membershipQuery
                    ->active()
                    ->orderByDesc('starts_at');
            },
            'student.squadMemberships.squad.ageClass',
        ]);
        $user = auth()->user();

        if ($user instanceof User && static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->where(function (Builder $scopeQuery) use ($coachProfileId): void {
                $scopeQuery
                    ->whereHas('student.squadMemberships.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                    ->orWhereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query
            ->orderByDesc('player_achievements.achievement_date')
            ->orderByDesc('player_achievements.created_at')
            ->orderByDesc('player_achievements.id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePlayerAchievements::route('/'),
        ];
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang tanggal prestasi')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => array_filter([
                'Dari: ' . ($data['date_from'] ?? null),
                'Sampai: ' . ($data['date_until'] ?? null),
            ]));
    }

    /** @param array<string, mixed> $data */
    public static function applyDateRangeFilter(Builder $query, array $data): Builder
    {
        return $query
            ->when(filled($data['date_from'] ?? null), fn (Builder $achievementQuery): Builder => $achievementQuery->whereDate('achievement_date', '>=', $data['date_from']))
            ->when(filled($data['date_until'] ?? null), fn (Builder $achievementQuery): Builder => $achievementQuery->whereDate('achievement_date', '<=', $data['date_until']));
    }

    public static function applyTypeFilter(Builder $query, ?string $type): Builder
    {
        return $query->when(filled($type), fn (Builder $achievementQuery): Builder => $achievementQuery->where('type', $type));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        return $query->when(filled($squadId), fn (Builder $achievementQuery): Builder => $achievementQuery->where('squad_id', $squadId));
    }

    public static function applyAchievementTypeFilter(Builder $query, ?string $achievementTypeId): Builder
    {
        return $query->when(filled($achievementTypeId), fn (Builder $achievementQuery): Builder => $achievementQuery->where('achievement_type_id', $achievementTypeId));
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->with('ageClass:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'age_class_id'])
            ->mapWithKeys(fn (Squad $squad): array => [
                (string) $squad->getKey() => $squad->name . ($squad->ageClass?->name ? ' — ' . $squad->ageClass->name : ''),
            ])
            ->all();
    }

    public static function squadDisplayName(?Squad $squad): ?string
    {
        if ($squad === null) {
            return null;
        }

        return $squad->name . ($squad->ageClass?->name ? ' — ' . $squad->ageClass->name : '');
    }

    public static function studentDisplayName(PlayerAchievement $record): ?string
    {
        if ($record->type === PlayerAchievement::TYPE_TEAM) {
            return 'Dikirim ke siswa yang tergabung di tim';
        }

        return $record->student?->name;
    }

    /** @param array<string, mixed> $filters */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        return static::applyDateRangeFilter(
            static::applyAchievementTypeFilter(
                static::applySquadFilter(
                    static::applyTypeFilter($query, data_get($filters, 'type.value')),
                    data_get($filters, 'squad_id.value'),
                ),
                data_get($filters, 'achievement_type_id.value'),
            ),
            $filters['date_range'] ?? [],
        );
    }

    private static function studentAgeClassName(?Student $student): string
    {
        if ($student === null) {
            return '-';
        }

        $membership = $student->squadMemberships
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->sortByDesc('starts_at')
            ->first();

        return $membership?->squad?->ageClass?->name ?? '-';
    }
}
