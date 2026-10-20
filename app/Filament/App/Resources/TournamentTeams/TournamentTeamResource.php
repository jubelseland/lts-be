<?php

namespace App\Filament\App\Resources\TournamentTeams;

use App\Filament\App\Resources\TenantResource;
use App\Models\TournamentTeam;
use App\Models\User;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TournamentTeamResource extends TenantResource
{
    protected static ?string $model = TournamentTeam::class;

    protected static bool $isDiscovered = false;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string | UnitEnum | null $navigationGroup = 'Turnamen';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tournament Team';

    protected static ?string $modelLabel = 'Tournament Team';

    protected static ?string $pluralModelLabel = 'Tournament Team';

    protected static string $viewPermission = 'tournament.view';

    protected static ?string $createPermission = 'tournament.team.manage';

    protected static ?string $updatePermission = 'tournament.team.manage';

    protected static ?string $deletePermission = 'tournament.team.manage';

    protected static array $formFields = [
        'tournament_id' => ['type' => 'relation', 'model' => 'App\\Models\\Tournament', 'display' => 'name'],
        'name' => 'text',
        'squad_id' => ['type' => 'relation', 'model' => 'App\\Models\\Squad', 'display' => 'name'],
    ];

    protected static array $tableFields = ['tournament.name' => 'text', 'name' => 'text', 'squad.name' => 'text'];

    protected static array $mobileHiddenTableFields = ['tournament.name', 'squad.name'];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [RelationManagers\TournamentRostersRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['view' => Pages\ViewTournamentTeam::route('/{record}')];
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

        return $query
            ->orderByDesc('tournament_teams.created_at')
            ->orderByDesc('tournament_teams.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }
}
