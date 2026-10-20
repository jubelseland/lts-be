<?php

namespace App\Filament\App\Resources\Tournaments\RelationManagers;

use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Models\Squad;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TournamentTeamsRelationManager extends RelationManager
{
    protected static string $relationship = 'teams';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Tournament
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('tournament.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): void {
                $user = auth()->user();

                if ($user instanceof User && $user->hasRole('pelatih') && ! $user->hasRole('admin')) {
                    $coachProfileId = $user->coachProfile?->getKey();
                    $query->whereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
                }

                $query->orderBy('name')->orderBy('id');
            })
            ->columns([
                TextColumn::make('name')->label('Nama tim')->searchable()->sortable(),
                TextColumn::make('squad.name')->label('Tim asal')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('rosters_count')->counts('rosters')->label('Roster'),
            ])
            ->headerActions([
                Action::make('createTeam')
                    ->label('Tambah Team')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $tournament = $this->getOwnerRecord();
                        abort_unless($user instanceof User && $tournament instanceof Tournament, 403);
                        abort_unless((string) $tournament->tenant_id === (string) $user->tenant_id, 404);

                        $squadId = $data['squad_id'] ?? null;
                        if ($squadId !== null && ! Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($squadId)->exists()) {
                            abort(404);
                        }

                        TournamentTeam::query()->create([
                            'tenant_id' => $user->tenant_id,
                            'tournament_id' => $tournament->id,
                            ...$data,
                        ]);
                        Notification::make()->success()->title('Tournament Team ditambahkan')->send();
                    }),
            ])
            ->recordActions([
                Action::make('editTeam')
                    ->label('Edit')
                    ->schema($this->formComponents())
                    ->fillForm(fn (TournamentTeam $record): array => $record->only(['name', 'squad_id']))
                    ->visible(fn (TournamentTeam $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (TournamentTeam $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        abort_unless(static::canManage() && (string) $record->tenant_id === (string) $user->tenant_id, 403);

                        if (isset($data['squad_id']) && ! Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($data['squad_id'])->exists()) {
                            abort(404);
                        }

                        $record->update($data);
                    }),
                DeleteAction::make()->visible(fn (TournamentTeam $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id),
                Action::make('openRoster')
                    ->label('Kelola Roster')
                    ->url(fn (TournamentTeam $record): string => TournamentTeamResource::getUrl('view', ['record' => $record]))
                    ->visible(fn (TournamentTeam $record): bool => (string) $record->tenant_id === (string) auth()->user()?->tenant_id),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            TextInput::make('name')->label('Nama Team')->required()->maxLength(150),
            Select::make('squad_id')
                ->label('Squad asal')
                ->options(fn (): array => Squad::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->nullable(),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('tournament.team.manage'));
    }
}
