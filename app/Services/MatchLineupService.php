<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\MatchLineup;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatchLineupService
{
    public function add(
        CompetitionMatch $match,
        CompetitionRoster $roster,
        MatchLineupRole | string $role,
        bool $isCaptain,
        int $sortOrder,
        LtsUser $actor,
    ): MatchLineup {
        $this->authorize($actor);
        $role = $this->resolveRole($role);

        try {
            return DB::transaction(function () use ($match, $roster, $role, $isCaptain, $sortOrder): MatchLineup {
                $lockedMatch = $this->lockScheduledMatch($match);
                $lockedRoster = CompetitionRoster::query()->lockForUpdate()
                    ->with('entry')
                    ->whereKey($roster->getKey())
                    ->firstOrFail();
                $this->validateRoster($lockedMatch, $lockedRoster);
                $this->validateSortOrder($sortOrder);
                $this->validateCaptain($lockedMatch, $lockedRoster, $isCaptain, null);

                $lineup = new MatchLineup([
                    'competition_roster_id' => $lockedRoster->getKey(),
                    'role' => $role,
                    'is_captain' => $isCaptain,
                    'sort_order' => $sortOrder,
                ]);
                $lineup->competition_match_id = $lockedMatch->getKey();
                $lineup->authorizeMutation();
                $lineup->save();

                return $lineup->load('roster.student');
            });
        } catch (QueryException $exception) {
            $message = strtolower($exception->getMessage());
            $isMatchRosterConflict = str_contains($message, 'match_lineups_match_roster_unique')
                || (str_contains($message, 'match_lineups.competition_match_id')
                    && str_contains($message, 'match_lineups.competition_roster_id'));

            if ($isMatchRosterConflict) {
                throw ValidationException::withMessages(['competition_roster_id' => 'Pemain ini sudah tercatat dalam susunan pertandingan.']);
            }

            throw $exception;
        }
    }

    public function update(
        MatchLineup $lineup,
        MatchLineupRole | string $role,
        bool $isCaptain,
        int $sortOrder,
        LtsUser $actor,
    ): MatchLineup {
        $this->authorize($actor);
        $role = $this->resolveRole($role);

        return DB::transaction(function () use ($lineup, $role, $isCaptain, $sortOrder): MatchLineup {
            $lockedMatch = $this->lockScheduledMatch($lineup->match()->firstOrFail());
            $lockedLineup = MatchLineup::query()->lockForUpdate()->with('roster.entry')
                ->whereKey($lineup->getKey())->firstOrFail();
            $roster = $lockedLineup->roster()->firstOrFail();
            $this->validateRoster($lockedMatch, $roster);
            $this->validateSortOrder($sortOrder);
            $this->validateCaptain($lockedMatch, $roster, $isCaptain, $lockedLineup->getKey());

            $lockedLineup->forceFill([
                'role' => $role,
                'is_captain' => $isCaptain,
                'sort_order' => $sortOrder,
            ]);
            $lockedLineup->authorizeMutation();
            $lockedLineup->save();

            return $lockedLineup->load('roster.student');
        });
    }

    public function remove(MatchLineup $lineup, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($lineup): void {
            $lockedMatch = $this->lockScheduledMatch($lineup->match()->firstOrFail());
            $lockedLineup = MatchLineup::query()->lockForUpdate()
                ->where('competition_match_id', $lockedMatch->getKey())
                ->whereKey($lineup->getKey())
                ->firstOrFail();
            $lockedLineup->authorizeMutation();
            $lockedLineup->delete();
        });
    }

    public function assertRosterCanWithdraw(CompetitionRoster $roster): void
    {
        if ($roster->matchLineups()->exists()) {
            throw ValidationException::withMessages(['roster' => 'Roster yang sudah digunakan dalam susunan pertandingan harus dikeluarkan dari susunan sebelum ditarik.']);
        }
    }

    private function lockScheduledMatch(CompetitionMatch $match): CompetitionMatch
    {
        $locked = CompetitionMatch::query()->lockForUpdate()->whereKey($match->getKey())->firstOrFail();

        if ($locked->status !== CompetitionMatchStatus::Scheduled) {
            throw ValidationException::withMessages(['status' => 'Susunan pemain hanya dapat diubah saat pertandingan Terjadwal.']);
        }

        return $locked;
    }

    private function validateRoster(CompetitionMatch $match, CompetitionRoster $roster): void
    {
        if ($roster->status !== CompetitionRosterStatus::Verified) {
            throw ValidationException::withMessages(['competition_roster_id' => 'Pemain yang dipilih harus berasal dari roster terverifikasi.']);
        }

        $entry = $roster->entry;

        if (! in_array($entry->getKey(), [$match->home_entry_id, $match->away_entry_id], true)) {
            throw ValidationException::withMessages(['competition_roster_id' => 'Pemain harus terdaftar pada salah satu peserta pertandingan.']);
        }
    }

    private function validateCaptain(CompetitionMatch $match, CompetitionRoster $roster, bool $isCaptain, mixed $ignoreLineupId): void
    {
        if (! $isCaptain) {
            return;
        }

        $sameSideCaptainExists = $match->lineups()
            ->where('is_captain', true)
            ->where('competition_roster_id', '!=', $roster->getKey())
            ->when($ignoreLineupId !== null, fn ($query) => $query->where('id', '!=', $ignoreLineupId))
            ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $roster->competition_entry_id))
            ->exists();

        if ($sameSideCaptainExists) {
            throw ValidationException::withMessages(['is_captain' => 'Setiap peserta hanya dapat memiliki satu kapten dalam susunan pertandingan.']);
        }
    }

    private function validateSortOrder(int $sortOrder): void
    {
        if ($sortOrder < 0) {
            throw ValidationException::withMessages(['sort_order' => 'Urutan pemain tidak boleh negatif.']);
        }
    }

    private function resolveRole(MatchLineupRole | string $role): MatchLineupRole
    {
        $resolved = $role instanceof MatchLineupRole ? $role : MatchLineupRole::tryFrom($role);

        if ($resolved === null) {
            throw ValidationException::withMessages(['role' => 'Peran pemain dalam susunan tidak valid.']);
        }

        return $resolved;
    }

    private function authorize(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('match-events.manage')) {
            abort(403);
        }
    }
}
