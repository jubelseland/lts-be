<?php

namespace App\Filament\App\Resources\CoachAttendances;

use App\Filament\App\Resources\TenantResource;
use App\Models\CoachAttendanceEntry;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\ImageStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CoachAttendanceResource extends TenantResource
{
    protected static ?string $model = CoachAttendanceEntry::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Personel';

    protected static ?string $navigationLabel = 'Absensi Coach';

    protected static ?string $modelLabel = 'Absensi Coach';

    protected static ?string $pluralModelLabel = 'Absensi Coach';

    protected static string $viewPermission = 'coach_attendance.view';

    protected static ?string $updatePermission = 'coach_attendance.override';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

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
        return ['present' => 'Hadir', 'absent' => 'Tidak hadir', 'late' => 'Terlambat'];
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'present' => 'success',
            'late' => 'warning',
            'absent' => 'danger',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('trainingSession.session_date')->label('Tanggal')->date()->sortable(),
                TextColumn::make('coachProfile.employee.full_name')->label('Pelatih')->searchable()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => static::statusOptions()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
                TextColumn::make('check_in_at')->label('Check-in')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_out_at')->label('Check-out')->dateTime()->timezone(fn (): string => static::tenantTimezone())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('check_in_distance_meters')->label('Jarak masuk (m)')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('session_date')
                    ->form([DatePicker::make('date')->label('Tanggal')])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['date'] ?? null),
                        fn (Builder $dateQuery): Builder => $dateQuery->whereHas('trainingSession', fn (Builder $sessionQuery): Builder => $sessionQuery->whereDate('session_date', $data['date'])),
                    )),
            ])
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
                    ->fillForm(fn (CoachAttendanceEntry $record): array => $record->only(['status', 'notes']))
                    ->visible(fn (CoachAttendanceEntry $record): bool => static::canEdit($record))
                    ->action(function (CoachAttendanceEntry $record, array $data): void {
                        abort_unless(static::canEdit($record), 403);

                        $record->update($data);
                        Notification::make()->success()->title('Absensi coach dikoreksi')->send();
                    }),
                Action::make('viewSelfie')
                    ->label('Lihat selfie masuk')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat selfie masuk')
                    ->url(fn (CoachAttendanceEntry $record): ?string => ImageStorage::temporaryUrl($record->check_in_selfie_path))
                    ->openUrlInNewTab()
                    ->visible(fn (CoachAttendanceEntry $record): bool => static::canView($record) && filled($record->check_in_selfie_path)),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        if (! $user instanceof User || $user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission('coach_attendance.view'))) {
            return $query->whereKey('__no_attendance_access__');
        }

        if (static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->where(function (Builder $attendanceQuery) use ($coachProfileId): void {
                $attendanceQuery->where('coach_profile_id', $coachProfileId)
                    ->orWhereHas('trainingSession.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                    ->orWhereHas('trainingSession.tournamentTeam.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query
            ->with(['trainingSession', 'coachProfile.employee'])
            ->orderByDesc(
                TrainingSession::select('session_date')
                    ->whereColumn('training_sessions.id', 'coach_attendance_entries.training_session_id'),
            )
            ->orderByDesc('coach_attendance_entries.check_in_at')
            ->orderByDesc('coach_attendance_entries.created_at');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCoachAttendances::route('/'),
        ];
    }
}
