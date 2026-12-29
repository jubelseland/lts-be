<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\MatchEventType;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat adu penalti tendangan demi tendangan. Tim penendang bergantian: tendangan ganjil
 * oleh tim yang menendang pertama, tendangan genap oleh lawannya. Skor adu penalti diturunkan dari sini.
 */
class PenaltyShootoutService
{
    /**
     * Mengganti seluruh tendangan adu penalti pertandingan dengan daftar baru.
     *
     * @param  list<array{competition_roster_id: string|null, is_scored: bool}>  $kicks
     * @return array{home: int, away: int}
     */
    public function record(CompetitionMatch $match, string $firstEntryId, array $kicks, LtsUser $actor): array
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $firstEntryId, $kicks, $actor): array {
            $locked = $this->lockAwaitingMatch($match);
            $homeId = (string) $locked->home_entry_id;
            $awayId = (string) $locked->away_entry_id;

            if (! in_array($firstEntryId, [$homeId, $awayId], true)) {
                throw ValidationException::withMessages(['penalty_first_entry_id' => 'Pilih tim yang menendang pertama.']);
            }

            if ($kicks === []) {
                throw ValidationException::withMessages(['penalty_kicks' => 'Tambahkan tendangan adu penalti satu per satu.']);
            }

            $secondEntryId = $firstEntryId === $homeId ? $awayId : $homeId;
            $sentOff = $this->sentOffRosterIds($locked);
            $rows = [];
            $score = [$homeId => 0, $awayId => 0];

            foreach ($kicks as $index => $kick) {
                $number = $index + 1;
                $entryId = $index % 2 === 0 ? $firstEntryId : $secondEntryId;
                $roster = $this->kicker($locked, $entryId, $kick['competition_roster_id'] ?? null, $number, $sentOff);
                $isScored = (bool) $kick['is_scored'];
                $score[$entryId] += $isScored ? 1 : 0;
                $rows[] = [
                    'competition_entry_id' => $entryId,
                    'competition_roster_id' => (string) $roster->getKey(),
                    'kick_number' => $number,
                    'is_scored' => $isScored,
                    'created_by_lts_user_id' => $actor->getKey(),
                ];
            }

            if ($score[$homeId] === $score[$awayId]) {
                throw ValidationException::withMessages(['penalty_kicks' => "Skor adu penalti masih seri {$score[$homeId]} – {$score[$awayId]}. Tambahkan tendangan sampai ada pemenang."]);
            }

            $locked->penaltyKicks()->delete();

            foreach ($rows as $row) {
                $locked->penaltyKicks()->create($row);
            }

            return ['home' => $score[$homeId], 'away' => $score[$awayId]];
        });
    }

    public function clear(CompetitionMatch $match, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($match): void {
            $this->lockAwaitingMatch($match)->penaltyKicks()->delete();
        });
    }

    /** @param array<string, true> $sentOff */
    private function kicker(CompetitionMatch $match, string $entryId, mixed $rosterId, int $number, array $sentOff): CompetitionRoster
    {
        if (! is_string($rosterId) || $rosterId === '') {
            throw ValidationException::withMessages(['penalty_kicks' => "Pilih penendang pada tendangan ke-{$number}."]);
        }

        $roster = CompetitionRoster::query()->whereKey($rosterId)->first();

        if ($roster === null || $roster->status !== CompetitionRosterStatus::Verified || (string) $roster->competition_entry_id !== $entryId) {
            throw ValidationException::withMessages(['penalty_kicks' => "Penendang pada tendangan ke-{$number} harus pemain dari tim yang mendapat giliran."]);
        }

        if (isset($sentOff[(string) $roster->getKey()])) {
            throw ValidationException::withMessages(['penalty_kicks' => "Penendang pada tendangan ke-{$number} sudah dikeluarkan (kartu merah)."]);
        }

        $teamHasLineup = $match->lineups()->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $entryId))->exists();

        if ($teamHasLineup && ! $match->lineups()->where('competition_roster_id', $roster->getKey())->exists()) {
            throw ValidationException::withMessages(['penalty_kicks' => "Penendang pada tendangan ke-{$number} tidak ada di susunan pemain."]);
        }

        return $roster;
    }

    /** @return array<string, true> */
    private function sentOffRosterIds(CompetitionMatch $match): array
    {
        $rosterIds = $match->events()
            ->whereIn('type', [MatchEventType::RedCard->value, MatchEventType::SecondYellowRed->value])
            ->whereNotNull('primary_competition_roster_id')
            ->pluck('primary_competition_roster_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        return array_fill_keys($rosterIds, true);
    }

    private function lockAwaitingMatch(CompetitionMatch $match): CompetitionMatch
    {
        $locked = CompetitionMatch::query()->lockForUpdate()->whereKey($match->getKey())->firstOrFail();

        if ($locked->status !== CompetitionMatchStatus::AwaitingResult) {
            throw ValidationException::withMessages(['penalty_kicks' => 'Adu penalti hanya dapat dicatat saat pertandingan menunggu hasil.']);
        }

        return $locked;
    }

    private function authorize(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('results.manage')) {
            abort(403);
        }
    }
}
