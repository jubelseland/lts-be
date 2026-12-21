<?php

namespace App\Services;

use App\Enums\CompetitionBracketSourceOutcome;
use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\MatchResultDecisionMethod;
use App\Enums\MatchResultStatus;
use App\Models\Competition;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\CompetitionTemplate;
use App\Models\LtsUser;
use App\Models\MatchResult;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionBracketService
{
    public function __construct(private readonly CompetitionCategoryFinishService $finish) {}

    public function generate(CompetitionCategory $category, LtsUser $actor): CompetitionBracket
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $actor): CompetitionBracket {
            $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
            $competition = Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $lockedCategory = CompetitionCategory::query()->lockForUpdate()->with('competitionTemplate')->whereKey($category->getKey())->firstOrFail();

            $format = $lockedCategory->format();

            if ($format?->hasTwoPhases() === true) {
                throw ValidationException::withMessages(['bracket' => "Bagan {$format->secondPhaseName()} dibuat otomatis saat fase {$format->firstPhaseName()} ditutup."]);
            }

            $this->ensureCategoryCanGenerate($lockedCategory, $competition);

            if ($lockedCategory->bracket()->exists() || $lockedCategory->groups()->exists()
                || $lockedCategory->rounds()->exists() || $lockedCategory->matches()->exists()) {
                throw ValidationException::withMessages(['bracket' => 'Kelompok usia ini sudah memiliki bagan, grup, babak, atau pertandingan.']);
            }

            $entries = CompetitionEntry::query()->approved()
                ->where('competition_category_id', $lockedCategory->getKey())
                ->orderBy('id')->lockForUpdate()->get();

            if ($entries->count() < 2) {
                throw ValidationException::withMessages(['bracket' => 'Bagan dapat dibuat setelah sedikitnya dua tim disetujui.']);
            }

            if ($lockedCategory->team_limit !== null && $entries->count() > $lockedCategory->team_limit) {
                throw ValidationException::withMessages(['bracket' => 'Jumlah tim disetujui melebihi batas pendaftaran kelompok usia ini.']);
            }

            $template = $lockedCategory->competitionTemplate;
            if (! $template instanceof CompetitionTemplate || ! $template->is_active) {
                throw ValidationException::withMessages(['competition_template_id' => 'Pilih format pertandingan knockout yang aktif sebelum membuat bagan.']);
            }

            $slots = $this->nextPowerOfTwo($entries->count());

            return $this->buildBracket(
                $lockedCategory,
                $template,
                $this->randomPositions($entries->shuffle(), $slots),
                $slots,
                $entries->count(),
                $actor,
            );
        }, 3);
    }

    /**
     * Builds the knockout bracket of a two phase format from the teams that qualified, best seed first.
     * Teams of the same group are kept apart in the opening round where possible.
     *
     * @param  list<string>  $orderedEntryIds
     * @param  array<string, string>  $groupByEntryId  group id per entry id
     */
    public function generateSeeded(CompetitionCategory $category, array $orderedEntryIds, LtsUser $actor, array $groupByEntryId = []): CompetitionBracket
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $orderedEntryIds, $actor, $groupByEntryId): CompetitionBracket {
            $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
            $competition = Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $lockedCategory = CompetitionCategory::query()->lockForUpdate()->with('phaseTemplate')->whereKey($category->getKey())->firstOrFail();

            $format = $lockedCategory->format();

            if ($format?->hasTwoPhases() !== true) {
                throw ValidationException::withMessages(['bracket' => 'Bagan otomatis dari fase pertama hanya untuk format dua fase (Liga lalu playoff atau Fase grup lalu knockout).']);
            }

            if (! $lockedCategory->isFirstPhaseClosed()) {
                throw ValidationException::withMessages(['bracket' => "Tutup fase {$format->firstPhaseName()} sebelum membuat bagan {$format->secondPhaseName()}."]);
            }

            if ($competition->status !== CompetitionStatus::Active) {
                throw ValidationException::withMessages(['bracket' => "Bagan {$format->secondPhaseName()} dibuat saat kompetisi berjalan."]);
            }

            if ($lockedCategory->bracket()->exists() || $lockedCategory->rounds()->exists()) {
                throw ValidationException::withMessages(['bracket' => 'Kelompok usia ini sudah memiliki bagan.']);
            }

            $template = $lockedCategory->knockoutTemplate();
            if (! $template instanceof CompetitionTemplate || ! $template->is_active) {
                throw ValidationException::withMessages(['bracket' => "Format pertandingan {$format->secondPhaseName()} belum tersedia."]);
            }

            $approved = CompetitionEntry::query()->approved()
                ->where('competition_category_id', $lockedCategory->getKey())
                ->lockForUpdate()->get()->keyBy(fn (CompetitionEntry $entry): string => (string) $entry->getKey());

            if (count($orderedEntryIds) < 2 || count($orderedEntryIds) !== count(array_unique($orderedEntryIds))
                || array_diff($orderedEntryIds, $approved->keys()->all()) !== []) {
                throw ValidationException::withMessages(['bracket' => "Daftar tim {$format->secondPhaseName()} tidak valid."]);
            }

            $ordered = array_map(fn (string $id): CompetitionEntry => $approved->get($id), array_values($orderedEntryIds));
            $slots = $this->nextPowerOfTwo(count($ordered));

            $positions = $this->separateSameGroupTeams($this->seededPositions($ordered, $slots), $groupByEntryId);

            return $this->buildBracket($lockedCategory, $template, $positions, $slots, count($ordered), $actor);
        }, 3);
    }

    /**
     * @param  list<array{?CompetitionEntry, ?CompetitionEntry}>  $positions
     */
    private function buildBracket(CompetitionCategory $category, CompetitionTemplate $template, array $positions, int $slots, int $teamCount, LtsUser $actor): CompetitionBracket
    {
        $bracket = CompetitionBracket::query()->create([
            'competition_category_id' => $category->getKey(),
            'competition_template_id' => $template->getKey(),
            'status' => CompetitionBracketStatus::Generated,
            'generated_by_lts_user_id' => $actor->getKey(),
            'generated_at' => now(),
        ]);

        $rounds = $this->createRounds($category, $slots);
        $firstRoundTies = $this->createOpeningTies($bracket, $rounds[0], $positions);
        $previousRoundTies = $firstRoundTies;

        $semifinalTies = count($firstRoundTies) === 2 ? $firstRoundTies : [];

        for ($roundIndex = 1; $roundIndex < count($rounds); $roundIndex++) {
            if (count($previousRoundTies) === 2) {
                $semifinalTies = $previousRoundTies;
            }
            $previousRoundTies = $this->createFollowingRoundTies($bracket, $rounds[$roundIndex], $previousRoundTies);
        }

        if ($category->has_third_place_match && $slots >= 4 && $teamCount >= 4 && count($semifinalTies) === 2) {
            $this->createThirdPlaceTie($category, $bracket, count($rounds) + 1, $semifinalTies);
        }

        foreach ($firstRoundTies as $tie) {
            if ($tie->winner_entry_id !== null) {
                $this->propagateWinner($tie->refresh());
            } else {
                $this->createTieMatches($tie->refresh(), $template->format);
            }
        }

        return $bracket->refresh();
    }

    /** @param list<?string> $positions */
    public function reorder(CompetitionBracket $bracket, array $positions, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($bracket, $positions): void {
            $lockedBracket = $this->lockBracket($bracket);
            $this->ensureEditable($lockedBracket);
            $openingTies = $lockedBracket->ties()->whereHas('round', fn ($query) => $query->where('sort_order', 1))
                ->orderBy('tie_number')->lockForUpdate()->get();
            $slotCount = $openingTies->count() * 2;

            if (count($positions) !== $slotCount) {
                throw ValidationException::withMessages(['positions' => 'Susunan bagan tidak lengkap.']);
            }

            $requestedIds = array_values(array_filter($positions, fn (?string $id): bool => $id !== null));
            $expectedIds = $openingTies
                ->flatMap(fn (CompetitionBracketTie $tie): array => [$tie->home_entry_id, $tie->away_entry_id])
                ->filter()->map(fn (mixed $id): string => (string) $id)->values()->all();

            if (count($requestedIds) !== count(array_unique($requestedIds))
                || array_diff($requestedIds, $expectedIds) !== []
                || array_diff($expectedIds, $requestedIds) !== []) {
                throw ValidationException::withMessages(['positions' => 'Setiap tim yang disetujui harus muncul tepat satu kali di bagan.']);
            }

            $this->deleteDraftMatches($lockedBracket);

            foreach ($openingTies->values() as $index => $tie) {
                $homeId = $positions[$index * 2];
                $awayId = $positions[($index * 2) + 1];
                $tie->forceFill([
                    'home_entry_id' => $homeId,
                    'away_entry_id' => $awayId,
                    'home_bye' => $homeId !== null && $awayId === null,
                    'away_bye' => $awayId !== null && $homeId === null,
                    'winner_entry_id' => $homeId === null || $awayId === null ? ($homeId ?? $awayId) : null,
                    'resolved_at' => $homeId === null || $awayId === null ? now() : null,
                ])->save();
            }

            $this->resetFollowingRoundTies($lockedBracket);
            $format = $lockedBracket->template->format;
            foreach ($openingTies as $tie) {
                if ($tie->winner_entry_id !== null) {
                    $this->propagateWinner($tie->refresh());
                } else {
                    $this->createTieMatches($tie->refresh(), $format);
                }
            }
        }, 3);
    }

    public function lock(CompetitionBracket $bracket, LtsUser $actor): CompetitionBracket
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($bracket, $actor): CompetitionBracket {
            $lockedBracket = $this->lockBracket($bracket);
            $this->ensureEditable($lockedBracket);
            $category = $lockedBracket->category()->lockForUpdate()->firstOrFail();

            if ($category->entries()->approved()->count() < 2) {
                throw ValidationException::withMessages(['bracket' => 'Bagan belum memiliki cukup tim untuk dikunci.']);
            }

            $lockedBracket->forceFill([
                'status' => CompetitionBracketStatus::Locked,
                'locked_by_lts_user_id' => $actor->getKey(),
                'locked_at' => now(),
            ])->save();

            return $lockedBracket->refresh();
        }, 3);
    }

    public function reopen(CompetitionBracket $bracket, LtsUser $actor): CompetitionBracket
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($bracket): CompetitionBracket {
            $lockedBracket = $this->lockBracket($bracket);

            if ($lockedBracket->status !== CompetitionBracketStatus::Locked) {
                throw ValidationException::withMessages(['bracket' => 'Bagan ini belum dikunci.']);
            }

            if (! $this->canReopen($lockedBracket)) {
                throw ValidationException::withMessages(['bracket' => 'Bagan hanya dapat dibuka kembali sebelum pertandingan dijadwalkan atau memiliki catatan.']);
            }

            $lockedBracket->forceFill([
                'status' => CompetitionBracketStatus::Generated,
                'locked_by_lts_user_id' => null,
                'locked_at' => null,
            ])->save();

            return $lockedBracket->refresh();
        }, 3);
    }

    /** A locked bracket can be reopened only while none of its matches has been scheduled or recorded. */
    public function canReopen(CompetitionBracket $bracket): bool
    {
        return $bracket->status === CompetitionBracketStatus::Locked
            && ! CompetitionMatch::query()
                ->whereHas('bracketTie', fn ($query) => $query->where('competition_bracket_id', $bracket->getKey()))
                ->where(fn ($query) => $query->where('status', '!=', CompetitionMatchStatus::Draft->value)
                    ->orWhereHas('result')->orWhereHas('events')->orWhereHas('lineups'))
                ->exists();
    }

    public function resolveMatchResult(CompetitionMatch $match, MatchResult $result): void
    {
        $tieId = $match->competition_bracket_tie_id;
        if ($tieId === null) {
            return;
        }

        DB::transaction(function () use ($match, $result, $tieId): void {
            $tie = CompetitionBracketTie::query()->lockForUpdate()->with(['bracket.template', 'round'])
                ->whereKey($tieId)->firstOrFail();
            $bracket = CompetitionBracket::query()->lockForUpdate()->whereKey($tie->competition_bracket_id)->firstOrFail();

            if ($bracket->status !== CompetitionBracketStatus::Locked) {
                throw ValidationException::withMessages(['bracket' => 'Kunci bagan sebelum mengonfirmasi hasil pertandingan knockout.']);
            }

            $legs = $tie->matches()->with('result')->orderBy('leg_number')->get();
            if ($legs->count() > 1 && $match->leg_number === 1) {
                return;
            }

            if ($legs->count() === 1) {
                if ($result->home_score === $result->away_score && $result->decision_method !== MatchResultDecisionMethod::Penalties) {
                    throw ValidationException::withMessages(['result' => 'Pertandingan knockout yang seri memerlukan skor adu penalti untuk menentukan pemenang.']);
                }

                $winner = $result->winnerEntry();
            } else {
                $firstLeg = $legs->firstWhere('leg_number', 1);
                if ($firstLeg?->result === null || $firstLeg->result->status !== MatchResultStatus::Confirmed) {
                    throw ValidationException::withMessages(['result' => 'Konfirmasi leg kedua setelah hasil leg pertama disahkan.']);
                }

                [$homeAggregate, $awayAggregate] = $this->aggregateForTie($tie, $legs, $match, $result);

                if ($homeAggregate > $awayAggregate) {
                    if ($result->decision_method === MatchResultDecisionMethod::Penalties) {
                        throw ValidationException::withMessages(['decision_method' => 'Adu penalti hanya digunakan jika skor agregat tetap seri.']);
                    }
                    $winner = $tie->homeEntry;
                } elseif ($awayAggregate > $homeAggregate) {
                    if ($result->decision_method === MatchResultDecisionMethod::Penalties) {
                        throw ValidationException::withMessages(['decision_method' => 'Adu penalti hanya digunakan jika skor agregat tetap seri.']);
                    }
                    $winner = $tie->awayEntry;
                } else {
                    if ($result->decision_method !== MatchResultDecisionMethod::Penalties) {
                        throw ValidationException::withMessages(['home_penalty_score' => 'Skor agregat seri. Masukkan hasil adu penalti leg kedua untuk menentukan tim yang lolos.']);
                    }

                    $winner = $result->winnerEntry();
                }
            }

            if ($winner === null) {
                throw ValidationException::withMessages(['result' => 'Hasil pertandingan belum menentukan pemenang.']);
            }

            $tie->forceFill([
                'winner_entry_id' => $winner->getKey(),
                'resolved_at' => now(),
            ])->save();
            $this->propagateWinner($tie);
        }, 3);
    }

    public function reopenMatchResult(CompetitionMatch $match): void
    {
        if ($match->competition_bracket_tie_id === null) {
            return;
        }

        $tie = CompetitionBracketTie::query()->lockForUpdate()->with('round')
            ->whereKey($match->competition_bracket_tie_id)->firstOrFail();
        $bracket = CompetitionBracket::query()->lockForUpdate()->whereKey($tie->competition_bracket_id)->firstOrFail();

        $laterLegs = $tie->matches()->where('leg_number', '>', $match->leg_number)->get();
        foreach ($laterLegs as $laterLeg) {
            if ($laterLeg->status !== CompetitionMatchStatus::Draft || $laterLeg->result()->exists()
                || $laterLeg->events()->exists() || $laterLeg->lineups()->exists()) {
                throw ValidationException::withMessages(['reopen_reason' => 'Koreksi hasil harus dimulai dari leg terakhir. Leg berikutnya sudah dijadwalkan atau memiliki catatan pertandingan.']);
            }
        }

        $dependentTies = CompetitionBracketTie::query()
            ->where(fn ($query) => $query->where('home_source_tie_id', $tie->getKey())->orWhere('away_source_tie_id', $tie->getKey()))
            ->with('matches')->lockForUpdate()->get();

        foreach ($dependentTies as $dependentTie) {
            foreach ($dependentTie->matches as $dependentMatch) {
                if ($dependentMatch->status !== CompetitionMatchStatus::Draft
                    || $dependentMatch->result()->exists() || $dependentMatch->events()->exists() || $dependentMatch->lineups()->exists()) {
                    throw ValidationException::withMessages(['reopen_reason' => 'Hasil tidak dapat dikoreksi karena pertandingan babak berikutnya sudah dimulai.']);
                }

                $dependentMatch->authorizeSafeDeletion();
                $dependentMatch->delete();
            }

            $attributes = ['winner_entry_id' => null, 'resolved_at' => null];
            if ($dependentTie->home_source_tie_id === $tie->getKey()) {
                $attributes['home_entry_id'] = null;
            }
            if ($dependentTie->away_source_tie_id === $tie->getKey()) {
                $attributes['away_entry_id'] = null;
            }

            $dependentTie->forceFill($attributes)->save();
        }

        $tie->forceFill(['winner_entry_id' => null, 'resolved_at' => null])->save();
        $this->finish->syncKnockoutPodium($tie);
    }

    private function ensureCategoryCanGenerate(CompetitionCategory $category, Competition $competition): void
    {
        if ($competition->type !== CompetitionType::Tournament) {
            throw ValidationException::withMessages(['competition_type' => 'Bagan knockout hanya tersedia untuk kompetisi CUP.']);
        }

        if ($competition->status !== CompetitionStatus::Registration) {
            throw ValidationException::withMessages(['competition' => 'Bagan dibuat setelah pendaftaran ditutup dan sebelum kompetisi dimulai.']);
        }

        if (! $category->is_active || $category->competition_template_id === null || $category->team_limit === null) {
            throw ValidationException::withMessages(['category' => 'Kelompok usia harus aktif dan sudah memiliki format pertandingan CUP serta batas tim.']);
        }

        if ($category->entries()->whereIn('status', [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview])->exists()) {
            throw ValidationException::withMessages(['bracket' => 'Selesaikan peninjauan seluruh pendaftaran kelompok usia ini sebelum membuat bagan.']);
        }
    }

    /** @return list<CompetitionRound> */
    private function createRounds(CompetitionCategory $category, int $slots): array
    {
        $rounds = [];
        $roundSlots = $slots;
        $order = 1;

        while ($roundSlots >= 2) {
            $rounds[] = CompetitionRound::query()->create([
                'competition_category_id' => $category->getKey(),
                'name' => $this->roundName($roundSlots),
                'kind' => CompetitionRoundKind::Knockout,
                'sort_order' => $order++,
            ]);
            $roundSlots = intdiv($roundSlots, 2);
        }

        return $rounds;
    }

    /**
     * Pairs shuffled teams for the opening round: the surplus teams get a bye, then the pairs are shuffled.
     *
     * @param  Collection<int, CompetitionEntry>  $entries
     * @return list<array{?CompetitionEntry, ?CompetitionEntry}>
     */
    private function randomPositions(Collection $entries, int $slots): array
    {
        $byeCount = $slots - $entries->count();
        $byeEntries = $entries->take($byeCount)->values();
        $pairedEntries = $entries->slice($byeCount)->values();
        $positions = [];

        foreach ($byeEntries as $entry) {
            $positions[] = [$entry, null];
        }
        for ($index = 0; $index < $pairedEntries->count(); $index += 2) {
            $positions[] = [$pairedEntries[$index], $pairedEntries[$index + 1]];
        }
        shuffle($positions);

        return $positions;
    }

    /**
     * Pairs teams by the standard seeding pattern; seeds that do not exist become byes for the top seeds.
     *
     * @param  list<CompetitionEntry>  $ordered
     * @return list<array{?CompetitionEntry, ?CompetitionEntry}>
     */
    private function seededPositions(array $ordered, int $slots): array
    {
        $order = [1];

        for ($size = 2; $size <= $slots; $size *= 2) {
            $next = [];
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $size + 1 - $seed;
            }
            $order = $next;
        }

        $positions = [];
        for ($index = 0; $index < count($order); $index += 2) {
            $positions[] = [$ordered[$order[$index] - 1] ?? null, $ordered[$order[$index + 1] - 1] ?? null];
        }

        return $positions;
    }

    /**
     * Swaps the away team of an opening pair of two teams from the same group with the nearest pair where that clears both pairs.
     * A clash that cannot be cleared stays, and the organiser can still swap the draft bracket.
     *
     * @param  list<array{?CompetitionEntry, ?CompetitionEntry}>  $positions
     * @param  array<string, string>  $groupByEntryId
     * @return list<array{?CompetitionEntry, ?CompetitionEntry}>
     */
    private function separateSameGroupTeams(array $positions, array $groupByEntryId): array
    {
        if ($groupByEntryId === []) {
            return $positions;
        }

        $clash = function (?CompetitionEntry $home, ?CompetitionEntry $away) use ($groupByEntryId): bool {
            if ($home === null || $away === null) {
                return false;
            }

            $homeGroup = $groupByEntryId[(string) $home->getKey()] ?? null;

            return $homeGroup !== null && $homeGroup === ($groupByEntryId[(string) $away->getKey()] ?? null);
        };

        $count = count($positions);

        for ($index = 0; $index < $count; $index++) {
            if (! $clash($positions[$index][0], $positions[$index][1])) {
                continue;
            }

            for ($distance = 1; $distance < $count; $distance++) {
                foreach ([$index + $distance, $index - $distance] as $other) {
                    if ($other < 0 || $other >= $count || $positions[$other][1] === null) {
                        continue;
                    }

                    if ($clash($positions[$index][0], $positions[$other][1]) || $clash($positions[$other][0], $positions[$index][1])) {
                        continue;
                    }

                    [$positions[$index][1], $positions[$other][1]] = [$positions[$other][1], $positions[$index][1]];

                    continue 3;
                }
            }
        }

        return $positions;
    }

    /**
     * @param  list<array{?CompetitionEntry, ?CompetitionEntry}>  $positions
     * @return list<CompetitionBracketTie>
     */
    private function createOpeningTies(CompetitionBracket $bracket, CompetitionRound $round, array $positions): array
    {
        $ties = [];
        foreach ($positions as $index => [$home, $away]) {
            $hasBye = $home === null || $away === null;
            $ties[] = CompetitionBracketTie::query()->create([
                'competition_bracket_id' => $bracket->getKey(),
                'competition_round_id' => $round->getKey(),
                'tie_number' => $index + 1,
                'sort_order' => $index + 1,
                'home_entry_id' => $home?->getKey(),
                'away_entry_id' => $away?->getKey(),
                'winner_entry_id' => $hasBye ? ($home ?? $away)?->getKey() : null,
                'home_bye' => $home === null,
                'away_bye' => $away === null,
                'resolved_at' => $hasBye ? now() : null,
            ]);
        }

        return $ties;
    }

    /**
     * Adds the single-tie "Perebutan Juara 3" round fed by the two semifinal losers.
     *
     * @param  list<CompetitionBracketTie>  $semifinalTies
     */
    private function createThirdPlaceTie(CompetitionCategory $category, CompetitionBracket $bracket, int $sortOrder, array $semifinalTies): void
    {
        $round = CompetitionRound::query()->create([
            'competition_category_id' => $category->getKey(),
            'name' => 'Perebutan Juara 3',
            'kind' => CompetitionRoundKind::Placement,
            'sort_order' => $sortOrder,
        ]);

        CompetitionBracketTie::query()->create([
            'competition_bracket_id' => $bracket->getKey(),
            'competition_round_id' => $round->getKey(),
            'tie_number' => 1,
            'sort_order' => 1,
            'home_source_tie_id' => $semifinalTies[0]->getKey(),
            'away_source_tie_id' => $semifinalTies[1]->getKey(),
            'home_source_outcome' => CompetitionBracketSourceOutcome::Loser,
            'away_source_outcome' => CompetitionBracketSourceOutcome::Loser,
        ]);
    }

    /** @param list<CompetitionBracketTie> $previousRoundTies
     * @return list<CompetitionBracketTie>
     */
    private function createFollowingRoundTies(CompetitionBracket $bracket, CompetitionRound $round, array $previousRoundTies): array
    {
        $ties = [];
        for ($index = 0; $index < count($previousRoundTies); $index += 2) {
            $homeSource = $previousRoundTies[$index];
            $awaySource = $previousRoundTies[$index + 1];
            $homeEntryId = $homeSource->winner_entry_id;
            $awayEntryId = $awaySource->winner_entry_id;
            $ties[] = CompetitionBracketTie::query()->create([
                'competition_bracket_id' => $bracket->getKey(),
                'competition_round_id' => $round->getKey(),
                'tie_number' => intdiv($index, 2) + 1,
                'sort_order' => intdiv($index, 2) + 1,
                'home_source_tie_id' => $homeSource->getKey(),
                'away_source_tie_id' => $awaySource->getKey(),
                'home_entry_id' => $homeEntryId,
                'away_entry_id' => $awayEntryId,
            ]);
        }

        return $ties;
    }

    /**
     * Declares the winner of a tie outside the normal result flow, used when the other side is disqualified.
     */
    public function forceTieWinner(CompetitionBracketTie $tie, CompetitionEntry $winner): void
    {
        $lockedTie = CompetitionBracketTie::query()->lockForUpdate()->with('bracket.template')
            ->whereKey($tie->getKey())->firstOrFail();

        if (! in_array($winner->getKey(), [$lockedTie->home_entry_id, $lockedTie->away_entry_id], true)) {
            throw ValidationException::withMessages(['bracket' => 'Pemenang harus salah satu peserta pada babak ini.']);
        }

        $lockedTie->forceFill(['winner_entry_id' => $winner->getKey(), 'resolved_at' => now()])->save();
        $this->propagateWinner($lockedTie);
    }

    private function propagateWinner(CompetitionBracketTie $tie): void
    {
        if ($tie->winner_entry_id === null) {
            return;
        }

        $this->finish->syncKnockoutPodium($tie);

        $dependents = CompetitionBracketTie::query()
            ->where(fn ($query) => $query->where('home_source_tie_id', $tie->getKey())->orWhere('away_source_tie_id', $tie->getKey()))
            ->orderBy('sort_order')->lockForUpdate()->get();
        $loserEntryId = $tie->winner_entry_id === $tie->home_entry_id ? $tie->away_entry_id : $tie->home_entry_id;

        foreach ($dependents as $dependent) {
            $side = $dependent->home_source_tie_id === $tie->getKey() ? 'home' : 'away';
            $placedEntryId = $dependent->{"{$side}_source_outcome"} === CompetitionBracketSourceOutcome::Loser
                ? $loserEntryId
                : $tie->winner_entry_id;

            if ($placedEntryId === null) {
                continue;
            }

            $dependent->forceFill(["{$side}_entry_id" => $placedEntryId])->save();

            if ($dependent->home_entry_id === null || $dependent->away_entry_id === null) {
                continue;
            }

            $otherSideEntryId = $side === 'home' ? $dependent->away_entry_id : $dependent->home_entry_id;
            $walkoverWinnerId = match (true) {
                $this->isDisqualified($otherSideEntryId) => $placedEntryId,
                $this->isDisqualified($placedEntryId) => $otherSideEntryId,
                default => null,
            };

            if ($walkoverWinnerId !== null) {
                $dependent->forceFill(['winner_entry_id' => $walkoverWinnerId, 'resolved_at' => now()])->save();
                $this->propagateWinner($dependent);

                continue;
            }

            $this->createTieMatches($dependent, $tie->bracket->template->format);
        }
    }

    private function isDisqualified(string $entryId): bool
    {
        return CompetitionEntry::query()->whereKey($entryId)
            ->where('status', CompetitionEntryStatus::Disqualified->value)->exists();
    }

    private function createTieMatches(CompetitionBracketTie $tie, CompetitionTemplateFormat $format): void
    {
        if ($tie->home_entry_id === null || $tie->away_entry_id === null || $tie->home_entry_id === $tie->away_entry_id
            || $tie->matches()->exists()) {
            return;
        }

        $legs = $this->legsForTie($tie, $format);
        $nextNumber = (int) CompetitionMatch::query()->where('competition_category_id', $tie->bracket->competition_category_id)->max('match_number') + 1;

        for ($leg = 1; $leg <= $legs; $leg++) {
            $homeEntryId = $leg === 1 ? $tie->home_entry_id : $tie->away_entry_id;
            $awayEntryId = $leg === 1 ? $tie->away_entry_id : $tie->home_entry_id;
            CompetitionMatch::query()->create([
                'competition_category_id' => $tie->bracket->competition_category_id,
                'competition_round_id' => $tie->competition_round_id,
                'competition_bracket_tie_id' => $tie->getKey(),
                'leg_number' => $leg,
                'match_number' => $nextNumber++,
                'home_source_type' => CompetitionMatchSlotSource::Direct,
                'home_entry_id' => $homeEntryId,
                'away_source_type' => CompetitionMatchSlotSource::Direct,
                'away_entry_id' => $awayEntryId,
            ]);
        }
    }

    /**
     * The final and the third place match are always one match; other rounds follow the format.
     */
    private function legsForTie(CompetitionBracketTie $tie, CompetitionTemplateFormat $format): int
    {
        $round = $tie->round()->firstOrFail();

        if ($round->kind === CompetitionRoundKind::Placement) {
            return 1;
        }

        $finalOrder = CompetitionRound::query()
            ->where('competition_category_id', $round->competition_category_id)
            ->where('kind', CompetitionRoundKind::Knockout->value)
            ->max('sort_order');

        if ((int) $round->sort_order === (int) $finalOrder) {
            return 1;
        }

        return $format === CompetitionTemplateFormat::HomeAway ? 2 : 1;
    }

    /** @param Collection<int, CompetitionBracketTie> $ties */
    private function deleteDraftMatches(CompetitionBracket $bracket): void
    {
        $matches = CompetitionMatch::query()->whereHas('bracketTie', fn ($query) => $query->where('competition_bracket_id', $bracket->getKey()))->get();

        foreach ($matches as $match) {
            if ($match->status !== CompetitionMatchStatus::Draft || $match->result()->exists() || $match->events()->exists()) {
                throw ValidationException::withMessages(['bracket' => 'Susunan tidak dapat diubah karena pertandingan sudah dimulai atau memiliki hasil.']);
            }
            $match->authorizeSafeDeletion();
            $match->delete();
        }
    }

    private function resetFollowingRoundTies(CompetitionBracket $bracket): void
    {
        $ties = $bracket->ties()->with('round')->orderBy('competition_round_id')->orderBy('tie_number')->get();

        foreach ($ties as $tie) {
            if ($tie->round->sort_order === 1) {
                continue;
            }
            $tie->forceFill(['home_entry_id' => null, 'away_entry_id' => null, 'winner_entry_id' => null, 'resolved_at' => null])->save();
        }

        foreach ($bracket->ties()->whereHas('round', fn ($query) => $query->where('sort_order', 1))->orderBy('tie_number')->get() as $tie) {
            if ($tie->winner_entry_id !== null) {
                $this->propagateWinner($tie);
            }
        }
    }

    /** @param Collection<int, CompetitionBracketTie> $legs
     * @return array{int, int}
     */
    private function aggregateForTie(CompetitionBracketTie $tie, Collection $legs, CompetitionMatch $currentMatch, MatchResult $currentResult): array
    {
        $homeAggregate = 0;
        $awayAggregate = 0;

        foreach ($legs as $leg) {
            $result = $leg->getKey() === $currentMatch->getKey() ? $currentResult : $leg->result;
            if (! $result instanceof MatchResult || ($leg->getKey() !== $currentMatch->getKey() && $result->status !== MatchResultStatus::Confirmed)) {
                throw ValidationException::withMessages(['result' => 'Semua leg sebelumnya harus memiliki hasil resmi sebelum agregat dihitung.']);
            }

            if ($leg->home_entry_id === $tie->home_entry_id) {
                $homeAggregate += $result->home_score;
                $awayAggregate += $result->away_score;
            } else {
                $homeAggregate += $result->away_score;
                $awayAggregate += $result->home_score;
            }
        }

        return [$homeAggregate, $awayAggregate];
    }

    private function nextPowerOfTwo(int $teamCount): int
    {
        $slots = 2;
        while ($slots < $teamCount) {
            $slots *= 2;
        }

        return $slots;
    }

    private function roundName(int $slots): string
    {
        return match ($slots) {
            2 => 'Final',
            4 => 'Semifinal',
            8 => 'Perempat Final',
            default => 'Babak ' . $slots . ' Besar',
        };
    }

    private function lockBracket(CompetitionBracket $bracket): CompetitionBracket
    {
        return CompetitionBracket::query()->lockForUpdate()->with('template')->whereKey($bracket->getKey())->firstOrFail();
    }

    private function ensureEditable(CompetitionBracket $bracket): void
    {
        if ($bracket->status !== CompetitionBracketStatus::Generated) {
            throw ValidationException::withMessages(['bracket' => 'Buka kunci bagan sebelum mengubah susunan.']);
        }
    }

    private function authorize(LtsUser $actor): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('competitions.manage'), 403);
    }
}
