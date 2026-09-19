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
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
            Textarea::make('training_focus')
                ->label('Materi')
                ->rows(3)
                ->visible(fn (Get $get): bool => ! static::scheduleExistsForForm($get, $preventConfiguredDay)),
            RichEditorStorage::configure(
                RichEditor::make('training_focus_description')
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
                TextColumn::make('squad.name')->label('Tim')->searchable()->sortable(),
                TextColumn::make('day_of_week')->label('Hari')->state(fn (Model $record): string => static::dayOptions()[(int) $record->day_of_week] ?? (string) $record->day_of_week)->sortable(),
                TextColumn::make('start_time')->label('Mulai')->sortable(),
                TextColumn::make('end_time')->label('Selesai')->sortable(),
                TextColumn::make('location')->label('Lokasi')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('training_focus_description')->label('Deskripsi materi')->limit(80)->html()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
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
                                'training_period_id', 'squad_id', 'day_of_week', 'start_time', 'end_time', 'location', 'training_focus', 'training_focus_description', 'is_active',
                            ]),
                            'active_period_label' => static::periodLabel($record->trainingPeriod),
                        ];
                    })
                    ->visible(fn (Model $record): bool => static::canEdit($record))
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
                    ->tooltip('Hapus jadwal')
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        $activePeriodId = TrainingPeriod::query()
            ->where('tenant_id', $user instanceof User ? $user->tenant_id : null)
            ->where('is_active', true)
            ->value('id');

        if ($activePeriodId === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('training_period_id', $activePeriodId);

        if ($user instanceof User && static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->where(function (Builder $scheduleQuery) use ($coachProfileId): void {
                $scheduleQuery->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query;
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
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
            ->first();

        return static::periodLabel($period);
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('is_active', true)
            ->with('ageClass')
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
