<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchEventType;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Services\MatchEventService;
use App\Support\MatchClock;
use App\Support\MatchResultFormSupport;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class MatchEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Kronologi Pertandingan';

    public function isReadOnly(): bool
    {
        return ! $this->canManageEvents();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['entry.tenant', 'entry.tournamentTeam', 'primaryRoster.student', 'secondaryRoster.student'])
                ->orderBy('minute')
                ->orderByRaw('CASE WHEN stoppage_minute IS NULL THEN 0 ELSE 1 END')
                ->orderBy('stoppage_minute')
                ->orderBy('sequence_number'))
            ->columns([
                TextColumn::make('time_display')->label('Menit')->state(fn (MatchEvent $record): string => $record->minute
                    . ($record->stoppage_minute !== null ? '+' . $record->stoppage_minute : '') . '′'),
                TextColumn::make('type')->label('Peristiwa')->badge(),
                TextColumn::make('entry.participant_label')->label('Tim - SSB')->state(fn (MatchEvent $record): string => $record->entry->participantLabel())->wrap(),
                TextColumn::make('players')->label('Pemain')->state(fn (MatchEvent $record): string => self::playerLabel($record))->wrap(),
                TextColumn::make('notes')->label('Catatan')->placeholder('—')->wrap()->limit(120),
            ])
            ->headerActions([
                Action::make('recordEvent')
                    ->label('Catat peristiwa')
                    ->schema($this->eventSchema())
                    ->visible(fn (): bool => $this->canManageEvents())
                    ->action(function (array $data, MatchEventService $service): void {
                        $this->saveEvents(
                            fn (): MatchEvent => $service->create($this->ownerMatch(), self::eventPayload($data), $this->ltsActor()),
                            'Peristiwa dicatat',
                            'Peristiwa belum bisa dicatat',
                        );
                    }),
            ])
            ->recordActions([
                Action::make('editEvent')
                    ->label('Koreksi')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('primary')
                    ->iconButton()
                    ->tooltip('Koreksi peristiwa')
                    ->schema($this->eventSchema())
                    ->fillForm(fn (MatchEvent $record): array => [
                        'type' => $record->type->value,
                        'competition_entry_id' => $record->competition_entry_id,
                        'primary_competition_roster_id' => $record->primary_competition_roster_id,
                        'secondary_competition_roster_id' => $record->secondary_competition_roster_id,
                        'minute' => $record->minute,
                        'stoppage_minute' => $record->stoppage_minute,
                        'notes' => $record->notes,
                    ])
                    ->visible(fn (): bool => $this->canManageEvents())
                    ->action(function (MatchEvent $record, array $data, MatchEventService $service): void {
                        $this->saveEvents(
                            fn (): MatchEvent => $service->update($record, self::eventPayload($data), $this->ltsActor()),
                            'Peristiwa diperbarui',
                            'Peristiwa belum bisa diperbarui',
                        );
                    }),
                Action::make('deleteEvent')
                    ->label('Hapus peristiwa')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Hapus peristiwa')
                    ->requiresConfirmation()
                    ->modalDescription('Kronologi akan dihitung ulang. Penghapusan ditolak bila membuat peristiwa berikutnya tidak valid.')
                    ->visible(fn (): bool => $this->canManageEvents())
                    ->action(function (MatchEvent $record, MatchEventService $service): void {
                        $this->saveEvents(
                            fn () => $service->delete($record, $this->ltsActor()),
                            'Peristiwa dihapus',
                            'Peristiwa belum bisa dihapus',
                        );
                    }),
            ])
            ->emptyStateHeading('Belum ada peristiwa pertandingan')
            ->emptyStateDescription('Gol, kartu, dan pergantian pemain akan muncul di sini selama pertandingan berlangsung.');
    }

    private function saveEvents(Closure $save, string $successTitle, string $failureTitle): void
    {
        try {
            $save();
        } catch (ValidationException $exception) {
            MatchResultFormSupport::throwWithNotification($exception, $failureTitle);
        }

        Notification::make()->success()->title($successTitle)->send();
    }

    /** @return array<Select|TextInput|Textarea> */
    private function eventSchema(): array
    {
        return [
            Select::make('type')->label('Jenis peristiwa')->options(MatchEventType::class)->required()->live()
                ->afterStateUpdated(fn (Set $set): array => [
                    $set('primary_competition_roster_id', null),
                    $set('secondary_competition_roster_id', null),
                ]),
            Select::make('competition_entry_id')->label('Tim penerima / tim peristiwa')
                ->options(fn (): array => $this->participantOptions())->required()->live()
                ->afterStateUpdated(fn (Set $set): array => [
                    $set('primary_competition_roster_id', null),
                    $set('secondary_competition_roster_id', null),
                ]),
            Select::make('primary_competition_roster_id')
                ->label(fn (Get $get): string => $get('type') === MatchEventType::OwnGoal->value ? 'Pemain yang mencetak gol bunuh diri' : ($get('type') === MatchEventType::Substitution->value ? 'Pemain keluar' : 'Pemain'))
                ->searchable()->required()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => $this->rosterOptions($search, $get('type'), $get('competition_entry_id'), false))
                ->getOptionLabelUsing(fn (?string $value, Get $get): ?string => $value ? $this->rosterOptionLabel($value, $get('type'), $get('competition_entry_id'), false) : null)
                ->visible(fn (Get $get): bool => filled($get('type')) && filled($get('competition_entry_id'))),
            Select::make('secondary_competition_roster_id')
                ->label('Pemain masuk')
                ->searchable()->required()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => $this->rosterOptions($search, $get('type'), $get('competition_entry_id'), true))
                ->getOptionLabelUsing(fn (?string $value, Get $get): ?string => $value ? $this->rosterOptionLabel($value, $get('type'), $get('competition_entry_id'), true) : null)
                ->visible(fn (Get $get): bool => $get('type') === MatchEventType::Substitution->value && filled($get('competition_entry_id'))),
            TextInput::make('minute')->label('Menit')->numeric()->integer()->minValue(1)->maxValue(120)->required()->live(onBlur: true)
                ->helperText('1–90 waktu normal, 91–120 extra time.')
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if (! is_numeric($state) || MatchClock::stoppageLimit((int) $state) === null) {
                        $set('stoppage_minute', null);
                    }
                })
                ->validationMessages(['min' => 'Menit kejadian minimal 1.', 'max' => 'Menit kejadian maksimal :max.']),
            TextInput::make('stoppage_minute')->label('Tambahan waktu (+ menit)')->numeric()->integer()->minValue(1)
                ->maxValue(fn (Get $get): int => MatchClock::stoppageLimit((int) $get('minute')) ?? MatchClock::REGULAR_STOPPAGE_LIMIT)
                ->helperText(fn (Get $get): string => 'Opsional, contoh 45+2 diisi 2. Maksimal ' . (MatchClock::stoppageLimit((int) $get('minute')) ?? MatchClock::REGULAR_STOPPAGE_LIMIT) . ' menit.')
                ->visible(fn (Get $get): bool => is_numeric($get('minute')) && MatchClock::stoppageLimit((int) $get('minute')) !== null)
                ->nullable(),
            Textarea::make('notes')->label('Catatan (opsional)')->rows(2)->maxLength(5000)->columnSpanFull(),
        ];
    }

    /** @return array<string, string> */
    private function participantOptions(): array
    {
        return CompetitionEntry::query()
            ->whereIn('id', $this->participantIds())
            ->with(['tenant', 'tournamentTeam'])
            ->orderBy('display_name')
            ->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [$entry->getKey() => $entry->participantLabel()])
            ->all();
    }

    /** @return array<string, string> */
    private function rosterOptions(string $search, mixed $type, mixed $entryId, bool $secondary): array
    {
        $entryIds = $this->actorEntryIds($type, $entryId);
        if ($entryIds === []) {
            return [];
        }

        return $this->eventRosterQuery($type, $secondary)
            ->whereIn('competition_entry_id', $entryIds)
            ->where(fn (Builder $query): Builder => $query
                ->whereHas('student', fn (Builder $studentQuery): Builder => $studentQuery->whereLike('name', '%' . addcslashes($search, '%_\\') . '%')))
            ->orderBy('competition_entry_id')->orderBy('jersey_number')->limit(50)->get()
            ->mapWithKeys(fn (CompetitionRoster $roster): array => [$roster->getKey() => $this->formatRoster($roster)])->all();
    }

    private function rosterOptionLabel(string $rosterId, mixed $type, mixed $entryId, bool $secondary): ?string
    {
        $roster = $this->eventRosterQuery($type, $secondary)
            ->whereIn('competition_entry_id', $this->actorEntryIds($type, $entryId))
            ->whereKey($rosterId)->first();

        return $roster ? $this->formatRoster($roster) : null;
    }

    /**
     * Pemain diambil dari roster terverifikasi; susunan hanya diwajibkan untuk pergantian pemain.
     *
     * @return Builder<CompetitionRoster>
     */
    private function eventRosterQuery(mixed $type, bool $secondary): Builder
    {
        $matchId = $this->ownerMatch()->getKey();

        return CompetitionRoster::query()
            ->verified()
            ->when(
                $type === MatchEventType::Substitution->value || $secondary,
                fn (Builder $query): Builder => $query->whereHas('matchLineups', fn (Builder $lineupQuery): Builder => $lineupQuery->where('competition_match_id', $matchId)),
            )
            ->with([
                'student',
                'entry',
                'matchLineups' => fn ($lineupQuery) => $lineupQuery->where('competition_match_id', $matchId),
            ]);
    }

    /** @return list<string> */
    private function actorEntryIds(mixed $type, mixed $entryId): array
    {
        if (! is_string($entryId) || ! in_array($entryId, $this->participantIds(), true)) {
            return [];
        }

        if ($type === MatchEventType::OwnGoal->value) {
            return [$entryId === (string) $this->ownerMatch()->home_entry_id
                ? (string) $this->ownerMatch()->away_entry_id : (string) $this->ownerMatch()->home_entry_id];
        }

        return [$entryId];
    }

    /** @return list<string> */
    private function participantIds(): array
    {
        return array_values(array_filter([(string) $this->ownerMatch()->home_entry_id, (string) $this->ownerMatch()->away_entry_id]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, competition_entry_id: string, primary_competition_roster_id: string|null, secondary_competition_roster_id: string|null, minute: int|string, stoppage_minute: int|string|null, notes: string|null}
     */
    private static function eventPayload(array $data): array
    {
        $type = $data['type'] ?? null;
        $type = $type instanceof BackedEnum ? $type->value : $type;
        $entryId = $data['competition_entry_id'] ?? null;
        $minute = $data['minute'] ?? null;
        $primaryId = $data['primary_competition_roster_id'] ?? null;
        $secondaryId = $data['secondary_competition_roster_id'] ?? null;
        $stoppageMinute = $data['stoppage_minute'] ?? null;
        $notes = $data['notes'] ?? null;

        if (! is_string($type) || ! is_string($entryId) || (! is_int($minute) && ! is_string($minute))
            || ($primaryId !== null && ! is_string($primaryId))
            || ($secondaryId !== null && ! is_string($secondaryId))
            || ($stoppageMinute !== null && ! is_int($stoppageMinute) && ! is_string($stoppageMinute))
            || ($notes !== null && ! is_string($notes))) {
            throw ValidationException::withMessages(['event' => 'Data peristiwa pertandingan tidak valid.']);
        }

        return [
            'type' => $type,
            'competition_entry_id' => $entryId,
            'primary_competition_roster_id' => $primaryId,
            'secondary_competition_roster_id' => $secondaryId,
            'minute' => $minute,
            'stoppage_minute' => $stoppageMinute,
            'notes' => $notes,
        ];
    }

    private function formatRoster(CompetitionRoster $roster): string
    {
        $lineup = $roster->matchLineups->first();

        return $roster->studentName()
            . ($roster->jersey_number ? ' (#' . $roster->jersey_number . ')' : '')
            . ($lineup !== null ? ' · ' . $lineup->role->getLabel() : '');
    }

    private static function playerLabel(MatchEvent $event): string
    {
        $primary = $event->primaryRoster?->studentName();
        $secondary = $event->secondaryRoster?->studentName();

        if ($secondary !== null) {
            return ($primary ?? '—') . ' → ' . $secondary;
        }

        return $primary ?? '—';
    }

    private function canManageEvents(): bool
    {
        return $this->ownerMatch()->status === CompetitionMatchStatus::Live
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
}
