<?php

namespace App\Filament\App\Resources\TournamentTeams;

use App\Filament\App\Resources\TenantResource;
use App\Models\Squad;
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
                    Select::make('squad_id')
                        ->label('Kelompok usia asal')
                        ->options(fn (): array => self::squadOptions())
                        ->searchable()
                        ->preload()
                        ->required()
                        ->helperText('Pilih kelompok usia SSB. Siswa pada grup ini yang dapat dimasukkan ke roster tim kompetisi.'),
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable()->wrap(),
                TextColumn::make('squad.name')->label('Kelompok usia asal')->placeholder('Belum dihubungkan')->searchable()->sortable(),
                TextColumn::make('rosters_count')->counts('rosters')->label('Siswa')->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('squad')->withCount('rosters')->orderBy('name'))
            ->recordActions([
                EditAction::make()->visible(fn (TournamentTeam $record): bool => static::canEdit($record)),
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

            $query->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
        }

        return $query->orderBy('tournament_teams.name')->orderBy('tournament_teams.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    /** @return array<string, string> */
    private static function squadOptions(): array
    {
        $tenantId = auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return [];
        }

        return Squad::query()
            ->with('ageClass')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Squad $squad): array => [
                $squad->getKey() => ($squad->ageClass?->name ?? 'Kelompok usia') . ' · ' . $squad->name,
            ])
            ->all();
    }
}
