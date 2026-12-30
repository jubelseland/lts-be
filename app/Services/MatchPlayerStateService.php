<?php

namespace App\Services;

use App\Enums\CompetitionRosterStatus;
use App\Enums\MatchEventType;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionMatch;
use App\Models\MatchEvent;
use App\Models\MatchLineup;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MatchPlayerStateService
{
    /** @return array<string, array{on_field: bool, off_field: bool, dismissed: bool}> */
    public function forMatch(CompetitionMatch $match): array
    {
        $lineups = $match->lineups()->with('roster')->get()->keyBy('competition_roster_id');
        $states = [];

        foreach ($lineups as $lineup) {
            $states[(string) $lineup->competition_roster_id] = self::initialPlayerState($lineup);
        }

        $events = $match->orderedEvents()->with(['entry', 'primaryRoster', 'secondaryRoster'])->get();
        $this->assertDiscipline($events);

        foreach ($events as $event) {
            $states = $this->applyEvent($match, $event, $lineups, $states);
        }

        return $states;
    }

    /**
     * Aturan kartu berlaku untuk semua pemain, termasuk yang tidak tercatat di susunan pertandingan.
     *
     * @param  Collection<array-key, MatchEvent>  $events
     */
    private function assertDiscipline(Collection $events): void
    {
        $booked = [];
        $sentOff = [];

        foreach ($events as $event) {
            $primaryId = (string) $event->primary_competition_roster_id;
            $secondaryId = (string) $event->secondary_competition_roster_id;

            if (isset($sentOff[$primaryId]) || isset($sentOff[$secondaryId])) {
                $this->invalidTimeline('Pemain yang sudah mendapat kartu merah tidak bisa dicatat lagi setelahnya.');
            }

            if ($event->type === MatchEventType::YellowCard) {
                if (isset($booked[$primaryId])) {
                    $this->invalidTimeline('Pemain ini sudah mendapat kartu kuning. Pilih “Kartu merah (kuning kedua)”.');
                }

                $booked[$primaryId] = true;
            }

            if ($event->type === MatchEventType::SecondYellowRed && ! isset($booked[$primaryId])) {
                $this->invalidTimeline('Kartu kuning kedua hanya untuk pemain yang sudah mendapat kartu kuning. Catat kartu kuning pertamanya lebih dulu.');
            }

            if (in_array($event->type, [MatchEventType::SecondYellowRed, MatchEventType::RedCard], true)) {
                $sentOff[$primaryId] = true;
            }
        }
    }

    /** @return array{on_field: bool, off_field: bool, dismissed: bool} */
    private static function initialPlayerState(MatchLineup $lineup): array
    {
        $isStarter = $lineup->role === MatchLineupRole::Starter;

        return [
            'on_field' => $isStarter,
            'off_field' => ! $isStarter,
            'dismissed' => false,
        ];
    }

    /**
     * @param  Collection<array-key, MatchLineup>  $lineups
     * @param  array<string, array{on_field: bool, off_field: bool, dismissed: bool}>  $states
     * @return array<string, array{on_field: bool, off_field: bool, dismissed: bool}>
     */
    private function applyEvent(CompetitionMatch $match, MatchEvent $event, Collection $lineups, array $states): array
    {
        $type = $event->type;
        $entryId = (string) $event->competition_entry_id;
        $participantIds = [(string) $match->home_entry_id, (string) $match->away_entry_id];

        if (! in_array($entryId, $participantIds, true)) {
            $this->invalidTimeline('Tim pada kejadian ini bukan peserta pertandingan.');
        }

        $primaryId = $event->primary_competition_roster_id === null ? null : (string) $event->primary_competition_roster_id;
        $secondaryId = $event->secondary_competition_roster_id === null ? null : (string) $event->secondary_competition_roster_id;
        $primary = $primaryId === null ? null : $lineups->get($primaryId);
        $secondary = $secondaryId === null ? null : $lineups->get($secondaryId);

        if ($type === MatchEventType::Goal || $type === MatchEventType::PenaltyGoal) {
            $scorer = $event->primaryRoster;

            if ($scorer === null || $scorer->status !== CompetitionRosterStatus::Verified
                || $secondary !== null || ! in_array((string) $scorer->competition_entry_id, $participantIds, true)
                || (string) $scorer->competition_entry_id !== $entryId) {
                $this->invalidTimeline('Goal events require one verified player from a participating team.');
            }

            return $states;
        }

        if ($type === MatchEventType::OwnGoal) {
            $scorer = $event->primaryRoster;

            if ($scorer === null || $scorer->status !== CompetitionRosterStatus::Verified
                || $secondary !== null || ! in_array((string) $scorer->competition_entry_id, $participantIds, true)) {
                $this->invalidTimeline('Own-goal events require one verified player from a participating team.');
            }

            $expectedTeamId = $this->oppositeParticipantId($match, (string) $scorer->competition_entry_id);

            if ($entryId !== $expectedTeamId) {
                $this->invalidTimeline('Tim yang dicatat mencetak gol bunuh diri harus lawan dari tim pemain.');
            }

            return $states;
        }

        if (in_array($type, [MatchEventType::YellowCard, MatchEventType::SecondYellowRed, MatchEventType::RedCard], true)) {
            $cardedRoster = $event->primaryRoster;

            if ($cardedRoster === null || $cardedRoster->status !== CompetitionRosterStatus::Verified
                || $secondary !== null || (string) $cardedRoster->competition_entry_id !== $entryId) {
                $this->invalidTimeline('Kejadian kartu membutuhkan satu pemain terverifikasi dari tim pada kejadian tersebut.');
            }

            if ($primary === null) {
                return $states;
            }

            if (! $this->isEligiblePlayer($primary)) {
                $this->invalidTimeline('Kejadian kartu membutuhkan satu pemain terverifikasi dari tim pada kejadian tersebut.');
            }

            if ($this->isDismissed($states, $primaryId)) {
                $this->invalidTimeline('A dismissed player cannot receive another live event.');
            }

            if (in_array($type, [MatchEventType::SecondYellowRed, MatchEventType::RedCard], true)) {
                $states[$primaryId] = [
                    'on_field' => false,
                    'off_field' => true,
                    'dismissed' => true,
                ];
            }

            return $states;
        }

        if ($primary === null || $secondary === null || $primaryId === $secondaryId
            || ! $this->isEligiblePlayer($primary) || ! $this->isEligiblePlayer($secondary)
            || (string) $primary->roster->competition_entry_id !== $entryId
            || (string) $secondary->roster->competition_entry_id !== $entryId) {
            $this->invalidTimeline('Pergantian pemain membutuhkan dua pemain berbeda dari susunan pemain tim yang sama.');
        }

        if (! $this->isOnField($states, $primaryId) || $this->isDismissed($states, $primaryId)
            || $this->isOnField($states, $secondaryId) || $this->isDismissed($states, $secondaryId)) {
            $this->invalidTimeline('Pemain yang keluar harus sedang berada di lapangan dan pemain yang masuk harus tersedia di luar lapangan.');
        }

        $states[$primaryId] = [
            'on_field' => false,
            'off_field' => true,
            'dismissed' => false,
        ];
        $states[$secondaryId] = [
            'on_field' => true,
            'off_field' => false,
            'dismissed' => false,
        ];

        return $states;
    }

    private function isEligiblePlayer(MatchLineup $lineup): bool
    {
        return $lineup->roster->status === CompetitionRosterStatus::Verified;
    }

    /** @param array<string, array{on_field: bool, off_field: bool, dismissed: bool}> $states */
    private function isOnField(array $states, ?string $rosterId): bool
    {
        return $rosterId !== null && ($states[$rosterId]['on_field'] ?? false);
    }

    /** @param array<string, array{on_field: bool, off_field: bool, dismissed: bool}> $states */
    private function isDismissed(array $states, ?string $rosterId): bool
    {
        return $rosterId !== null && ($states[$rosterId]['dismissed'] ?? false);
    }

    private function oppositeParticipantId(CompetitionMatch $match, string $actorEntryId): string
    {
        if ($actorEntryId === (string) $match->home_entry_id) {
            return (string) $match->away_entry_id;
        }

        if ($actorEntryId === (string) $match->away_entry_id) {
            return (string) $match->home_entry_id;
        }

        $this->invalidTimeline('Pelaku gol bunuh diri harus berasal dari peserta pertandingan.');
    }

    private function invalidTimeline(string $message): never
    {
        throw ValidationException::withMessages(['timeline' => $message]);
    }
}
