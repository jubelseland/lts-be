<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\MatchEventType;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchEvent;
use App\Support\MatchClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatchEventService
{
    public function __construct(private readonly MatchPlayerStateService $playerState) {}

    /** @param array{type: string, competition_entry_id: string, primary_competition_roster_id: string|null, secondary_competition_roster_id: string|null, minute: int|string, stoppage_minute: int|string|null, notes: string|null} $attributes */
    public function create(CompetitionMatch $match, array $attributes, LtsUser $actor): MatchEvent
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $attributes, $actor): MatchEvent {
            $lockedMatch = $this->lockLiveMatch($match);
            $normalized = $this->normalizePayload($lockedMatch, $attributes);
            $sequence = ((int) $lockedMatch->events()->max('sequence_number')) + 1;

            $event = new MatchEvent($normalized);
            $event->forceFill([
                'competition_match_id' => $lockedMatch->getKey(),
                'sequence_number' => $sequence,
                'created_by_lts_user_id' => $actor->getKey(),
            ]);
            $event->authorizeMutation();
            $event->save();

            $this->playerState->forMatch($lockedMatch);

            return $event->refresh()->load(['entry.tournamentTeam', 'primaryRoster.student', 'secondaryRoster.student', 'createdBy']);
        });
    }

    /**
     * Mencatat kejadian (gol, kartu, pergantian pemain) yang belum tercatat saat pencatat hasil
     * mengisi hasil akhir (status Menunggu Hasil). Seluruh kronologi divalidasi ulang setelahnya.
     *
     * @param  list<array{type: string, competition_entry_id: string, primary_competition_roster_id: string|null, secondary_competition_roster_id: string|null, minute: int|string, stoppage_minute: int|string|null, notes: string|null}>  $goals
     * @return list<MatchEvent>
     */
    public function createEventsForResult(CompetitionMatch $match, array $goals, LtsUser $actor): array
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $goals, $actor): array {
            $lockedMatch = $this->lockMatchWithStatus(
                $match,
                CompetitionMatchStatus::AwaitingResult,
                'Kejadian hanya dapat ditambahkan saat pertandingan menunggu hasil.',
            );
            $sequence = (int) $lockedMatch->events()->max('sequence_number');
            $created = [];

            foreach ($goals as $goal) {
                $event = new MatchEvent($this->normalizePayload($lockedMatch, $goal));
                $event->forceFill([
                    'competition_match_id' => $lockedMatch->getKey(),
                    'sequence_number' => ++$sequence,
                    'created_by_lts_user_id' => $actor->getKey(),
                ]);
                $event->authorizeResultCorrection();
                $event->save();
                $created[] = $event;
            }

            $this->playerState->forMatch($lockedMatch);

            return $created;
        });
    }

    /** @param array{type?: string, competition_entry_id?: string, primary_competition_roster_id?: string|null, secondary_competition_roster_id?: string|null, minute?: int|string, stoppage_minute?: int|string|null, notes?: string|null} $attributes */
    public function update(MatchEvent $event, array $attributes, LtsUser $actor): MatchEvent
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($event, $attributes): MatchEvent {
            $lockedMatch = $this->lockLiveMatch($event->match()->firstOrFail());
            $lockedEvent = MatchEvent::query()->lockForUpdate()
                ->where('competition_match_id', $lockedMatch->getKey())
                ->whereKey($event->getKey())
                ->firstOrFail();
            $normalized = $this->normalizePayload($lockedMatch, array_merge($lockedEvent->only([
                'type', 'competition_entry_id', 'primary_competition_roster_id', 'secondary_competition_roster_id',
                'minute', 'stoppage_minute', 'notes',
            ]), $attributes));

            $lockedEvent->fill($normalized);
            $lockedEvent->authorizeMutation();
            $lockedEvent->save();

            $this->playerState->forMatch($lockedMatch);

            return $lockedEvent->refresh()->load(['entry.tournamentTeam', 'primaryRoster.student', 'secondaryRoster.student', 'createdBy']);
        });
    }

    public function delete(MatchEvent $event, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($event): void {
            $lockedMatch = $this->lockLiveMatch($event->match()->firstOrFail());
            $lockedEvent = MatchEvent::query()->lockForUpdate()
                ->where('competition_match_id', $lockedMatch->getKey())
                ->whereKey($event->getKey())
                ->firstOrFail();
            $lockedEvent->authorizeMutation();
            $lockedEvent->delete();

            $this->playerState->forMatch($lockedMatch);
        });
    }

    /** @param array<string, mixed> $attributes
     * @return array{competition_entry_id: string, type: MatchEventType, primary_competition_roster_id: string|null, secondary_competition_roster_id: string|null, minute: int, stoppage_minute: int|null, notes: string|null}
     */
    private function normalizePayload(CompetitionMatch $match, array $attributes): array
    {
        $typeValue = $attributes['type'] ?? null;
        $type = $typeValue instanceof MatchEventType ? $typeValue : (is_string($typeValue) ? MatchEventType::tryFrom($typeValue) : null);
        if ($type === null) {
            throw ValidationException::withMessages(['type' => 'Jenis peristiwa pertandingan tidak valid.']);
        }

        $entryId = $attributes['competition_entry_id'] ?? null;
        if (! is_string($entryId) || ! in_array($entryId, [(string) $match->home_entry_id, (string) $match->away_entry_id], true)) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Tim peristiwa harus menjadi peserta pertandingan ini.']);
        }

        $minute = $this->requiredNonnegativeInteger($attributes['minute'] ?? null, 'minute');
        $stoppageMinute = $this->nullableNonnegativeInteger($attributes['stoppage_minute'] ?? null, 'stoppage_minute');

        if ($stoppageMinute === 0) {
            $stoppageMinute = null;
        }

        if ($stoppageMinute !== null) {
            $stoppageLimit = MatchClock::stoppageLimit($minute);

            if ($stoppageLimit === null || $stoppageMinute > $stoppageLimit) {
                throw ValidationException::withMessages(['stoppage_minute' => MatchClock::stoppageRuleMessage()]);
            }
        }

        $primaryId = $this->nullableId($attributes['primary_competition_roster_id'] ?? null, 'primary_competition_roster_id');
        $secondaryId = $this->nullableId($attributes['secondary_competition_roster_id'] ?? null, 'secondary_competition_roster_id');
        $notes = $attributes['notes'] ?? null;

        if ($notes !== null && (! is_string($notes) || mb_strlen($notes) > 5000)) {
            throw ValidationException::withMessages(['notes' => 'Catatan maksimal 5.000 karakter.']);
        }

        $primary = $primaryId === null ? null : $this->findVerifiedRoster($primaryId, $match);
        $secondary = $secondaryId === null ? null : $this->findVerifiedRoster($secondaryId, $match);
        $requiresPrimary = $type !== MatchEventType::Substitution;

        if (($requiresPrimary && ($primary === null || $secondary !== null))
            || (! $requiresPrimary && ($primary === null || $secondary === null || $primary->is($secondary)))) {
            throw ValidationException::withMessages(['primary_competition_roster_id' => 'Pemain utama dan pemain kedua tidak sesuai dengan jenis peristiwa.']);
        }

        $lineupRequired = ! in_array($type, [
            MatchEventType::Goal,
            MatchEventType::PenaltyGoal,
            MatchEventType::OwnGoal,
            MatchEventType::YellowCard,
            MatchEventType::RedCard,
        ], true);

        if ($lineupRequired && ! $this->hasLineupPlayer($match, $primary)) {
            throw ValidationException::withMessages(['primary_competition_roster_id' => 'Pemain utama harus tercatat dalam susunan pertandingan.']);
        }
        if ($secondary !== null && ! $this->hasLineupPlayer($match, $secondary)) {
            throw ValidationException::withMessages(['secondary_competition_roster_id' => 'Pemain pengganti harus tercatat dalam susunan pertandingan.']);
        }

        $primaryEntryId = $primary->competition_entry_id;
        $secondaryEntryId = $secondary?->competition_entry_id;
        $validTeam = match ($type) {
            MatchEventType::OwnGoal => $entryId === $this->oppositeEntryId($match, (string) $primaryEntryId),
            MatchEventType::Substitution => $primaryEntryId === $entryId && $secondaryEntryId === $entryId,
            default => $primaryEntryId === $entryId,
        };

        if (! $validTeam) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Tim dan pemain pada peristiwa tidak sesuai.']);
        }

        return [
            'competition_entry_id' => $entryId,
            'type' => $type,
            'primary_competition_roster_id' => (string) $primary->getKey(),
            'secondary_competition_roster_id' => $secondary === null ? null : (string) $secondary->getKey(),
            'minute' => $minute,
            'stoppage_minute' => $stoppageMinute,
            'notes' => $notes,
        ];
    }

    private function findVerifiedRoster(string $rosterId, CompetitionMatch $match): CompetitionRoster
    {
        $roster = CompetitionRoster::query()->lockForUpdate()->whereKey($rosterId)->first();

        if (! $roster || $roster->status !== CompetitionRosterStatus::Verified) {
            throw ValidationException::withMessages(['primary_competition_roster_id' => 'Pemain harus berasal dari roster terverifikasi.']);
        }

        if (! in_array((string) $roster->competition_entry_id, [(string) $match->home_entry_id, (string) $match->away_entry_id], true)) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Pemain bukan anggota peserta pertandingan ini.']);
        }

        return $roster;
    }

    private function hasLineupPlayer(CompetitionMatch $match, CompetitionRoster $roster): bool
    {
        return $match->lineups()->where('competition_roster_id', $roster->getKey())->exists();
    }

    private function oppositeEntryId(CompetitionMatch $match, string $actorEntryId): string
    {
        if ($actorEntryId === (string) $match->home_entry_id) {
            return (string) $match->away_entry_id;
        }
        if ($actorEntryId === (string) $match->away_entry_id) {
            return (string) $match->home_entry_id;
        }

        throw ValidationException::withMessages(['primary_competition_roster_id' => 'Pemain bukan anggota peserta pertandingan ini.']);
    }

    private function requiredNonnegativeInteger(mixed $value, string $field): int
    {
        if ((! is_int($value) && (! is_string($value) || $value === '' || ! ctype_digit($value)))
            || (is_int($value) && $value < 0)) {
            throw ValidationException::withMessages([$field => 'Nilai waktu harus berupa bilangan bulat nol atau lebih.']);
        }

        return (int) $value;
    }

    private function nullableNonnegativeInteger(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->requiredNonnegativeInteger($value, $field);
    }

    private function nullableId(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Pemain yang dipilih tidak valid.']);
        }

        return $value;
    }

    private function lockLiveMatch(CompetitionMatch $match): CompetitionMatch
    {
        return $this->lockMatchWithStatus($match, CompetitionMatchStatus::Live, 'Peristiwa hanya dapat dicatat saat pertandingan berlangsung.');
    }

    private function lockMatchWithStatus(CompetitionMatch $match, CompetitionMatchStatus $status, string $message): CompetitionMatch
    {
        $locked = CompetitionMatch::query()->lockForUpdate()->whereKey($match->getKey())->firstOrFail();

        if ($locked->status !== $status) {
            throw ValidationException::withMessages(['status' => $message]);
        }

        return $locked;
    }

    private function authorize(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('match-events.manage')) {
            abort(403);
        }
    }
}
