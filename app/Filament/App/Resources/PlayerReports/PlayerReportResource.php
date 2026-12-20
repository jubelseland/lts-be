<?php

namespace App\Filament\App\Resources\PlayerReports;

use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\PlayerReport;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\AttendanceSummaryService;
use App\Services\PlayerReportService;
use App\Support\AttendancePercentageColor;
use App\Support\DocumentStorage;
use App\Support\QueryMemo;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Component as LivewireComponent;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** @extends TenantResource<PlayerReport> */
class PlayerReportResource extends TenantResource
{
    protected static ?string $model = PlayerReport::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Rapor & Prestasi';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Daftar Rapor';

    protected static ?string $modelLabel = 'Rapor';

    protected static ?string $pluralModelLabel = 'Rapor';

    protected static string $viewPermission = 'report.view';

    protected static ?string $createPermission = 'report.create';

    protected static ?string $updatePermission = 'report.update';

    protected static ?string $deletePermission = 'report.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            static::studentSelect(),
            Select::make('training_period_id')->label('Periode akademik')->options(fn (): array => TrainingPeriod::query()->where('tenant_id', auth()->user()?->tenant_id)->orderByDesc('start_date')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            static::reportFileUpload(),
        ];
    }

    /** @return array<int, Component> */
    public static function uploadFormComponents(): array
    {
        return [
            static::studentSelect(),
            Placeholder::make('active_period')
                ->label('Periode akademik')
                ->content(fn (): string => static::activeTrainingPeriodLabel()),
            static::reportFileUpload(),
        ];
    }

    public static function activeTrainingPeriod(): ?TrainingPeriod
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return app(QueryMemo::class)->remember('training_periods', "active:{$tenantId}", fn (): ?TrainingPeriod => TrainingPeriod::query()
            ->where('tenant_id', $tenantId)
            ->active()
            ->orderByDesc('start_date')
            ->first());
    }

    private static function findTrainingPeriod(?string $tenantId, string $periodId): ?TrainingPeriod
    {
        return app(QueryMemo::class)->remember('training_periods', "find:{$tenantId}:{$periodId}", fn (): ?TrainingPeriod => TrainingPeriod::query()
            ->where('tenant_id', $tenantId)
            ->find($periodId));
    }

    public static function defaultRosterPeriod(): ?TrainingPeriod
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return static::activeTrainingPeriod()
            ?? app(QueryMemo::class)->remember('training_periods', "latest:{$tenantId}", fn (): ?TrainingPeriod => TrainingPeriod::query()
                ->where('tenant_id', $tenantId)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first());
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $period = static::activeTrainingPeriod();

        if ($period === null) {
            return null;
        }

        $missingReportCount = static::studentRosterQuery((string) $period->getKey())
            ->whereDoesntHave('reports', fn (Builder $reportQuery): Builder => $reportQuery->where('training_period_id', $period->getKey()))
            ->count();

        return $missingReportCount > 0 ? (string) $missingReportCount : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    private static function studentSelect(): Select
    {
        return Select::make('student_id')
            ->label('Siswa')
            ->options(fn (): array => Student::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload()
            ->required();
    }

    private static function reportFileUpload(bool | Closure $required = false): FileUpload
    {
        return FileUpload::make('file_path')
            ->label('File rapor')
            ->disk('s3')
            ->visibility('private')
            ->previewable(false)
            ->maxSize(DocumentStorage::MAX_SIZE_KB)
            ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
            ->helperText(DocumentStorage::uploadHelperText())
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'students/reports'))
            ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'students/reports'))
            ->preventFilePathTampering(
                allowFilePathUsing: fn (string $file, ?Model $record): bool => $record instanceof Student
                    && hash_equals((string) static::studentReport($record)?->file_path, $file),
            )
            ->storeFileNamesIn('original_name')
            ->required($required === false ? fn (string $operation): bool => $operation === 'create' : $required);
    }

    private static function activeTrainingPeriodLabel(): string
    {
        return static::trainingPeriodLabel(static::activeTrainingPeriod()?->getKey());
    }

    private static function trainingPeriodLabel(?string $periodId): string
    {
        $period = filled($periodId)
            ? static::findTrainingPeriod(auth()->user()?->tenant_id, $periodId)
            : null;

        if ($period === null) {
            return 'Belum ada periode akademik aktif.';
        }

        return sprintf(
            '%s (%s - %s)',
            $period->name,
            $period->start_date?->format('d/m/Y'),
            $period->end_date?->format('d/m/Y'),
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Student::query()
                ->where('tenant_id', auth()->user()?->tenant_id))
            ->description(fn (HasTable $livewire): string => static::rosterPeriodDescription(
                data_get($livewire->getTableFilterState('training_period_id'), 'value'),
            ))
            ->emptyStateDescription(fn (HasTable $livewire): string => static::rosterEmptyStateDescription(
                data_get($livewire->getTableFilterState('training_period_id'), 'value'),
            ))
            ->columns([
                TextColumn::make('name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('student_squad')
                    ->label('Tim')
                    ->state(fn (Student $record): string => static::studentSquadName($record))
                    ->badge()
                    ->placeholder('-'),
                TextColumn::make('student_age_class')
                    ->label('Kelompok usia')
                    ->state(fn (Student $record): string => static::studentAgeClassName($record))
                    ->badge()
                    ->placeholder('-'),
                TextColumn::make('report_status')
                    ->label('Status rapor')
                    ->state(fn (Student $record): string => static::studentReport($record) === null ? 'Belum diupload' : 'Sudah diupload')
                    ->badge()
                    ->color(fn (Student $record): string => static::studentReport($record) === null ? 'warning' : 'success'),
                TextColumn::make('original_name')
                    ->label('Rapor')
                    ->state(fn (Student $record): ?string => static::studentReport($record) !== null ? 'Lihat Rapor' : null)
                    ->icon(fn (Student $record): ?Heroicon => static::studentReport($record) !== null ? Heroicon::OutlinedEye : null)
                    ->iconPosition(IconPosition::Before)
                    ->iconColor('primary')
                    ->color('primary')
                    ->url(fn (Student $record): ?string => static::canView($record) ? static::studentReportUrl($record) : null)
                    ->openUrlInNewTab()
                    ->placeholder('-')
                    ->tooltip(fn (Student $record): ?string => static::studentReport($record) !== null ? 'Lihat Rapor' : null),
                TextColumn::make('attendance_percentage')
                    ->label('Absensi siswa')
                    ->state(fn (Student $record, HasTable $livewire): string => static::attendancePercentage(
                        $record,
                        data_get($livewire->getTableFilterState('training_period_id'), 'value'),
                    ))
                    ->icon(Heroicon::OutlinedEye)
                    ->iconPosition(IconPosition::After)
                    ->iconColor('primary')
                    ->tooltip('Detail absensi')
                    ->action(static::attendanceSummaryAction())
                    ->visible(fn (): bool => StudentAttendanceResource::canViewAny())
                    ->color(fn (?string $state): string => AttendancePercentageColor::tone($state)),
            ])
            ->filters([
                static::periodFilter(),
                static::ageClassFilter(),
                static::squadFilter(),
                static::reportStatusFilter(),
                static::attendanceBandFilter(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5])
            ->deferFilters(false)
            ->defaultSort('name')
            ->records(fn (array $filters, ?string $search, int | string $page, int | string | null $recordsPerPage, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => static::studentRosterRecords(
                $filters,
                $search,
                $page,
                $recordsPerPage,
                $sortColumn,
                $sortDirection,
            ))
            ->recordActions([
                Action::make('uploadReport')
                    ->label(fn (?Model $record): string => static::studentReport($record instanceof Student ? $record : null) === null ? 'Upload Rapor' : 'Edit Rapor')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->iconButton()
                    ->tooltip(fn (?Model $record): string => static::studentReport($record instanceof Student ? $record : null) === null ? 'Upload Rapor' : 'Edit Rapor')
                    ->modal(true)
                    ->modalSubmitActionLabel(fn (?Model $record): string => static::studentReport($record instanceof Student ? $record : null) === null ? 'Upload Rapor' : 'Edit Rapor')
                    ->modalCancelActionLabel('Batal')
                    ->schema(static::rowReportFormComponents())
                    ->modalHeading(fn (?Model $record): string => (static::studentReport($record instanceof Student ? $record : null) === null ? 'Upload rapor ' : 'Edit Rapor ') . ($record?->name ?? 'siswa'))
                    ->fillForm(function (?Model $record): array {
                        $report = static::studentReport($record instanceof Student ? $record : null);

                        return $report instanceof PlayerReport
                            ? [
                                'file_path' => $report->file_path,
                                'original_name' => $report->original_name,
                            ]
                            : [];
                    })
                    ->visible(fn (?Model $record): bool => $record instanceof Student
                        && static::defaultRosterPeriod() !== null
                        && (static::studentReport($record) === null ? static::canCreate() : static::canEdit($record)))
                    ->action(function (?Model $record, array $data, LivewireComponent $livewire): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        abort_unless($record instanceof Student, 404);

                        $periodId = $livewire instanceof HasTable
                            ? data_get($livewire->getTableFilterState('training_period_id'), 'value')
                            : null;
                        $periodId ??= static::defaultRosterPeriod()?->getKey();

                        abort_unless(filled($periodId), 422, 'Periode akademik belum tersedia.');

                        $report = static::studentReport($record);

                        if ($report instanceof PlayerReport) {
                            app(PlayerReportService::class)->update($user, $report, $data);
                            static::refreshLivewireTable($livewire);
                            Notification::make()->success()->title('Rapor berhasil diganti')->send();

                            return;
                        }

                        app(PlayerReportService::class)->create($user, [
                            ...$data,
                            'student_id' => $record->getKey(),
                            'training_period_id' => $periodId,
                        ]);

                        static::refreshLivewireTable($livewire);
                        Notification::make()->success()->title('Rapor berhasil diunggah')->send();
                    }),
            ])
            ->recordActionsColumnLabel(null)
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteReports')
                        ->label('Hapus rapor terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records, LivewireComponent $livewire): void {
                            abort_unless(static::allows('report.delete'), 403);

                            $totalRecords = $records->count();
                            $periodId = $livewire instanceof HasTable
                                ? data_get($livewire->getTableFilterState('training_period_id'), 'value')
                                : null;
                            $deletableRecords = $records->map(function (mixed $record) use ($periodId): ?PlayerReport {
                                if ($record instanceof PlayerReport) {
                                    return static::canDelete($record) ? $record : null;
                                }

                                if (! $record instanceof Student) {
                                    return null;
                                }

                                $report = filled($periodId)
                                    ? $record->reports()->where('training_period_id', $periodId)->first()
                                    : $record->reports()
                                        ->orderByDesc(
                                            TrainingPeriod::select('start_date')
                                                ->whereColumn('training_periods.id', 'player_reports.training_period_id'),
                                        )
                                        ->orderByDesc('created_at')
                                        ->first();

                                return $report instanceof PlayerReport && static::canDelete($report) ? $report : null;
                            })->filter();

                            $deletableRecords->each(fn (PlayerReport $record): mixed => $record->delete());

                            static::refreshLivewireTable($livewire);

                            $deletedCount = $deletableRecords->count();
                            $blockedCount = $totalRecords - $deletedCount;
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} rapor")
                                ->body($blockedCount > 0 ? "{$blockedCount} rapor tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('report.delete')),
                ]),
            ]);
    }

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('training_period_id')
            ->label('Periode')
            ->options(fn (): array => TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderByDesc('start_date')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload()
            ->modifyFormFieldUsing(fn (Select $field): Select => $field->live())
            ->default(fn (): ?string => static::defaultRosterPeriod()?->getKey());
    }

    private static function reportStatusFilter(): SelectFilter
    {
        return SelectFilter::make('report_status')
            ->label('Status rapor')
            ->options([
                'uploaded' => 'Sudah diupload',
                'missing' => 'Belum diupload',
            ])
            ->modifyFormFieldUsing(fn (Select $field): Select => $field->live());
    }

    private static function attendanceBandFilter(): SelectFilter
    {
        return SelectFilter::make('attendance_band')
            ->label('Persentase absensi')
            ->options([
                'green' => 'Hijau — 75% atau lebih',
                'yellow' => 'Kuning/Oranye — 50% sampai kurang dari 75%',
                'red' => 'Merah — di bawah 50%',
            ])
            ->modifyFormFieldUsing(fn (Select $field): Select => $field->live())
            ->visible(fn (): bool => StudentAttendanceResource::canViewAny());
    }

    private static function attendanceSummaryAction(): Action
    {
        return Action::make('attendanceSummary')
            ->label('Detail absensi')
            ->tooltip('Detail absensi')
            ->modalHeading(fn (Student $record): string => 'Detail absensi - ' . $record->name)
            ->modalDescription('Rincian kehadiran siswa pada periode yang dipilih.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->schema(fn (Student $record): array => [
                Select::make('training_period_id')
                    ->label('Periode')
                    ->options(static::periodOptions())
                    ->required()
                    ->searchable()
                    ->preload()
                    ->live(),
                Grid::make(2)
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('Dari tanggal')
                            ->native(false)
                            ->live(),
                        DatePicker::make('date_until')
                            ->label('Sampai tanggal')
                            ->native(false)
                            ->afterOrEqual('date_from')
                            ->live(),
                    ]),
                Placeholder::make('summary')
                    ->label('')
                    ->content(function (Get $get) use ($record): HtmlString {
                        abort_unless(StudentAttendanceResource::canViewAny(), 403);

                        return StudentAttendanceResource::renderAttendanceSummary([
                            'student_id' => (string) $record->getKey(),
                            'person_name' => $record->name,
                        ], $get);
                    })
                    ->columnSpanFull(),
            ])
            ->visible(fn (): bool => StudentAttendanceResource::canViewAny())
            ->fillForm(fn (HasTable $livewire): array => [
                'training_period_id' => data_get($livewire->getTableFilterState('training_period_id'), 'value'),
                'date_from' => null,
                'date_until' => null,
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    /** @return array<string, string> */
    private static function periodOptions(): array
    {
        return TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private static function attendancePercentage(Student $student, ?string $periodId): string
    {
        $summary = static::attendanceSummary($student, $periodId);

        return (string) ($summary['percentage_formatted'] ?? '-');
    }

    private static function attendanceSummary(Student $student, ?string $periodId): ?array
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || $student->tenant_id !== $user->tenant_id || ! StudentAttendanceResource::canViewAny()) {
            return null;
        }

        if (blank($periodId)) {
            $bounds = app(QueryMemo::class)->remember('training_periods', "bounds:{$user->tenant_id}", fn (): ?TrainingPeriod => TrainingPeriod::query()
                ->where('tenant_id', $user->tenant_id)
                ->selectRaw('MIN(start_date) as min_start, MAX(end_date) as max_end')
                ->first());

            if ($bounds === null || blank($bounds->min_start) || blank($bounds->max_end)) {
                return null;
            }

            return app(AttendanceSummaryService::class)->student(
                $user,
                $student,
                from: (string) $bounds->min_start,
                until: (string) $bounds->max_end,
                includeLate: true,
                includeFormatted: true,
            );
        }

        $period = static::findTrainingPeriod($user->tenant_id, $periodId);

        if ($period === null) {
            return null;
        }

        return app(AttendanceSummaryService::class)->student(
            $user,
            $student,
            period: 'training_period',
            trainingPeriodId: (string) $period->getKey(),
            includeLate: true,
            includeFormatted: true,
        );
    }

    public static function attendanceBandMatches(?float $percentage, ?string $band): bool
    {
        if ($percentage === null) {
            return false;
        }

        return match ($band) {
            'green' => $percentage >= 75,
            'yellow' => $percentage >= 50 && $percentage < 75,
            'red' => $percentage < 50,
            default => false,
        };
    }

    /** @return array<int, string> */
    public static function attendanceBandStudentIds(
        ?string $periodId,
        ?string $ageClassId,
        ?string $squadId,
        ?string $attendanceBand,
        ?string $reportStatus = null,
    ): array {
        $query = static::studentRosterQuery($periodId, $ageClassId, $squadId)->setEagerLoads([]);

        if ($reportStatus === 'uploaded') {
            $query->whereHas('reports', fn (Builder $reportQuery): Builder => $reportQuery
                ->when(filled($periodId), fn (Builder $periodQuery): Builder => $periodQuery->where('training_period_id', $periodId)));
        } elseif ($reportStatus === 'missing') {
            $query->whereDoesntHave('reports', fn (Builder $reportQuery): Builder => $reportQuery
                ->when(filled($periodId), fn (Builder $periodQuery): Builder => $periodQuery->where('training_period_id', $periodId)));
        }

        $students = $query->get(['students.id', 'students.tenant_id']);

        if (blank($attendanceBand)) {
            return $students->modelKeys();
        }

        return $students
            ->filter(function (Student $student) use ($periodId, $attendanceBand): bool {
                $summary = static::attendanceSummary($student, $periodId);
                $percentage = isset($summary['percentage']) ? (float) $summary['percentage'] : null;

                return static::attendanceBandMatches($percentage, $attendanceBand);
            })
            ->modelKeys();
    }

    /** @param array<string, mixed> $filters
     * @param  Builder<PlayerReport>  $query
     * @return Builder<PlayerReport>
     */
    public static function applyRosterFiltersToReportQuery(Builder $query, array $filters): Builder
    {
        $reportStatus = data_get($filters, 'report_status.value');

        if ($reportStatus === 'missing') {
            return $query->whereRaw('1 = 0');
        }

        $periodId = data_get($filters, 'training_period_id.value');
        $normalizedFilters = static::normalizeRosterFilters(
            filled($periodId) ? (string) $periodId : null,
            data_get($filters, 'age_class_id.value'),
            data_get($filters, 'squad_id.value'),
        );
        $ageClassId = $normalizedFilters['age_class_id'];
        $squadId = $normalizedFilters['squad_id'];
        $attendanceBand = data_get($filters, 'attendance_band.value');

        if (blank($ageClassId) && blank($squadId) && blank($attendanceBand)) {
            return $query;
        }

        $studentIds = static::attendanceBandStudentIds(
            $normalizedFilters['period_id'],
            $ageClassId,
            $squadId,
            $attendanceBand,
            $reportStatus,
        );

        return $query->whereIn('player_reports.student_id', $studentIds);
    }

    public static function ageClassFilter(): SelectFilter
    {
        return SelectFilter::make('age_class_id')
            ->label('Kelompok usia')
            ->options(fn (): array => AgeClass::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload()
            ->modifyFormFieldUsing(fn (Select $field): Select => $field
                ->live()
                ->afterStateUpdated(function (HasTable $livewire): void {
                    $filters = $livewire->tableFilters ?? [];
                    data_set($filters, 'squad_id.value', null);
                    $livewire->tableFilters = $filters;
                    $livewire->resetPage();
                    $livewire->flushCachedTableRecords();
                }));
    }

    public static function squadFilter(): SelectFilter
    {
        return SelectFilter::make('squad_id')
            ->label('Tim')
            ->options(fn (HasTable $livewire): array => static::squadOptionsForAgeClass(
                data_get($livewire->getTableFilterState('age_class_id'), 'value'),
            ))
            ->searchable()
            ->preload()
            ->modifyFormFieldUsing(fn (Select $field): Select => $field
                ->live()
                ->key(fn (HasTable $livewire): string => 'player-report-squad-filter-' . (data_get($livewire->getTableFilterState('age_class_id'), 'value') ?: 'all')));
    }

    /** @return array<string, string> */
    private static function squadOptionsForAgeClass(?string $ageClassId): array
    {
        return Squad::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->when(filled($ageClassId), fn (Builder $query): Builder => $query->where('age_class_id', $ageClassId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array{period_id: ?string, age_class_id: ?string, squad_id: ?string}
     */
    public static function normalizeRosterFilters(
        ?string $periodId,
        ?string $ageClassId,
        ?string $squadId,
    ): array {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [
                'period_id' => null,
                'age_class_id' => null,
                'squad_id' => null,
            ];
        }

        $periodId = filled($periodId) && TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($periodId)
            ->exists()
                ? $periodId
                : null;

        $ageClassId = filled($ageClassId) && AgeClass::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($ageClassId)
            ->exists()
                ? $ageClassId
                : null;

        $squadId = filled($squadId) && Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->when(filled($ageClassId), fn (Builder $query): Builder => $query->where('age_class_id', $ageClassId))
            ->whereKey($squadId)
            ->exists()
                ? $squadId
                : null;

        return [
            'period_id' => $periodId,
            'age_class_id' => $ageClassId,
            'squad_id' => $squadId,
        ];
    }

    /**
     * @param  Builder<PlayerReport>  $query
     * @return Builder<PlayerReport>
     */
    public static function applyPeriodFilter(Builder $query, ?string $periodId): Builder
    {
        return $query->when(filled($periodId), fn (Builder $reportQuery): Builder => $reportQuery->where('player_reports.training_period_id', $periodId));
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        if ($record instanceof Student) {
            $user = auth()->user();

            return $user instanceof User
                && Student::query()->where('tenant_id', $user->tenant_id)->whereKey($record->getKey())->exists();
        }

        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    /** @return Builder<PlayerReport> */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'trainingPeriod',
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

            $query->whereHas('student.squadMemberships.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
        }

        return $query
            ->orderByDesc(
                TrainingPeriod::select('start_date')
                    ->whereColumn('training_periods.id', 'player_reports.training_period_id'),
            )
            ->orderByDesc('player_reports.created_at')
            ->orderByDesc('player_reports.id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePlayerReports::route('/'),
        ];
    }

    /** @return LengthAwarePaginator<int, Student> */
    private static function studentRosterRecords(
        array $filters,
        ?string $search,
        int | string $page,
        int | string | null $recordsPerPage,
        ?string $sortColumn,
        ?string $sortDirection,
    ): LengthAwarePaginator {
        $normalizedFilters = static::normalizeRosterFilters(
            data_get($filters, 'training_period_id.value'),
            data_get($filters, 'age_class_id.value'),
            data_get($filters, 'squad_id.value'),
        );

        $query = static::studentRosterQuery(
            $normalizedFilters['period_id'],
            $normalizedFilters['age_class_id'],
            $normalizedFilters['squad_id'],
        );

        $reportStatus = data_get($filters, 'report_status.value');

        if ($reportStatus === 'uploaded') {
            $query->whereHas('reports', fn (Builder $reportQuery): Builder => $reportQuery
                ->when(filled($normalizedFilters['period_id']), fn (Builder $periodQuery): Builder => $periodQuery->where('training_period_id', $normalizedFilters['period_id'])));
        } elseif ($reportStatus === 'missing') {
            $query->whereDoesntHave('reports', fn (Builder $reportQuery): Builder => $reportQuery
                ->when(filled($normalizedFilters['period_id']), fn (Builder $periodQuery): Builder => $periodQuery->where('training_period_id', $normalizedFilters['period_id'])));
        }

        $attendanceBand = data_get($filters, 'attendance_band.value');

        if (filled($attendanceBand)) {
            $studentIds = static::attendanceBandStudentIds(
                $normalizedFilters['period_id'],
                $normalizedFilters['age_class_id'],
                $normalizedFilters['squad_id'],
                $attendanceBand,
                $reportStatus,
            );
            $query->whereIn('students.id', $studentIds);
        }

        if (filled($search)) {
            $query->whereRaw('LOWER(students.name) LIKE LOWER(?)', ['%' . addcslashes($search, '%_') . '%']);
        }

        if ($sortColumn === 'name') {
            $query->orderBy('students.name', $sortDirection === 'desc' ? 'desc' : 'asc');
        }

        $perPage = $recordsPerPage === 'all'
            ? max($query->count(), 1)
            : max((int) ($recordsPerPage ?? 10), 1);

        return $query->paginate($perPage, ['*'], 'page', max((int) $page, 1));
    }

    /** @return Builder<Student> */
    public static function studentRosterQuery(?string $periodId, ?string $ageClassId = null, ?string $squadId = null): Builder
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? $user->tenant_id : null;
        $period = filled($periodId) && $tenantId !== null
            ? TrainingPeriod::query()->where('tenant_id', $tenantId)->find($periodId)
            : null;

        $query = Student::query()->where('students.tenant_id', $tenantId);

        if (filled($periodId) && $period === null) {
            return $query->whereRaw('1 = 0');
        }

        $membershipScope = function (Builder | HasMany $membershipQuery) use ($period, $ageClassId, $squadId): void {
            if ($period !== null) {
                $membershipQuery->where(function (Builder $periodMembershipQuery) use ($period): void {
                    $periodMembershipQuery
                        ->where(function (Builder $dateOverlapQuery) use ($period): void {
                            $dateOverlapQuery
                                ->whereDate('starts_at', '<=', $period->end_date->toDateString())
                                ->where(function (Builder $dateQuery) use ($period): void {
                                    $dateQuery
                                        ->whereNull('ends_at')
                                        ->orWhereDate('ends_at', '>=', $period->start_date->toDateString());
                                });
                        })
                        ->orWhere(function (Builder $currentQuery): void {
                            $currentQuery
                                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                                ->whereNull('ends_at');
                        });
                });
            }

            $membershipQuery
                ->when(filled($squadId), fn (Builder $query): Builder => $query->where('squad_id', $squadId))
                ->when(filled($ageClassId), fn (Builder $query): Builder => $query->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('age_class_id', $ageClassId)));
        };

        $isCoachScoped = $user instanceof User && static::isCoachScoped($user);

        $query->where(function (Builder $studentQuery) use ($membershipScope, $period, $ageClassId, $squadId, $isCoachScoped): void {
            $studentQuery->whereHas('squadMemberships', $membershipScope);

            if (blank($ageClassId) && blank($squadId) && ! $isCoachScoped) {
                $studentQuery->orWhereHas('reports', function (Builder $reportQuery) use ($period): void {
                    if ($period !== null) {
                        $reportQuery->where('training_period_id', $period->getKey());
                    }
                });

                $studentQuery->orWhere('students.player_status', 'active');
            }
        });

        if ($isCoachScoped) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->whereHas('squadMemberships', function (Builder $membershipQuery) use ($membershipScope, $coachProfileId): void {
                $membershipScope($membershipQuery);
                $membershipQuery->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                    ->active()
                    ->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query
            ->with([
                'squadMemberships' => function (HasMany $membershipQuery) use ($membershipScope): void {
                    $membershipScope($membershipQuery);
                    $membershipQuery
                        ->orderByRaw(
                            'CASE WHEN status = ? AND ends_at IS NULL THEN 0 ELSE 1 END',
                            [StudentSquadMembership::STATUS_ACTIVE],
                        )
                        ->orderByDesc('starts_at')
                        ->with('squad.ageClass');
                },
                'reports' => function (HasMany $reportQuery) use ($period): void {
                    if ($period !== null) {
                        $reportQuery->where('training_period_id', $period->getKey());

                        return;
                    }

                    $reportQuery
                        ->orderByDesc(
                            TrainingPeriod::select('start_date')
                                ->whereColumn('training_periods.id', 'player_reports.training_period_id'),
                        )
                        ->orderByDesc('created_at');
                },
            ])
            ->orderBy('students.name')
            ->orderBy('students.id');
    }

    /** @return array<int, Component> */
    private static function rowReportFormComponents(): array
    {
        return [
            Placeholder::make('period')
                ->label('Periode akademik')
                ->content(function (LivewireComponent $livewire): string {
                    $periodId = $livewire instanceof HasTable
                        ? data_get($livewire->getTableFilterState('training_period_id'), 'value')
                        : null;

                    return static::trainingPeriodLabel($periodId ?? static::defaultRosterPeriod()?->getKey());
                }),
            static::reportFileUpload(true),
        ];
    }

    private static function studentReport(?Student $student): ?PlayerReport
    {
        return $student?->relationLoaded('reports') ? $student->reports->first() : null;
    }

    private static function studentReportUrl(Student $student): ?string
    {
        $report = static::studentReport($student);

        return $report === null
            ? null
            : DocumentStorage::temporaryUrl($report->file_path, $report->original_name, $report->mime_type);
    }

    private static function studentSquadName(?Student $student): string
    {
        if ($student === null) {
            return '-';
        }

        $membership = $student->squadMemberships->first();

        return $membership?->squad?->name ?? '-';
    }

    private static function studentAgeClassName(?Student $student): string
    {
        if ($student === null) {
            return '-';
        }

        $membership = $student->squadMemberships->first();

        return $membership?->squad?->ageClass?->name ?? '-';
    }

    private static function refreshLivewireTable(LivewireComponent $livewire): void
    {
        if ($livewire instanceof HasTable) {
            $livewire->flushCachedTableRecords();
        }

        if (method_exists($livewire, 'forceRender')) {
            $livewire->forceRender();
        }
    }

    private static function rosterPeriodDescription(?string $periodId): string
    {
        if (blank($periodId)) {
            $hasPeriod = TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->exists();

            return $hasPeriod
                ? 'Menampilkan seluruh siswa aktif, anggota tim, dan pemilik rapor di semua periode akademik.'
                : 'Menampilkan seluruh siswa aktif di semua periode akademik. Tambahkan periode akademik jika ingin mengunggah rapor per periode.';
        }

        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->find($periodId);

        if ($period === null) {
            return 'Periode akademik tidak ditemukan.';
        }

        return sprintf(
            'Menampilkan seluruh siswa aktif, anggota tim aktif, dan pemilik rapor pada %s.',
            static::trainingPeriodLabel($periodId),
        );
    }

    private static function rosterEmptyStateDescription(?string $periodId): string
    {
        if (blank($periodId)) {
            return 'Belum ada siswa yang sesuai filter di semua periode akademik.';
        }

        return sprintf(
            'Belum ada siswa yang sesuai filter pada %s.',
            static::trainingPeriodLabel($periodId),
        );
    }
}
