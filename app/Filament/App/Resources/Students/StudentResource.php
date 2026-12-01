<?php

namespace App\Filament\App\Resources\Students;

use App\Filament\App\Resources\Students\Pages\CreateStudent;
use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Filament\App\Resources\Students\Tables\StudentsTable;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Widgets\StudentSummaryStats;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentAge;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * @extends \Filament\Resources\Resource<Student>
 */
class StudentResource extends TenantResource
{
    protected static ?string $model = Student::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Data Siswa';

    protected static ?string $modelLabel = 'siswa';

    protected static ?string $pluralModelLabel = 'siswa';

    protected static string $viewPermission = 'student.view';

    protected static ?string $createPermission = 'student.create';

    protected static ?string $updatePermission = 'student.update';

    protected static ?string $deletePermission = 'student.update';

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Tanggal bergabung')
            ->schema([
                DatePicker::make('from')
                    ->label('Dari tanggal')
                    ->native(false),
                DatePicker::make('until')
                    ->label('Sampai tanggal')
                    ->native(false)
                    ->afterOrEqual('from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(function (array $data): array {
                $from = $data['from'] ?? null;
                $until = $data['until'] ?? null;
                $formatDate = fn (mixed $date): string => filled($date)
                    ? Carbon::parse((string) $date)->format('d/m/Y')
                    : '—';

                if (blank($from) && blank($until)) {
                    return [];
                }

                return ['Periode: ' . $formatDate($from) . ' s.d. ' . $formatDate($until)];
            });
    }

    /** @param array<string, mixed> $data */
    public static function applyDateRangeFilter(Builder $query, array $data): Builder
    {
        $from = $data['from'] ?? null;
        $until = $data['until'] ?? null;

        return $query
            ->when(filled($from), fn (Builder $query): Builder => $query->where('join_date', '>=', $from))
            ->when(filled($until), fn (Builder $query): Builder => $query->where('join_date', '<=', $until));
    }

    /** @return array<string, string> */
    public static function ageGroupOptions(): array
    {
        $ages = static::getEloquentQuery()
            ->reorder()
            ->select('students.birth_date')
            ->whereNotNull('students.birth_date')
            ->distinct()
            ->pluck('students.birth_date')
            ->map(fn (mixed $birthDate): ?int => StudentAge::fromBirthDate(Carbon::parse($birthDate)))
            ->filter(fn (?int $age): bool => $age !== null && $age >= 0)
            ->unique()
            ->sort()
            ->mapWithKeys(fn (int $age): array => [(string) $age => "Usia {$age} tahun"])
            ->all();

        return $ages + ['unknown' => 'Usia belum diisi'];
    }

    public static function applyAgeGroupFilter(Builder $query, ?string $ageGroup): Builder
    {
        if (blank($ageGroup)) {
            return $query;
        }

        if ($ageGroup === 'unknown') {
            return $query->whereNull('students.birth_date');
        }

        if (! ctype_digit($ageGroup)) {
            return $query->whereRaw('1 = 0');
        }

        $birthDateRange = StudentAge::birthDateRangeForAge((int) $ageGroup);

        return $query->whereBetween('students.birth_date', [$birthDateRange['from'], $birthDateRange['to']]);
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            return [];
        }

        $query = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereHas('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery->active())
            ->with('ageClass:id,name')
            ->orderBy('name');

        if (static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return [];
            }

            $query->whereHas('coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                ->active()
                ->where('coach_profile_id', $coachProfileId));
        }

        return $query
            ->get(['id', 'name', 'age_class_id'])
            ->mapWithKeys(fn (Squad $squad): array => [
                (string) $squad->getKey() => $squad->name . ($squad->ageClass?->name ? ' — ' . $squad->ageClass->name : ''),
            ])
            ->all();
    }

    /** @param Builder<Student> $query */
    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        return $query->when(filled($squadId), fn (Builder $studentQuery): Builder => $studentQuery->whereHas(
            'squadMemberships',
            fn (Builder $membershipQuery): Builder => $membershipQuery->active()->where('squad_id', $squadId),
        ));
    }

    public static function getNavigationBadge(): ?string
    {
        $studentsRequiringAttention = static::getEloquentQuery()
            ->reorder()
            ->where(function (Builder $query): void {
                $query
                    ->where('registration_status', '!=', 'accepted')
                    ->orWhere('player_status', '!=', 'active');
            })
            ->count();

        return $studentsRequiringAttention > 0 ? (string) $studentsRequiringAttention : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStudents::route('/'),
            'create' => CreateStudent::route('/create'),
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StudentGuardiansRelationManager::class,
            RelationManagers\StudentDocumentsRelationManager::class,
            RelationManagers\StudentScholarshipsRelationManager::class,
        ];
    }

    /** @return array<class-string> */
    public static function getWidgets(): array
    {
        return [StudentSummaryStats::class];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        if (! $user instanceof User || $user->tenant_id === null) {
            return $query->whereKey('__no_tenant__');
        }

        $query->where('tenant_id', $user->tenant_id);

        if (static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->whereHas('squadMemberships', function (Builder $membershipQuery) use ($coachProfileId): void {
                $membershipQuery
                    ->where('status', 'active')
                    ->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                        ->active()
                        ->where('coach_profile_id', $coachProfileId));
            })->withExists([
                'squadMemberships as coach_accessible' => function (Builder $membershipQuery) use ($coachProfileId): void {
                    $membershipQuery
                        ->where('status', 'active')
                        ->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                            ->active()
                            ->where('coach_profile_id', $coachProfileId));
                },
            ]);
        }

        return $query
            ->with([
                'user:id,tenant_id,username',
                'requestedSquad:id,name',
                'squadMemberships' => fn (HasMany $membershipQuery): HasMany => $membershipQuery
                    ->active()
                    ->with('squad:id,name,age_class_id'),
                'squadMemberships.squad.ageClass:id,name',
            ])
            ->withCount([
                'squadMemberships',
                'attendanceEntries',
                'leaveRequests',
                'reports',
                'achievements',
                'financeBills',
                'feeOverrides',
                'scholarships',
                'injuries',
                'tournamentRosters',
            ])
            ->orderByDesc('students.created_at')
            ->orderByDesc('students.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || (string) $record->getAttribute('tenant_id') !== (string) $user->tenant_id) {
            return false;
        }

        if (! static::isCoachScoped($user)) {
            return true;
        }

        if (array_key_exists('coach_accessible', $record->getAttributes())) {
            return (bool) $record->getAttribute('coach_accessible');
        }

        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Student
            && static::canManageDelete($record)
            && ! $record->hasRelatedRecords()
            && ! static::isCurrentUserStudent($record);
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof Student && parent::canDelete($record);
    }

    private static function isCurrentUserStudent(Student $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $record->user_id !== null
            && (string) $record->user_id === (string) $user->getKey();
    }
}
