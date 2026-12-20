<?php

namespace App\Filament\App\Resources\TournamentTeams;

use App\Enums\CompetitionEntryStatus;
use App\Enums\TournamentTeamReadinessState;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Resources\TournamentTeams\RelationManagers\TournamentRostersRelationManager;
use App\Models\AgeClass;
use App\Models\CompetitionEntry;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\TournamentTeamReadiness;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;
use WeakMap;

class TournamentTeamResource extends TenantResource
{
    protected static ?string $model = TournamentTeam::class;

    protected static ?string $slug = 'tim-kompetisi';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Tim Kompetisi';

    protected static ?string $modelLabel = 'tim kompetisi';

    protected static ?string $pluralModelLabel = 'tim kompetisi';

    protected static string $viewPermission = 'tournament.view';

    protected static ?string $createPermission = 'tournament.team.manage';

    protected static ?string $updatePermission = 'tournament.team.manage';

    protected static ?string $deletePermission = 'tournament.team.manage';

    protected static array $formFields = ['name' => 'text'];

    /** @var WeakMap<TournamentTeam, array{state: TournamentTeamReadinessState, players: int, issues: array<string, string>}>|null */
    private static ?WeakMap $readinessCache = null;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas tim kompetisi')
                ->description(fn (?TournamentTeam $record): string => static::isRegistered($record)
                    ? 'Nama dan kelompok usia dikunci karena tim ini sudah didaftarkan ke kompetisi.'
                    : 'Satu tim mewakili satu kelompok usia. Pilih kelompok usia dulu, nama tim akan disarankan otomatis dan boleh Anda ubah.')
                ->columnSpanFull()
                ->schema([
                    Select::make('age_class_id')
                        ->label('Kelompok usia')
                        ->options(fn (?TournamentTeam $record): array => self::ageClassOptions($record?->resolvedAgeClass()?->getKey()))
                        ->formatStateUsing(fn (?string $state, ?TournamentTeam $record): ?string => $state ?? $record?->resolvedAgeClass()?->getKey())
                        ->placeholder('Pilih kelompok usia')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->live()
                        ->disabled(fn (?TournamentTeam $record): bool => static::isRegistered($record))
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            if (blank($state) || filled($get('name'))) {
                                return;
                            }

                            $ageClass = AgeClass::query()
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->find($state);

                            if ($ageClass instanceof AgeClass) {
                                $set('name', self::suggestedTeamName($ageClass));
                            }
                        })
                        ->createOptionForm(fn (): ?array => AgeClassResource::canCreate() ? AgeClassResource::quickCreateFormComponents() : null)
                        ->createOptionUsing(fn (array $data): string => AgeClassResource::createFromQuickForm($data))
                        ->createOptionModalHeading('Tambah kelompok usia')
                        ->helperText(fn (Get $get): string => self::birthYearHint($get('age_class_id'))
                            ?? 'Belum ada kelompok usia yang cocok? Klik tombol + di sebelah kanan untuk menambahkannya.')
                        ->columnSpanFull(),
                    TextInput::make('name')
                        ->label('Nama tim')
                        ->trim()
                        ->placeholder('Contoh: SSB Garuda U-12')
                        ->required()
                        ->maxLength(150)
                        ->disabled(fn (?TournamentTeam $record): bool => static::isRegistered($record))
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages([
                            'unique' => 'Nama tim ini sudah dipakai. Gunakan nama lain, misalnya tambahkan kelompok usia atau nomor urut.',
                        ])
                        ->helperText('Nama ini tampil di pendaftaran kompetisi dan jadwal pertandingan.')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan tim')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    TextEntry::make('name')->label('Nama tim'),
                    TextEntry::make('age_class_summary')
                        ->label('Kelompok usia')
                        ->state(fn (TournamentTeam $record): string => self::ageClassSummary($record))
                        ->helperText(fn (TournamentTeam $record): ?string => self::birthYearHint($record->resolvedAgeClass()?->getKey())),
                    TextEntry::make('readiness_state')
                        ->label('Kesiapan pendaftaran')
                        ->badge()
                        ->state(fn (TournamentTeam $record): TournamentTeamReadinessState => self::readiness($record)['state']),
                    TextEntry::make('players')
                        ->label('Jumlah pemain')
                        ->state(fn (TournamentTeam $record): string => self::readiness($record)['players'] . ' pemain'),
                    TextEntry::make('registrations')
                        ->label('Didaftarkan di')
                        ->state(fn (TournamentTeam $record): array => self::registrationLines($record))
                        ->listWithLineBreaks()
                        ->placeholder('Belum didaftarkan ke kompetisi')
                        ->columnSpan(['default' => 1, 'md' => 2]),
                    TextEntry::make('registered_notice')
                        ->hiddenLabel()
                        ->icon(Heroicon::OutlinedInformationCircle)
                        ->color('warning')
                        ->state('Tim ini sudah didaftarkan ke kompetisi. Mengubah daftar pemain di sini tidak mengubah data pendaftaran yang sudah dikirim ke LTS.')
                        ->visible(fn (TournamentTeam $record): bool => static::isRegistered($record))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTournamentTeams::route('/'),
            'view' => Pages\ViewTournamentTeam::route('/{record}'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            TournamentRostersRelationManager::class,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Alur pendaftaran: 1) Buat tim  →  2) Tambahkan pemain  →  3) Daftarkan di menu Kompetisi Tersedia  →  4) Pantau di Riwayat Pendaftaran.')
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable()->wrap()->weight('medium'),
                TextColumn::make('ageClass.name')
                    ->label('Kelompok usia')
                    ->state(fn (TournamentTeam $record): ?string => $record->resolvedAgeClass()?->name)
                    ->description(fn (TournamentTeam $record): ?string => self::birthYearHint($record->resolvedAgeClass()?->getKey(), short: true))
                    ->placeholder('Belum diatur')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $pattern = '%' . addcslashes($search, '%_') . '%';

                        return $query->where(function (Builder $subQuery) use ($pattern): void {
                            $subQuery
                                ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('name', 'like', $pattern))
                                ->orWhereHas('squad.ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('name', 'like', $pattern));
                        });
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('age_class_id', $direction)),
                TextColumn::make('rosters_count')->counts('rosters')->label('Jumlah pemain')->sortable()->suffix(' pemain'),
                TextColumn::make('readiness')
                    ->label('Kesiapan')
                    ->badge()
                    ->state(fn (TournamentTeam $record): TournamentTeamReadinessState => self::readiness($record)['state'])
                    ->tooltip(fn (TournamentTeam $record): ?string => self::issueSummary($record)),
                TextColumn::make('registrations')
                    ->label('Didaftarkan di')
                    ->state(fn (TournamentTeam $record): array => self::registrationLines($record))
                    ->listWithLineBreaks()
                    ->limitList(2)
                    ->expandableLimitedList()
                    ->placeholder('Belum didaftarkan')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('age_class')
                    ->label('Kelompok usia')
                    ->options(fn (): array => self::ageClassOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where(fn (Builder $ageQuery): Builder => $ageQuery
                            ->where('age_class_id', $data['value'])
                            ->orWhereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('age_class_id', $data['value'])))
                        : $query),
                TernaryFilter::make('registered')
                    ->label('Status pendaftaran')
                    ->placeholder('Semua tim')
                    ->trueLabel('Sudah didaftarkan')
                    ->falseLabel('Belum didaftarkan')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('competitionEntries', fn (Builder $entries): Builder => self::activeEntries($entries)),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('competitionEntries', fn (Builder $entries): Builder => self::activeEntries($entries)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with([
                    'ageClass',
                    'squad.ageClass',
                    'rosters.student',
                    'competitionEntries' => fn ($entries) => self::activeEntries($entries)->with('category.competition'),
                ])
                ->withCount('rosters')
                ->orderBy('name'))
            ->recordUrl(fn (TournamentTeam $record): ?string => static::canView($record) ? static::getUrl('view', ['record' => $record]) : null)
            ->recordActions([
                Action::make('openRoster')
                    ->label('Kelola Pemain')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->button()
                    ->url(fn (TournamentTeam $record): string => static::getUrl('view', ['record' => $record]))
                    ->visible(fn (TournamentTeam $record): bool => static::canView($record)),
                EditAction::make()
                    ->label('Ubah')
                    ->modalHeading('Ubah Tim Kompetisi')
                    ->successNotificationTitle('Tim kompetisi diperbarui')
                    ->mutateDataUsing(function (array $data, TournamentTeam $record): array {
                        if (! $record->competitionEntries()->exists()) {
                            $data['squad_id'] = null;
                        }

                        return $data;
                    })
                    ->visible(fn (TournamentTeam $record): bool => static::canEdit($record)),
                static::deleteAction(),
            ])
            ->emptyStateHeading('Belum ada tim kompetisi')
            ->emptyStateDescription('Klik "Buat Tim Kompetisi" di kanan atas. Satu tim mewakili satu kelompok usia (misalnya U-12). Setelah itu tambahkan pemainnya, lalu daftarkan ke kompetisi.')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup);
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Hapus')
            ->modalHeading(fn (TournamentTeam $record): string => 'Hapus tim ' . $record->name . '?')
            ->modalDescription('Tim dan daftar pemainnya akan dihapus. Data siswa tidak ikut terhapus.')
            ->modalSubmitActionLabel('Ya, hapus tim')
            ->successNotificationTitle('Tim kompetisi dihapus')
            ->using(fn (TournamentTeam $record): bool => DB::transaction(function () use ($record): bool {
                $record->rosters()->delete();

                return (bool) $record->delete();
            }))
            ->visible(fn (TournamentTeam $record): bool => static::canDelete($record) && static::canBeDeleted($record));
    }

    public static function canBeDeleted(TournamentTeam $team): bool
    {
        return ! $team->competitionEntries()->exists()
            && ! $team->matches()->exists()
            && ! $team->scheduleTemplates()->exists()
            && ! $team->trainingSessions()->exists();
    }

    public static function isRegistered(?TournamentTeam $team): bool
    {
        return $team instanceof TournamentTeam && $team->exists && $team->competitionEntries()->exists();
    }

    /**
     * @return array{state: TournamentTeamReadinessState, players: int, issues: array<string, string>}
     */
    public static function readiness(TournamentTeam $team): array
    {
        self::$readinessCache ??= new WeakMap;

        if (! isset(self::$readinessCache[$team])) {
            $user = auth()->user();
            $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);
            self::$readinessCache[$team] = app(TournamentTeamReadiness::class)->summary($team, $today);
        }

        return self::$readinessCache[$team];
    }

    public static function forgetReadiness(TournamentTeam $team): void
    {
        self::$readinessCache?->offsetUnset($team);
        $team->unsetRelations();
    }

    /** @return list<string> */
    public static function registrationLines(TournamentTeam $team): array
    {
        $team->loadMissing(['competitionEntries' => fn ($entries) => self::activeEntries($entries)->with('category.competition')]);

        return $team->competitionEntries
            ->map(fn (CompetitionEntry $entry): string => ($entry->category?->competition?->name ?? 'Kompetisi')
                . ' · ' . ($entry->category?->name ?? 'Kategori')
                . ' (' . $entry->status->getLabel() . ')')
            ->values()
            ->all();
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

            $query->where(function (Builder $coachQuery) use ($coachProfileId): void {
                $coachQuery
                    ->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId))
                    ->orWhereHas('ageClass.squads.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query->orderBy('tournament_teams.name')->orderBy('tournament_teams.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    private static function activeEntries(Relation | Builder $entries): Relation | Builder
    {
        return $entries->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value]);
    }

    private static function suggestedTeamName(AgeClass $ageClass): string
    {
        $user = auth()->user();
        $tenant = $user instanceof User ? $user->tenant : null;
        $academy = filled($tenant?->short_name) ? $tenant->short_name : $tenant?->name;
        $group = filled($ageClass->code) ? $ageClass->code : $ageClass->name;

        return Str::limit(trim(($academy ?? '') . ' ' . $group), 150, '');
    }

    private static function ageClassSummary(TournamentTeam $team): string
    {
        $ageClass = $team->resolvedAgeClass();

        return $ageClass instanceof AgeClass
            ? "{$ageClass->name} ({$ageClass->age} tahun)"
            : 'Belum diatur';
    }

    /**
     * The birth year a player needs for the age class, since eligibility is counted per calendar year.
     */
    public static function eligibleBirthYear(?AgeClass $ageClass): ?int
    {
        if (! $ageClass instanceof AgeClass) {
            return null;
        }

        $user = auth()->user();
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);

        return (int) substr(StudentAge::birthDateRangeForAge($ageClass->age, $today)['from'], 0, 4);
    }

    private static function birthYearHint(mixed $ageClassId, bool $short = false): ?string
    {
        if (blank($ageClassId)) {
            return null;
        }

        $birthYear = self::eligibleBirthYear(AgeClass::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->find($ageClassId));

        if ($birthYear === null) {
            return null;
        }

        return $short
            ? "Pemain lahir {$birthYear}"
            : "Pemain yang bisa masuk: siswa aktif yang lahir tahun {$birthYear} (usia dihitung per tahun kelahiran).";
    }

    private static function issueSummary(TournamentTeam $team): ?string
    {
        $readiness = self::readiness($team);

        if ($readiness['issues'] === []) {
            return match ($readiness['state']) {
                TournamentTeamReadinessState::Ready => 'Semua pemain memenuhi syarat. Tim bisa didaftarkan di menu Kompetisi Tersedia.',
                TournamentTeamReadinessState::Empty => 'Klik "Kelola Pemain" lalu tambahkan pemain.',
                TournamentTeamReadinessState::NoAgeClass => 'Ubah tim ini dan pilih kelompok usianya.',
                default => null,
            };
        }

        $team->loadMissing('rosters.student');

        return $team->rosters
            ->filter(fn (TournamentRoster $roster): bool => isset($readiness['issues'][(string) $roster->getKey()]))
            ->map(fn (TournamentRoster $roster): string => ($roster->student?->name ?? 'Pemain') . ': ' . $readiness['issues'][(string) $roster->getKey()])
            ->take(5)
            ->implode("\n");
    }

    /** @return array<string, string> */
    private static function ageClassOptions(?string $includeAgeClassId = null): array
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return [];
        }

        return AgeClass::query()
            ->where('tenant_id', $tenantId)
            ->where(function (Builder $query) use ($includeAgeClassId): void {
                $query->where('is_active', true);

                if (filled($includeAgeClassId)) {
                    $query->orWhereKey($includeAgeClassId);
                }
            })
            ->orderBy('age')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (AgeClass $ageClass): array => [
                $ageClass->getKey() => "{$ageClass->name} ({$ageClass->age} tahun)",
            ])
            ->all();
    }
}
