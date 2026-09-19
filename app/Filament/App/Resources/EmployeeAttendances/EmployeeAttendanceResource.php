<?php

namespace App\Filament\App\Resources\EmployeeAttendances;

use App\Filament\App\Resources\TenantResource;
use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
use App\Models\User;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('record_type')->label('Jenis')->badge(),
                TextColumn::make('employee.full_name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('attendance_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('check_in_at')->label('Check-in')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_out_at')->label('Check-out')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_in_distance_meters')->label('Jarak masuk (m)')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                static::dateRangeFilter(),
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
                'employee_attendance_entries.check_in_latitude',
                'employee_attendance_entries.check_in_longitude',
                'employee_attendance_entries.check_out_latitude',
                'employee_attendance_entries.check_out_longitude',
                'employee_attendance_entries.check_in_distance_meters',
                'employee_attendance_entries.check_out_distance_meters',
                'employee_attendance_entries.check_in_radius_snapshot',
                'employee_attendance_entries.check_out_radius_snapshot',
                'employee_attendance_entries.check_in_selfie_path',
                'employee_attendance_entries.check_out_selfie_path',
                'employee_attendance_entries.notes',
            ])
            ->selectRaw("'employee' as attendance_source")
            ->selectRaw("'Official' as record_type");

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
                'coach_attendance_entries.check_in_latitude',
                'coach_attendance_entries.check_in_longitude',
                'coach_attendance_entries.check_out_latitude',
                'coach_attendance_entries.check_out_longitude',
                'coach_attendance_entries.check_in_distance_meters',
                'coach_attendance_entries.check_out_distance_meters',
                'coach_attendance_entries.check_in_radius_snapshot',
                'coach_attendance_entries.check_out_radius_snapshot',
                'coach_attendance_entries.check_in_selfie_path',
                'coach_attendance_entries.check_out_selfie_path',
                'coach_attendance_entries.notes',
            ])
            ->selectRaw("'coach' as attendance_source")
            ->selectRaw("'Pelatih' as record_type");

        return $employeeEntries->unionAll($coachEntries);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || ! static::allows(static::$viewPermission)) {
            return $query;
        }

        return $query->fromSub(static::attendanceRecordsQuery(), 'employee_attendance_entries');
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range tanggal')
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

        return match ($record->getAttribute('attendance_source')) {
            'coach' => CoachAttendanceEntry::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($record->getKey())
                ->exists(),
            'employee' => EmployeeAttendanceEntry::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($record->getKey())
                ->exists(),
            default => false,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployeeAttendances::route('/'),
        ];
    }
}
