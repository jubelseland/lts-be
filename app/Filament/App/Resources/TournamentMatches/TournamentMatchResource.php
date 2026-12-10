<?php

namespace App\Filament\App\Resources\TournamentMatches;

use App\Filament\App\Resources\TenantResource;
use App\Models\TournamentMatch;
use App\Models\User;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TournamentMatchResource extends TenantResource
{
    protected static bool $isDiscovered = false;

    protected static ?string $model = TournamentMatch::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Turnamen';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Pertandingan';

    protected static ?string $modelLabel = 'Pertandingan';

    protected static ?string $pluralModelLabel = 'Pertandingan';

    protected static string $viewPermission = 'tournament.match.view';

    protected static ?string $createPermission = 'tournament.match.manage';

    protected static ?string $updatePermission = 'tournament.match.manage';

    protected static array $formFields = ['tournament_id' => ['type' => 'relation', 'model' => 'App\Models\Tournament', 'display' => 'name'], 'tournament_team_id' => ['type' => 'relation', 'model' => 'App\Models\TournamentTeam', 'display' => 'name'], 'opponent' => 'text', 'match_date' => 'date', 'location' => 'text', 'score_for' => 'number', 'score_against' => 'number', 'result' => 'text', 'notes' => 'textarea'];

    protected static array $tableFields = ['tournament.name' => 'text', 'tournamentTeam.name' => 'text', 'opponent' => 'text', 'match_date' => 'date', 'result' => 'badge'];

    protected static array $mobileHiddenTableFields = ['tournament.name', 'tournamentTeam.name'];

    protected static array $filters = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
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

            $query->whereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
        }

        return $query
            ->orderByDesc('tournament_matches.match_date')
            ->orderByDesc('tournament_matches.created_at')
            ->orderByDesc('tournament_matches.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTournamentMatches::route('/'),
        ];
    }
}
