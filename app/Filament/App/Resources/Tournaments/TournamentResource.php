<?php

namespace App\Filament\App\Resources\Tournaments;

use App\Filament\App\Resources\TenantResource;
use App\Models\Tournament;
use App\Models\User;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TournamentResource extends TenantResource
{
    protected static bool $isDiscovered = false;

    protected static ?string $model = Tournament::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Turnamen';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Turnamen';

    protected static ?string $modelLabel = 'Turnamen';

    protected static ?string $pluralModelLabel = 'Turnamen';

    protected static string $viewPermission = 'tournament.view';

    protected static ?string $createPermission = 'tournament.create';

    protected static ?string $updatePermission = 'tournament.update';

    protected static ?string $deletePermission = 'tournament.delete';

    protected static array $formFields = ['name' => 'text', 'age_class_id' => ['type' => 'relation', 'model' => 'App\Models\AgeClass', 'display' => 'name'], 'location' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'status' => 'text', 'notes' => 'textarea'];

    protected static array $tableFields = ['name' => 'text', 'ageClass.name' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'status' => 'badge'];

    protected static array $mobileHiddenTableFields = ['ageClass.name', 'end_date'];

    protected static array $filters = ['status' => ['draft' => 'Draf', 'planned' => 'Direncanakan', 'ongoing' => 'Berlangsung', 'completed' => 'Selesai']];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\TournamentTeamsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTournaments::route('/'),
            'view' => Pages\ViewTournament::route('/{record}'),
        ];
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

            $query->whereHas('teams.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                ->active()
                ->where('coach_profile_id', $coachProfileId));
        }

        return $query
            ->orderByDesc('tournaments.start_date')
            ->orderByDesc('tournaments.created_at')
            ->orderByDesc('tournaments.id');
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }
}
