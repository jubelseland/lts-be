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
    public const DEFAULT_STARTERS = 11;

    public const MAX_STARTERS = 11;

    /**
     * Fills the lineup of both sides from their verified roster: the lowest jersey numbers start, the rest are substitutes.
     *
     * @return int number of players added to the lineup
     */
    public function autoFill(CompetitionMatch $match, LtsUser $actor, int $starters = self::DEFAULT_STARTERS, bool $replaceExisting = false): int
    {
        $this->authorize($actor);

        if ($starters < 1 || $starters > self::MAX_STARTERS) {
            throw ValidationException::withMessages(['starters' => 'Jumlah starter harus 1 sampai ' . self::MAX_STARTERS . ' pemain.']);
        }

        return DB::transaction(function () use ($match, $actor, $starters, $replaceExisting): int {
            $lockedMatch = $this->lockScheduledMatch($match);
            $added = 0;

            if ($replaceExisting) {
                foreach ($lockedMatch->lineups()->get() as $lineup) {
                    $this->remove($lineup, $actor);
                }
            }

            foreach (array_filter([$lockedMatch->home_entry_id, $lockedMatch->away_entry_id]) as $entryId) {
                $sideLineups = $lockedMatch->lineups()->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $entryId));
                $takenRosterIds = (clone $sideLineups)->pluck('competition_roster_id')->all();
                $starterCount = (clone $sideLineups)->where('role', MatchLineupRole::Starter)->count();
                $hasCaptain = (clone $sideLineups)->where('is_captain', true)->exists();
                $order = (int) (clone $sideLineups)->max('sort_order');

                $rosters = CompetitionRoster::query()
                    ->verified()
                    ->where('competition_entry_id', $entryId)
                    ->orderByRaw('jersey_number IS NULL')
                    ->orderBy('jersey_number')
                    ->orderBy('id')
                    ->get();

                foreach ($rosters as $roster) {
                    if (in_array($roster->getKey(), $takenRosterIds, true)) {
                        continue;
                    }

                    $isStarter = $starterCount < $starters;
                    $isCaptain = $isStarter && ! $hasCaptain;

                    $this->add($lockedMatch, $roster, $isStarter ? MatchLineupRole::Starter : MatchLineupRole::Substitute, $isCaptain, ++$order, $actor);

                    $starterCount += $isStarter ? 1 : 0;
                    $hasCaptain = $hasCaptain || $isCaptain;
                    $added++;
                }
            }

            return $added;
        });
    }

    /**
     * Puts a rostered player in the lineup with the given role, or takes them out when the role is null.
     */
    public function assignRole(CompetitionMatch $match, CompetitionRoster $roster, ?MatchLineupRole $role, LtsUser $actor): void
    {
        $existing = MatchLineup::query()
            ->where('competition_match_id', $match->getKey())
            ->where('competition_roster_id', $roster->getKey())
            ->first();

        if ($role === null) {
            if ($existing instanceof MatchLineup) {
                $this->remove($existing, $actor);
            }

            return;
        }

        if ($existing instanceof MatchLineup) {
            $this->update($existing, $role, $existing->is_captain, $existing->sort_order, $actor);

            return;
        }

        $nextOrder = (int) MatchLineup::query()
            ->where('competition_match_id', $match->getKey())
            ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $roster->competition_entry_id))
            ->max('sort_order');

        $this->add($match, $roster, $role, false, $nextOrder + 1, $actor);
    }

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
                $this->validateStarterLimit($lockedMatch, $lockedRoster, $role);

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

            if ($lockedLineup->role !== MatchLineupRole::Starter) {
                $this->validateStarterLimit($lockedMatch, $roster, $role);
            }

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

    private function validateStarterLimit(CompetitionMatch $match, CompetitionRoster $roster, MatchLineupRole $role): void
    {
        if ($role !== MatchLineupRole::Starter) {
            return;
        }

        $starters = $match->lineups()
            ->where('role', MatchLineupRole::Starter)
            ->whereHas('roster', fn ($query) => $query->where('competition_entry_id', $roster->competition_entry_id))
            ->count();

        if ($starters >= self::MAX_STARTERS) {
            throw ValidationException::withMessages(['role' => 'Starter maksimal ' . self::MAX_STARTERS . ' pemain per tim. Jadikan pemain lain Cadangan terlebih dahulu.']);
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
