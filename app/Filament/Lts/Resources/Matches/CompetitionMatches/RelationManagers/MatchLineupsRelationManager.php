<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchLineup;
use App\Services\MatchLineupService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MatchLineupsRelationManager extends RelationManager
{
    protected static string $relationship = 'lineups';

    protected static ?string $title = 'Susunan Pemain';

    public function isReadOnly(): bool
    {
        return ! $this->canManageLineups();
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('entry_name')->label('Tim - SSB')->state(fn (MatchLineup $record): string => $record->roster->entry->participantLabel())->wrap(),
                TextColumn::make('roster.student.name')->label('Siswa')->state(fn (MatchLineup $record): string => $record->roster->studentName())->searchable(),
                TextColumn::make('roster.jersey_number')->label('No. punggung')->placeholder('—'),
                TextColumn::make('role')->label('Peran')->badge(),
                IconColumn::make('is_captain')->label('Kapten')->boolean(),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
            ])
            ->headerActions([
                Action::make('addPlayer')
                    ->label('Tambah pemain')
                    ->schema($this->lineupSchema())
                    ->visible(fn (): bool => $this->canManageLineups())
                    ->action(function (array $data, MatchLineupService $service): void {
                        $service->add(
                            $this->ownerMatch(),
                            CompetitionRoster::query()->whereKey($data['competition_roster_id'])->firstOrFail(),
                            $data['role'],
                            self::isCaptain($data['is_captain'] ?? false),
                            (int) $data['sort_order'],
                            $this->ltsActor(),
                        );
                    }),
            ])
            ->recordActions([
                Action::make('editPlayer')
                    ->label('Ubah susunan')
                    ->schema([
                        Select::make('role')->label('Peran')->options(MatchLineupRole::class)->required(),
                        Select::make('is_captain')->label('Kapten')->options([true => 'Ya', false => 'Tidak'])->required(),
                        TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->required(),
                    ])
                    ->fillForm(fn (MatchLineup $record): array => [
                        'role' => $record->role->value,
                        'is_captain' => $record->is_captain,
                        'sort_order' => $record->sort_order,
                    ])
                    ->visible(fn (): bool => $this->canManageLineups())
                    ->action(fn (MatchLineup $record, array $data, MatchLineupService $service) => $service->update(
                        $record,
                        $data['role'],
                        self::isCaptain($data['is_captain']),
                        (int) $data['sort_order'],
                        $this->ltsActor(),
                    )),
                Action::make('removePlayer')
                    ->label('Keluarkan')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => $this->canManageLineups())
                    ->action(fn (MatchLineup $record, MatchLineupService $service) => $service->remove($record, $this->ltsActor())),
            ])
            ->defaultSort('sort_order')
            ->emptyStateHeading('Susunan pemain belum dibuat')
            ->emptyStateDescription('Tambahkan pemain dari roster kompetisi kedua tim sebelum pertandingan dimulai.');
    }

    /** @return array<Select|TextInput> */
    private function lineupSchema(): array
    {
        return [
            Select::make('competition_roster_id')
                ->label('Pemain terverifikasi')
                ->searchable()
                ->required()
                ->getSearchResultsUsing(fn (string $search): array => $this->rosterOptions($search))
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? $this->rosterLabel($value) : null),
            Select::make('role')->label('Peran')->options(MatchLineupRole::class)->required(),
            Select::make('is_captain')->label('Kapten')->options([true => 'Ya', false => 'Tidak'])->default(false)->required(),
            TextInput::make('sort_order')->label('Urutan')->numeric()->integer()->minValue(0)->default(0)->required(),
        ];
    }

    /** @return array<string, string> */
    private function rosterOptions(string $search): array
    {
        return CompetitionRoster::query()
            ->verified()
            ->whereIn('competition_entry_id', $this->participantIds())
            ->whereDoesntHave('matchLineups', fn ($query) => $query->where('competition_match_id', $this->ownerMatch()->getKey()))
            ->where(
                fn (Builder $query): Builder => $query
                    ->whereHas('student', fn (Builder $studentQuery): Builder => $studentQuery->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            )
            ->with(['student', 'entry.tenant', 'entry.tournamentTeam'])
            ->orderBy('competition_entry_id')->orderBy('jersey_number')->limit(50)->get()
            ->mapWithKeys(fn (CompetitionRoster $roster): array => [
                $roster->getKey() => $roster->entry->participantLabel() . ' · ' . $roster->studentName()
                    . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : ''),
            ])->all();
    }

    private function rosterLabel(string $rosterId): ?string
    {
        $roster = CompetitionRoster::query()->verified()->whereIn('competition_entry_id', $this->participantIds())
            ->whereKey($rosterId)->with(['student', 'entry.tenant', 'entry.tournamentTeam'])->first();

        return $roster ? $roster->entry->participantLabel() . ' · ' . $roster->studentName()
            . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : '') : null;
    }

    /** @return list<string> */
    private function participantIds(): array
    {
        return array_values(array_filter([
            $this->ownerMatch()->home_entry_id,
            $this->ownerMatch()->away_entry_id,
        ]));
    }

    private function canManageLineups(): bool
    {
        return $this->ownerMatch()->status === CompetitionMatchStatus::Scheduled
            && auth('lts')->user()?->hasPermission('match-events.manage') === true;
    }

    private function ownerMatch(): CompetitionMatch
    {
        $owner = $this->getOwnerRecord();
        abort_unless($owner instanceof CompetitionMatch, 404);

        return $owner;
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }

    private static function isCaptain(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }
}
