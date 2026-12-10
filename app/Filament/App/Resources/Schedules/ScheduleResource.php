<?php

namespace App\Filament\App\Resources\Schedules;

use App\Exceptions\ApiException;
use App\Filament\App\Resources\TenantResource;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Services\ScheduleTemplateService;
use App\Support\RichEditorStorage;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;
use UnitEnum;

class ScheduleResource extends TenantResource
{
    protected static ?string $model = TrainingScheduleTemplate::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Buat Jadwal';

    protected static ?string $modelLabel = 'Buat Jadwal';

    protected static ?string $pluralModelLabel = 'Jadwal';

    protected static string $viewPermission = 'schedule.view';

    protected static ?string $createPermission = 'schedule.create';

    protected static ?string $updatePermission = 'schedule.update';

    protected static ?string $deletePermission = 'schedule.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::scheduleFormComponents());
    }

    /** @return array<int, Component> */
    public static function scheduleFormComponents(bool $preventConfiguredDay = false): array
    {
        return [
            Hidden::make('training_period_id')
                ->default(fn (): ?string => TrainingPeriod::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where('is_active', true)
                    ->value('id')),
            TextInput::make('active_period_label')
                ->label('Periode akademik aktif')
                ->default(fn (): string => static::activePeriodLabel())
                ->disabled()
                ->dehydrated(false),
            Select::make('squad_id')
                ->label('Tim')
                ->options(fn (): array => static::squadOptions())
                ->searchable()
                ->preload()
                ->live()
                ->required(),
            Select::make('day_of_week')
                ->label('Hari')
                ->options(fn (Get $get): array => static::dayOptionsForSquad(
                    $get('squad_id'),
                    $get('training_period_id'),
                ))
                ->live()
                ->required(),
            Placeholder::make('existing_schedule_notice')
                ->label('Hari sudah diatur')
                ->content('Jadwal untuk hari ini sudah diatur. Silakan pilih hari lain.')
                ->visible(fn (Get $get): bool => static::scheduleExistsForForm($get, $preventConfiguredDay))
                ->columnSpanFull(),
            TimePicker::make('start_time')
                ->label('Jam mulai')
                ->seconds(false)
                ->required(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay))
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
            TimePicker::make('end_time')
                ->label('Jam selesai')
                ->seconds(false)
                ->required(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay))
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
            TextInput::make('location')
                ->label('Lokasi')
                ->maxLength(150)
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
            Textarea::make('training_focus_id')
                ->label('Materi')
                ->rows(3)
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
            RichEditorStorage::configure(
                RichEditor::make('training_focus_description_id')
                    ->label('Deskripsi materi')
                    ->nullable()
                    ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay))
                    ->columnSpanFull(),
                'rich-editor/schedules',
            ),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true)
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('trainingPeriod.name')->label('Periode')->searchable()->sortable(),
                TextColumn::make('squad.name')
                    ->label('Tim')
                    ->state(fn (TrainingScheduleTemplate $record): ?string => $record->squad === null ? null : static::squadOptionLabel($record->squad))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('day_of_week')->label('Hari')->state(fn (Model $record): string => static::dayOptions()[(int) $record->day_of_week] ?? (string) $record->day_of_week)->sortable(),
                TextColumn::make('start_time')->label('Mulai')->sortable(),
                TextColumn::make('end_time')->label('Selesai')->sortable(),
                TextColumn::make('location')->label('Lokasi')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('training_focus_description_id')
                    ->label('Deskripsi materi')
                    ->state(fn (TrainingScheduleTemplate $record): ?string => $record->training_focus_description_id)
                    ->limit(80)
                    ->html()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('squad_id')
                    ->label('Tim')
                    ->options(fn (): array => static::squadOptions())
                    ->query(fn (Builder $query, array $data): Builder => static::applySquadFilter($query, $data['value'] ?? null)),
                static::periodFilter(),
                SelectFilter::make('day_of_week')
                    ->label('Hari')
                    ->options(static::dayOptions())
                    ->query(fn (Builder $query, array $data): Builder => static::applyDayFilter($query, $data['value'] ?? null)),
                SelectFilter::make('is_active')
                    ->label('Status jadwal')
                    ->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data): Builder => static::applyActiveFilter($query, $data['value'] ?? null)),
            ])
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::Large)
            ->recordActions([
                Action::make('editSchedule')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit jadwal')
                    ->schema(static::scheduleFormComponents())
                    ->fillForm(function (TrainingScheduleTemplate $record): array {
                        $record->loadMissing('trainingPeriod');

                        return [
                            ...$record->only([
                                'training_period_id', 'squad_id', 'day_of_week', 'start_time', 'end_time', 'location', 'training_focus_id', 'training_focus_description_id', 'is_active',
                            ]),
                            'active_period_label' => static::periodLabel($record->trainingPeriod),
                        ];
                    })
                    ->visible(fn (Model $record): bool => static::canEditListedRecord($record))
                    ->action(function (Model $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        static::runScheduleAction(
                            fn (): TrainingScheduleTemplate => app(ScheduleTemplateService::class)->update($user, (string) $record->getKey(), $data),
                            'Jadwal berhasil diperbarui',
                        );
                    }),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (TrainingScheduleTemplate $record): string => $record->hasRelatedRecords()
                        && $record->hasAttendanceActivity()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus jadwal')
                    ->visible(fn (TrainingScheduleTemplate $record): bool => static::canDeleteListedRecord($record))
                    ->disabled(fn (TrainingScheduleTemplate $record): bool => $record->hasAttendanceActivity())
                    ->before(function (TrainingScheduleTemplate $record, DeleteAction $action): void {
                        if (! $record->hasAttendanceActivity()) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Jadwal tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteSchedules')
                        ->label('Hapus jadwal terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('schedule.delete'), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof TrainingScheduleTemplate)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof TrainingScheduleTemplate && static::canDeleteListedRecord($record),
                            );
                            $blockedRecords = $deletableRecords->filter(
                                fn (TrainingScheduleTemplate $record): bool => $record->hasAttendanceActivity(),
                            );
                            $deletedRecords = $deletableRecords->reject(
                                fn (TrainingScheduleTemplate $record): bool => $record->hasAttendanceActivity(),
                            );

                            $deletedRecords->each(fn (TrainingScheduleTemplate $record): mixed => $record->delete());

                            $deletedCount = $deletedRecords->count();
                            $blockedCount = $blockedRecords->count();
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} jadwal")
                                ->body($blockedCount > 0 ? "{$blockedCount} jadwal tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('schedule.delete')),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user instanceof User && static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->where(function (Builder $scheduleQuery) use ($coachProfileId): void {
                $scheduleQuery->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query
            ->select([
                'training_schedule_templates.id',
                'training_schedule_templates.tenant_id',
                'training_schedule_templates.training_period_id',
                'training_schedule_templates.squad_id',
                'training_schedule_templates.tournament_team_id',
                'training_schedule_templates.day_of_week',
                'training_schedule_templates.start_time',
                'training_schedule_templates.end_time',
                'training_schedule_templates.location',
                'training_schedule_templates.training_focus',
                'training_schedule_templates.training_focus_description',
                'training_schedule_templates.is_active',
            ])
            ->with([
                'trainingPeriod:id,name,start_date,end_date',
                'squad:id,tenant_id,age_class_id,name',
                'squad.ageClass:id,age',
            ])
            ->withCount([
                'sessions',
                'sessions as attendance_activity_sessions_count' => function (Builder $sessionQuery): void {
                    $sessionQuery->where(function (Builder $query): void {
                        $query
                            ->whereNotNull('attendance_opened_at')
                            ->orWhereHas('coachAttendanceEntries', function (Builder $entryQuery): void {
                                $entryQuery
                                    ->whereNotNull('check_in_at')
                                    ->orWhereNotNull('check_out_at');
                            })
                            ->orWhereHas('studentAttendanceEntries', fn (Builder $entryQuery): Builder => $entryQuery->whereNotNull('checked_at'));
                    });
                },
            ])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->orderBy('id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    protected static function canEditListedRecord(Model $record): bool
    {
        return static::belongsToCurrentTenant($record)
            && static::$updatePermission !== null
            && static::allows(static::$updatePermission);
    }

    protected static function canDeleteListedRecord(Model $record): bool
    {
        return static::belongsToCurrentTenant($record)
            && static::$deletePermission !== null
            && static::allows(static::$deletePermission);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSchedules::route('/'),
        ];
    }

    /** @return array<int, string> */
    public static function dayOptions(): array
    {
        return [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
    }

    /** @return array<int, string> */
    public static function dayOptionsForSquad(?string $squadId, ?string $trainingPeriodId = null): array
    {
        $options = static::dayOptions();

        if (blank($squadId)) {
            return $options;
        }

        $periodId = $trainingPeriodId ?? TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->value('id');

        if (blank($periodId)) {
            return $options;
        }

        $schedules = TrainingScheduleTemplate::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('squad_id', $squadId)
            ->where('training_period_id', $periodId)
            ->select(['id', 'day_of_week', 'start_time'])
            ->orderBy('start_time')
            ->get();

        foreach ($schedules->groupBy('day_of_week') as $day => $daySchedules) {
            $day = (int) $day;

            if (! array_key_exists($day, $options)) {
                continue;
            }

            $count = $daySchedules->count();
            $options[$day] = $count > 1
                ? sprintf('%s (%d jadwal tersimpan)', $options[$day], $count)
                : sprintf('%s (Sudah diatur)', $options[$day]);
        }

        return $options;
    }

    public static function scheduleForSquadDay(?string $squadId, ?string $trainingPeriodId, ?int $dayOfWeek): ?TrainingScheduleTemplate
    {
        if (blank($squadId) || blank($trainingPeriodId) || $dayOfWeek === null) {
            return null;
        }

        return TrainingScheduleTemplate::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('squad_id', $squadId)
            ->where('training_period_id', $trainingPeriodId)
            ->where('day_of_week', $dayOfWeek)
            ->select('id')
            ->orderBy('start_time')
            ->first();
    }

    private static function scheduleExistsForForm(Get $get, bool $preventConfiguredDay): bool
    {
        if (! $preventConfiguredDay) {
            return false;
        }

        $dayOfWeek = $get('day_of_week');

        return static::scheduleForSquadDay(
            filled($get('squad_id')) ? (string) $get('squad_id') : null,
            filled($get('training_period_id')) ? (string) $get('training_period_id') : null,
            filled($dayOfWeek) ? (int) $dayOfWeek : null,
        ) !== null;
    }

    public static function activePeriodLabel(): string
    {
        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->select(['name', 'start_date', 'end_date'])
            ->first();

        return static::periodLabel($period);
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->select(['id', 'age_class_id', 'name'])
            ->with('ageClass:id,age')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Squad $squad): array => [
                (string) $squad->getKey() => static::squadOptionLabel($squad),
            ])
            ->all();
    }

    public static function squadOptionLabel(Squad $squad): string
    {
        return $squad->ageClass === null
            ? $squad->name . ' - Kelompok usia belum diatur'
            : sprintf('%s - U%d', $squad->name, $squad->ageClass->age);
    }

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('training_period_id')
            ->label('Periode akademik')
            ->options(fn (): array => TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderByDesc('start_date')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->default(fn (): ?string => TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->where('is_active', true)
                ->value('id'))
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyPeriodFilter($query, $data['value'] ?? null));
    }

    public static function applyPeriodFilter(Builder $query, ?string $periodId): Builder
    {
        return $query->when(filled($periodId), fn (Builder $scheduleQuery): Builder => $scheduleQuery->where('training_schedule_templates.training_period_id', $periodId));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        return $query->when(filled($squadId), fn (Builder $scheduleQuery): Builder => $scheduleQuery->where('squad_id', $squadId));
    }

    public static function applyDayFilter(Builder $query, ?string $dayOfWeek): Builder
    {
        return $query->when(filled($dayOfWeek), fn (Builder $scheduleQuery): Builder => $scheduleQuery->where('day_of_week', $dayOfWeek));
    }

    public static function applyActiveFilter(Builder $query, ?string $active): Builder
    {
        return $query->when(filled($active), fn (Builder $scheduleQuery): Builder => $scheduleQuery->where('is_active', $active === '1'));
    }

    /** @param array<string, mixed> $filters */
    public static function applyFilters(Builder $query, array $filters): Builder
    {
        return static::applyActiveFilter(
            static::applyDayFilter(
                static::applyPeriodFilter(
                    static::applySquadFilter($query, data_get($filters, 'squad_id.value')),
                    data_get($filters, 'training_period_id.value'),
                ),
                data_get($filters, 'day_of_week.value'),
            ),
            data_get($filters, 'is_active.value'),
        );
    }

    public static function periodLabel(?TrainingPeriod $period): string
    {
        return $period === null
            ? 'Belum ada periode akademik aktif'
            : sprintf(
                '%s (%s - %s)',
                $period->name,
                $period->start_date->format('d/m/Y'),
                $period->end_date->format('d/m/Y'),
            );
    }

    public static function runScheduleAction(Closure $callback, string $successTitle): void
    {
        try {
            $callback();

            Notification::make()
                ->success()
                ->title($successTitle)
                ->send();
        } catch (ApiException $exception) {
            Notification::make()
                ->danger()
                ->title(match ($exception->errorCode) {
                    'SCHEDULE_TEAM_OVERLAP', 'SCHEDULE_COACH_OVERLAP' => 'Jadwal bertabrakan',
                    'TRAINING_PERIOD_ACTIVE_NOT_FOUND' => 'Periode akademik aktif belum tersedia',
                    default => 'Jadwal tidak dapat diproses',
                })
                ->body($exception->getMessage())
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Jadwal tidak dapat diproses')
                ->body('Terjadi kesalahan saat menyimpan jadwal. Silakan coba lagi.')
                ->send();
        }
    }
}
