<?php

namespace App\Filament\App\Resources\Squads\StudentAttendances;

use App\Filament\App\Resources\TenantResource;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\StudentValueLabel;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StudentAttendanceResource extends TenantResource
{
    protected static ?string $model = StudentAttendanceEntry::class;

    protected static ?string $slug = 'student-attendances';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Absensi Siswa';

    protected static ?string $modelLabel = 'Absensi Siswa';

    protected static ?string $pluralModelLabel = 'Absensi Siswa';

    protected static string $viewPermission = 'student_attendance.view';

    protected static ?string $createPermission = 'student_attendance.create';

    protected static ?string $updatePermission = 'student_attendance.update';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->label('Status')->options(static::statusOptions())->required(),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ]);
    }

    /** @return array<int, Component> */
    public static function createFormComponents(): array
    {
        return [
            Select::make('training_session_id')
                ->label('Sesi latihan')
                ->options(function (): array {
                    $user = auth()->user();
                    $query = TrainingSession::query()->where('tenant_id', $user?->tenant_id);

                    if ($user instanceof User && static::isCoachScoped($user)) {
                        $coachProfileId = $user->coachProfile?->getKey();

                        if ($coachProfileId === null) {
                            return [];
                        }

                        $query->where(function (Builder $sessionQuery) use ($coachProfileId): void {
                            $sessionQuery
                                ->where('coach_profile_id', $coachProfileId)
                                ->orWhereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                                ->orWhereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
                        });
                    }

                    return $query
                        ->where('status', TrainingSession::STATUS_SCHEDULED)
                        ->orderByDesc('session_date')
                        ->get()
                        ->mapWithKeys(fn (TrainingSession $session): array => [$session->id => static::sessionLabel($session)])
                        ->all();
                })
                ->searchable()
                ->preload()
                ->required(),
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (Get $get): array => Student::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(),
            Select::make('status')->label('Status')->options(static::statusOptions())->required(),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpa',
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('trainingSession.session_date')->label('Sesi')->date()->sortable(),
                TextColumn::make('trainingSession.status')
                    ->label('Status Sesi')
                    ->state(fn (StudentAttendanceEntry $record): string => static::sessionStatusLabel($record->trainingSession))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->color(fn (StudentAttendanceEntry $record): string => static::sessionStatusColor($record->trainingSession)),
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('source')->label('Sumber')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::source($state))->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('checked_at')->label('Dicatat')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(static::statusOptions()),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->poll('10s');
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        if (! $user instanceof User || $user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission('student_attendance.view'))) {
            return $query->whereKey('__no_attendance_access__');
        }

        if (static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->whereHas('trainingSession', function (Builder $sessionQuery) use ($coachProfileId): void {
                $sessionQuery->where(function (Builder $scopeQuery) use ($coachProfileId): void {
                    $scopeQuery
                        ->where('coach_profile_id', $coachProfileId)
                        ->orWhereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                        ->orWhereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
                });
            });
        }

        return $query
            ->with(['trainingSession', 'student'])
            ->orderByDesc(
                TrainingSession::select('session_date')
                    ->whereColumn('training_sessions.id', 'student_attendance_entries.training_session_id'),
            )
            ->orderByDesc('student_attendance_entries.checked_at')
            ->orderByDesc('student_attendance_entries.created_at');
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range tanggal')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data))
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data));
    }

    /** @param array<string, mixed>|string|null $dateFrom */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        return $query->when(
            filled($dateFrom) || filled($dateUntil),
            function (Builder $attendanceQuery) use ($dateFrom, $dateUntil): void {
                $attendanceQuery->whereHas('trainingSession', function (Builder $sessionQuery) use ($dateFrom, $dateUntil): void {
                    $sessionQuery
                        ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('session_date', '>=', $dateFrom))
                        ->when(filled($dateUntil), fn (Builder $query): Builder => $query->whereDate('session_date', '<=', $dateUntil));
                });
            },
        );
    }

    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return $query->when(filled($status), fn (Builder $statusQuery): Builder => $statusQuery->where('status', $status));
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    private static function sessionLabel(TrainingSession $session): string
    {
        return sprintf('%s %s-%s', $session->session_date?->format('d/m/Y'), $session->start_time, $session->end_time);
    }

    private static function sessionStatusLabel(?TrainingSession $session): string
    {
        if (! $session instanceof TrainingSession) {
            return 'Sesi tidak ditemukan';
        }

        if ($session->attendance_closed_at !== null) {
            return 'Absensi ditutup';
        }

        return match ($session->status) {
            TrainingSession::STATUS_COMPLETED => 'Selesai',
            TrainingSession::STATUS_CANCELLED => 'Dibatalkan',
            default => 'Terjadwal',
        };
    }

    private static function sessionStatusColor(?TrainingSession $session): string
    {
        if (! $session instanceof TrainingSession) {
            return 'gray';
        }

        if ($session->attendance_closed_at !== null) {
            return 'warning';
        }

        return match ($session->status) {
            TrainingSession::STATUS_COMPLETED => 'success',
            TrainingSession::STATUS_CANCELLED => 'danger',
            default => 'info',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageStudentAttendances::route('/'),
        ];
    }
}
