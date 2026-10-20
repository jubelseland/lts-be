<?php

namespace App\Filament\App\Resources\EmployeeAttendances;

use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Resources\TenantResource;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Squad;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\AttendanceSummaryService;
use App\Support\AttendancePercentageColor;
use App\Support\ImageStorage;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use UnitEnum;

/** @extends TenantResource<EmployeeAttendanceEntry> */
class EmployeeAttendanceResource extends TenantResource
{
    protected static ?string $model = EmployeeAttendanceEntry::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Personel';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Absensi Official & Pelatih';

    protected static ?string $modelLabel = 'Absensi Official & Pelatih';

    protected static ?string $pluralModelLabel = 'Absensi Official & Pelatih';

    protected static string $viewPermission = 'employee_attendance.view';

    protected static ?string $updatePermission = 'employee_attendance.override';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->label('Status')->options(static::statusOptions())->required(),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ]);
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            'present' => 'Hadir',
            'late' => 'Terlambat',
            'absent' => 'Tidak hadir',
            'excused' => 'Izin',
        ];
    }

    /** @return array<string, string> */
    public static function attendanceTypeOptions(): array
    {
        return [
            'employee' => 'Official',
            'coach' => 'Pelatih',
        ];
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'present' => 'success',
            'late' => 'warning',
            'absent' => 'danger',
            'excused' => 'info',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('record_type')->label('Jenis')->badge(),
                TextColumn::make('employee.full_name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('attendance_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => static::statusOptions()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
                TextColumn::make('check_in_at')->label('Check-in')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_out_at')->label('Check-out')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_in_distance_meters')->label('Jarak masuk (m)')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([static::employeeGroup()])
            ->defaultGroup('employee.full_name')
            ->defaultSort('created_at', 'desc')
            ->groupingSettingsHidden()
            ->toolbarActions([
                Action::make('attendanceInfo')
                    ->label('Informasi perhitungan persentase absensi')
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->iconButton()
                    ->tooltip(fn (HasTable $livewire): string => static::attendanceTableDescription($livewire))
                    ->extraAttributes(['class' => 'ssb-attendance-info-action']),
            ])
            ->filters([
                static::periodFilter(),
                static::dateRangeFilter(),
                SelectFilter::make('attendance_source')
                    ->label('Jenis')
                    ->options(static::attendanceTypeOptions()),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(static::statusOptions()),
                static::employeeRoleFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                Action::make('override')
                    ->label('Koreksi')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Koreksi absensi')
                    ->schema([
                        Select::make('status')->label('Status')->options(static::statusOptions())->required(),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->fillForm(fn (EmployeeAttendanceEntry $record): array => $record->only(['status', 'notes']))
                    ->visible(fn (EmployeeAttendanceEntry $record): bool => static::canEdit($record))
                    ->action(function (EmployeeAttendanceEntry $record, array $data): void {
                        abort_unless(static::canEdit($record), 403);

                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        $entry = match ($record->getAttribute('attendance_source')) {
                            'coach' => CoachAttendanceEntry::query()
                                ->where('tenant_id', $user->tenant_id)
                                ->findOrFail($record->getKey()),
                            'employee' => EmployeeAttendanceEntry::query()
                                ->where('tenant_id', $user->tenant_id)
                                ->findOrFail($record->getKey()),
                            default => abort(422, 'Sumber absensi tidak dikenal.'),
                        };

                        $entry->update($data);
                        Notification::make()->success()->title('Absensi berhasil dikoreksi')->send();
                    }),
                Action::make('viewSelfie')
                    ->label('Lihat selfie masuk')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat selfie masuk')
                    ->url(fn (EmployeeAttendanceEntry $record): ?string => ImageStorage::temporaryUrl($record->getAttribute('check_in_selfie_path')))
                    ->openUrlInNewTab()
                    ->visible(fn (EmployeeAttendanceEntry $record): bool => static::canView($record) && filled($record->getAttribute('check_in_selfie_path'))),
            ])
            ->poll('10s');
    }

    public static function attendanceRecordsQuery(): QueryBuilder
    {
        $employeeEntries = DB::table('employee_attendance_entries')
            ->select([
                'employee_attendance_entries.id',
                'employee_attendance_entries.tenant_id',
                'employee_attendance_entries.employee_id',
                'employee_attendance_entries.attendance_date',
                'employee_attendance_entries.status',
                'employee_attendance_entries.check_in_at',
                'employee_attendance_entries.check_out_at',
                'employee_attendance_entries.check_in_distance_meters',
                'employee_attendance_entries.check_in_selfie_path',
                'employee_attendance_entries.notes',
                'employee_attendance_entries.created_at',
            ])
            ->selectRaw("'employee' as attendance_source")
            ->selectRaw("'Official' as record_type")
            ->selectRaw('NULL as training_period_id');

        $coachEntries = DB::table('coach_attendance_entries')
            ->join('coach_profiles', 'coach_profiles.id', '=', 'coach_attendance_entries.coach_profile_id')
            ->join('employees', 'employees.id', '=', 'coach_profiles.employee_id')
            ->join('training_sessions', 'training_sessions.id', '=', 'coach_attendance_entries.training_session_id')
            ->select([
                'coach_attendance_entries.id',
                'coach_attendance_entries.tenant_id',
                DB::raw('employees.id as employee_id'),
                DB::raw('training_sessions.session_date as attendance_date'),
                'coach_attendance_entries.status',
                'coach_attendance_entries.check_in_at',
                'coach_attendance_entries.check_out_at',
                'coach_attendance_entries.check_in_distance_meters',
                'coach_attendance_entries.check_in_selfie_path',
                'coach_attendance_entries.notes',
                'coach_attendance_entries.created_at',
            ])
            ->selectRaw("'coach' as attendance_source")
            ->selectRaw("'Pelatih' as record_type")
            ->addSelect('training_sessions.training_period_id');

        return $employeeEntries->unionAll($coachEntries);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || ! static::allows(static::$viewPermission)) {
            return $query;
        }

        return $query
            ->fromSub(static::attendanceRecordsQuery(), 'employee_attendance_entries')
            ->with('employee:id,tenant_id,full_name,employee_number')
            ->orderByDesc('employee_attendance_entries.attendance_date')
            ->orderByDesc('employee_attendance_entries.check_in_at')
            ->orderByDesc('employee_attendance_entries.created_at');
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang tanggal')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal'),
                DatePicker::make('date_until')->label('Sampai tanggal')->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->indicateUsing(function (array $data): array {
                $from = $data['date_from'] ?? null;
                $until = $data['date_until'] ?? null;

                if (blank($from) && blank($until)) {
                    return [];
                }

                return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
            })
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter(
                $query,
                $data['date_from'] ?? null,
                $data['date_until'] ?? null,
            ));
    }

    public static function periodFilter(): SelectFilter
    {
        return SelectFilter::make('training_period_id')
            ->label('Periode')
            ->options(fn (): array => static::periodOptions())
            ->default(fn (): ?string => static::activeTrainingPeriod()?->getKey())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyPeriodFilter($query, $data['value'] ?? null));
    }

    public static function activeTrainingPeriod(): ?TrainingPeriod
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return TrainingPeriod::query()
            ->where('tenant_id', $tenantId)
            ->active()
            ->orderByDesc('start_date')
            ->first();
    }

    private static function attendanceTableDescription(HasTable $livewire): string
    {
        $periodId = data_get($livewire->getTableFilterState('training_period_id'), 'value');
        $period = filled($periodId)
            ? TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->find($periodId)
            : null;
        $dateRange = $livewire->getTableFilterState('date_range') ?? [];
        $dateFrom = $dateRange['date_from'] ?? null;
        $dateUntil = $dateRange['date_until'] ?? null;

        $rangeLabels = [];

        if ($period !== null) {
            $rangeLabels[] = sprintf(
                '%s (%s s/d %s)',
                $period->name,
                $period->start_date?->format('d/m/Y'),
                $period->end_date?->format('d/m/Y'),
            );
        }

        if (filled($dateFrom) || filled($dateUntil)) {
            $rangeLabels[] = sprintf(
                'filter tanggal %s s/d %s',
                static::formatAttendanceDate($dateFrom, 'awal'),
                static::formatAttendanceDate($dateUntil, 'akhir'),
            );
        }

        $rangeLabel = $rangeLabels === [] ? 'seluruh data' : implode('; ', $rangeLabels);

        return "Presentase Official: (Hadir + Terlambat) / (Hari kerja - Izin resmi) x 100%. Presentase Pelatih: (Hadir + Terlambat) / (Sesi latihan - Izin resmi) x 100%. Sesi dibatalkan tidak dihitung. Periode: {$rangeLabel}.";
    }

    private static function formatAttendanceDate(mixed $date, string $fallback): string
    {
        return filled($date) ? Carbon::parse((string) $date)->format('d/m/Y') : $fallback;
    }

    /**
     * @param  Builder<EmployeeAttendanceEntry>  $query
     * @return Builder<EmployeeAttendanceEntry>
     */
    public static function applyPeriodFilter(Builder $query, ?string $periodId): Builder
    {
        if (blank($periodId)) {
            return $query;
        }

        $period = TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->find($periodId);

        if ($period === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereDate('attendance_date', '>=', $period->start_date->toDateString())
            ->whereDate('attendance_date', '<=', $period->end_date->toDateString())
            ->where(function (Builder $periodQuery) use ($period): void {
                $periodQuery
                    ->where('attendance_source', 'employee')
                    ->orWhere('training_period_id', $period->getKey());
            });
    }

    private static function employeeGroup(): Group
    {
        return Group::make('employee.full_name')
            ->label('Nama')
            ->collapsible()
            ->titlePrefixedWithLabel(false)
            ->orderQueryUsing(fn (Builder $query): Builder => $query
                ->reorder()
                ->orderByRaw('MAX(employee_attendance_entries.created_at) OVER (PARTITION BY employee_attendance_entries.employee_id) DESC')
                ->orderBy('employee_attendance_entries.employee_id')
                ->orderByDesc('employee_attendance_entries.created_at')
                ->orderByDesc('employee_attendance_entries.id'))
            ->getTitleFromRecordUsing(fn (EmployeeAttendanceEntry $record): HtmlString => static::attendanceGroupTitle($record))
            ->getDescriptionFromRecordUsing(fn (EmployeeAttendanceEntry $record): ?HtmlString => static::attendanceGroupDescription($record));
    }

    private static function attendanceGroupTitle(EmployeeAttendanceEntry $record): HtmlString
    {
        $name = $record->employee?->full_name ?? 'Tanpa nama';

        return new HtmlString(e($name));
    }

    private static function attendanceGroupDescription(EmployeeAttendanceEntry $record): ?HtmlString
    {
        $user = auth()->user();
        $period = static::activeTrainingPeriod();

        if (! $user instanceof User || $period === null || $record->employee === null) {
            return null;
        }

        $summary = match ($record->getAttribute('attendance_source')) {
            'coach' => static::coachAttendanceSummary($user, $record, $period),
            default => app(AttendanceSummaryService::class)->employee(
                $user,
                $record->employee,
                $period->start_date->toDateString(),
                $period->end_date->toDateString(),
            ),
        };
        $percentage = ($summary['total'] ?? 0) > 0
            ? ($summary['percentage_formatted'] ?? null)
            : null;
        $tone = AttendancePercentageColor::tone($percentage);

        $arguments = Js::from([
            'employee_id' => (string) $record->getAttribute('employee_id'),
            'attendance_source' => (string) $record->getAttribute('attendance_source'),
            'person_name' => $record->employee->full_name,
        ])->toHtml();

        return new HtmlString(sprintf(
            '<span class="ssb-attendance-percentage ssb-attendance-percentage--%s">Persentase: %s</span><button type="button" wire:click.stop="mountAction(\'attendanceSummary\', %s)" class="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium text-primary-600 ring-1 ring-inset ring-primary-200 hover:bg-primary-50 ssb-attendance-group-detail">Detail</button>',
            $tone,
            e($percentage ?? '-'),
            $arguments,
        ));
    }

    /** @return array<string, string> */
    public static function periodOptions(): array
    {
        return TrainingPeriod::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function renderAttendanceSummary(array $arguments, Get $get): HtmlString
    {
        $source = $arguments['attendance_source'] ?? 'employee';
        $teamDetails = $source === 'coach'
            ? static::coachTeamDetailsHtml($arguments)
            : '';
        $periodId = $get('training_period_id');
        $period = filled($periodId)
            ? TrainingPeriod::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->find($periodId)
            : null;

        if ($period === null) {
            return new HtmlString($teamDetails . '<p class="text-sm text-gray-500">Pilih periode untuk melihat detail absensi.</p>');
        }

        $summary = static::attendanceSummary(
            $arguments,
            $period,
            $get('date_from'),
            $get('date_until'),
        );

        if ($summary === null) {
            return new HtmlString($teamDetails . '<p class="text-sm text-gray-500">Belum ada data absensi pada filter tersebut.</p>');
        }

        $isOfficial = $source === 'employee';
        $total = $isOfficial ? ($summary['total_workdays'] ?? 0) : ($summary['total_sessions'] ?? 0);
        $present = $isOfficial ? ($summary['present_workdays'] ?? 0) : ($summary['present_sessions'] ?? 0);
        $late = $isOfficial ? ($summary['late_workdays'] ?? 0) : ($summary['late_sessions'] ?? 0);
        $excused = $isOfficial ? ($summary['excused_workdays'] ?? 0) : ($summary['excused_sessions'] ?? 0);
        $absent = $isOfficial ? ($summary['absent_workdays'] ?? 0) : ($summary['absent'] ?? 0);
        $items = [
            ['Hadir', $present],
            ['Terlambat', $late],
        ];

        if (! $isOfficial) {
            $items[] = ['Izin resmi', $excused];
            $items[] = ['Sakit', $summary['sick_sessions'] ?? 0];
            $items[] = ['Alpa', $summary['alpha_sessions'] ?? 0];
            $items[] = ['Belum dicatat', $summary['unrecorded_sessions'] ?? 0];
        } else {
            foreach ($summary['leave_breakdown'] ?? [] as $leave) {
                $items[] = [$leave['label'], $leave['sessions']];
            }
        }

        $items[] = [$isOfficial ? 'Tidak hadir' : 'Tidak hadir total', $absent];

        $rows = collect($items)->map(function (array $item) use ($total): string {
            $percentage = $total > 0 ? number_format(($item[1] / $total) * 100, 1) . '%' : '0.0%';

            return sprintf(
                '<div class="flex items-center justify-between gap-4 border-b border-gray-100 py-2"><span class="text-sm text-gray-600">%s</span><span class="text-sm font-semibold text-gray-950">%s <span class="font-normal text-gray-500">(%s)</span></span></div>',
                e($item[0]),
                e((string) $item[1]),
                e($percentage),
            );
        })->implode('');
        $range = $summary['period'] ?? [];
        $rangeText = sprintf(
            '%s s/d %s',
            Carbon::parse((string) ($range['from'] ?? $period->start_date))->format('d/m/Y'),
            Carbon::parse((string) ($range['until'] ?? $period->end_date))->format('d/m/Y'),
        );
        $basis = $isOfficial ? 'hari kerja efektif' : 'sesi latihan efektif';

        return new HtmlString(sprintf(
            '<div class="space-y-4">%s<div class="rounded-lg bg-primary-50 p-4"><div class="text-xs text-primary-700">Persentase kehadiran</div><div class="text-2xl font-bold text-primary-900">%s</div><div class="mt-1 text-xs text-primary-700">Hadir + terlambat dibanding %s.</div></div><div><div class="mb-2 text-xs font-medium text-gray-500">Periode: %s</div>%s<div class="flex items-center justify-between gap-4 pt-3"><span class="text-sm font-medium text-gray-700">Total %s</span><span class="text-sm font-bold text-gray-950">%s</span></div></div></div>',
            $teamDetails,
            e($summary['percentage_formatted'] ?? '0.0%'),
            e($basis),
            e($rangeText),
            $rows,
            $isOfficial ? 'hari kerja' : 'sesi',
            e((string) $total),
        ));
    }

    /** @param array<string, mixed> $arguments */
    private static function coachTeamDetailsHtml(array $arguments): string
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            return '';
        }

        $coach = CoachProfile::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('employee_id', $arguments['employee_id'] ?? null)
            ->with('squads.ageClass')
            ->first();

        if ($coach === null) {
            return '';
        }

        $teams = $coach->squads->map(fn (Squad $squad): string => sprintf(
            '<div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 py-2 last:border-0"><span class="text-sm font-medium text-gray-900">%s <span class="font-normal text-gray-500">(%s)</span></span><span class="text-xs text-gray-600">%s</span></div>',
            e($squad->name),
            e($squad->code),
            e(SquadResource::ageClassLabel($squad->ageClass)),
        ))->implode('');

        return sprintf(
            '<div class="rounded-lg border border-gray-200 p-4"><div class="mb-1 text-xs font-medium text-gray-500">Tim aktif yang diajar</div>%s</div>',
            $teams !== '' ? $teams : '<div class="text-sm text-gray-500">Belum terdaftar pada tim aktif.</div>',
        );
    }

    /** @return array<string, mixed>|null */
    private static function attendanceSummary(array $arguments, TrainingPeriod $period, mixed $dateFrom, mixed $dateUntil): ?array
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            return null;
        }

        $from = Carbon::parse($period->start_date->toDateString());
        $until = Carbon::parse($period->end_date->toDateString());

        if (filled($dateFrom)) {
            $selectedFrom = Carbon::parse((string) $dateFrom);
            $from = $selectedFrom->greaterThan($from) ? $selectedFrom : $from;
        }

        if (filled($dateUntil)) {
            $selectedUntil = Carbon::parse((string) $dateUntil);
            $until = $selectedUntil->lessThan($until) ? $selectedUntil : $until;
        }

        if ($from->greaterThan($until)) {
            return null;
        }

        $source = $arguments['attendance_source'] ?? 'employee';
        $employee = Employee::query()
            ->where('tenant_id', $user->tenant_id)
            ->find($arguments['employee_id'] ?? null);

        if ($employee === null) {
            return null;
        }

        if ($source === 'coach') {
            $coach = CoachProfile::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('employee_id', $employee->getKey())
                ->first();

            return $coach === null
                ? null
                : app(AttendanceSummaryService::class)->coach(
                    $user,
                    $coach,
                    $from->toDateString(),
                    $until->toDateString(),
                    period: 'training_period',
                    trainingPeriodId: (string) $period->getKey(),
                );
        }

        return app(AttendanceSummaryService::class)->employee(
            $user,
            $employee,
            $from->toDateString(),
            $until->toDateString(),
        );
    }

    /** @return array<string, mixed> */
    private static function coachAttendanceSummary(User $user, EmployeeAttendanceEntry $record, TrainingPeriod $period): array
    {
        $coach = CoachProfile::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('employee_id', $record->getAttribute('employee_id'))
            ->first();

        if ($coach === null) {
            return [];
        }

        return app(AttendanceSummaryService::class)->coach(
            $user,
            $coach,
            period: 'training_period',
            trainingPeriodId: (string) $period->getKey(),
        );
    }

    /**
     * @param  Builder<EmployeeAttendanceEntry>  $query
     * @return Builder<EmployeeAttendanceEntry>
     */
    public static function applyDateRangeFilter(Builder $query, ?string $dateFrom, ?string $dateUntil): Builder
    {
        return $query
            ->when(filled($dateFrom), fn (Builder $dateQuery): Builder => $dateQuery->whereDate('attendance_date', '>=', $dateFrom))
            ->when(filled($dateUntil), fn (Builder $dateQuery): Builder => $dateQuery->whereDate('attendance_date', '<=', $dateUntil));
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || blank($user->tenant_id)) {
            return false;
        }

        $source = $record->getAttribute('attendance_source') ?? match (true) {
            $record instanceof CoachAttendanceEntry => 'coach',
            $record instanceof EmployeeAttendanceEntry => 'employee',
            default => null,
        };

        return in_array($source, ['coach', 'employee'], true)
            && (string) $record->getAttribute('tenant_id') === (string) $user->tenant_id;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployeeAttendances::route('/'),
        ];
    }
}
