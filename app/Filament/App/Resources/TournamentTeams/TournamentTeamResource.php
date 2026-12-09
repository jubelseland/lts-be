<?php

namespace App\Filament\App\Resources\TournamentTeams;

use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Resources\TournamentTeams\RelationManagers\TournamentRostersRelationManager;
use App\Models\AgeClass;
use App\Models\TournamentTeam;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas tim kompetisi')
                ->description('Tim ini dapat dipilih untuk mendaftar ke kompetisi resmi yang dikelola Liga TopSkor.')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama tim')
                        ->required()
                        ->maxLength(150),
                    Select::make('age_class_id')
                        ->label('Kelompok usia')
                        ->options(fn (?TournamentTeam $record): array => self::ageClassOptions($record?->resolvedAgeClass()?->getKey()))
                        ->formatStateUsing(fn (?string $state, ?TournamentTeam $record): ?string => $state ?? $record?->resolvedAgeClass()?->getKey())
                        ->searchable()
                        ->preload()
                        ->required()
                        ->createOptionForm(fn (): ?array => AgeClassResource::canCreate() ? AgeClassResource::quickCreateFormComponents() : null)
                        ->createOptionUsing(fn (array $data): string => AgeClassResource::createFromQuickForm($data))
                        ->createOptionModalHeading('Tambah kelompok usia')
                        ->helperText('Pilih kelompok usia SSB. Siswa aktif dengan usia yang sesuai dapat dimasukkan ke roster tim kompetisi.'),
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
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable()->wrap(),
                TextColumn::make('ageClass.name')
                    ->label('Kelompok usia')
                    ->state(fn (TournamentTeam $record): ?string => $record->resolvedAgeClass()?->name)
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
                TextColumn::make('rosters_count')->counts('rosters')->label('Siswa')->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['ageClass', 'squad.ageClass'])->withCount('rosters')->orderBy('name'))
            ->recordActions([
                EditAction::make()
                    ->mutateDataUsing(function (array $data, TournamentTeam $record): array {
                        if (! $record->competitionEntries()->exists()) {
                            $data['squad_id'] = null;
                        }

                        return $data;
                    })
                    ->visible(fn (TournamentTeam $record): bool => static::canEdit($record)),
                Action::make('openRoster')
                    ->label('Kelola roster')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->url(fn (TournamentTeam $record): string => static::getUrl('view', ['record' => $record]))
                    ->visible(fn (TournamentTeam $record): bool => static::canView($record)),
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
