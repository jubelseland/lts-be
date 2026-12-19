<?php

namespace App\Services;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionMatchService
{
    /** @param array{source_type: string, entry_id?: string|null, source_match_id?: string|null} $homeSlot
     * @param  array{source_type: string, entry_id?: string|null, source_match_id?: string|null}  $awaySlot
     */
    public function createDraft(
        CompetitionCategory $category,
        int $matchNumber,
        ?CompetitionGroup $group,
        ?CompetitionRound $round,
        array $homeSlot,
        array $awaySlot,
        LtsUser $actor,
        mixed $kickoffAt = null,
        ?Venue $venue = null,
        ?int $matchday = null,
        ?string $notes = null,
    ): CompetitionMatch {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $matchNumber, $group, $round, $homeSlot, $awaySlot, $kickoffAt, $venue, $matchday, $notes): CompetitionMatch {
            $this->lockDirectEntries($homeSlot, $awaySlot);
            $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
            Competition::query()->lockForUpdate()->findOrFail($competitionId);
            $category = CompetitionCategory::query()->lockForUpdate()->with('competition')->whereKey($category->getKey())->firstOrFail();
            $this->ensureCompetitionAcceptsMatches($category);
            $group = $group === null ? null : CompetitionGroup::query()->lockForUpdate()->whereKey($group->getKey())->firstOrFail();
            $round = $round === null ? null : CompetitionRound::query()->lockForUpdate()->whereKey($round->getKey())->firstOrFail();

            if ($matchNumber < 1 || $category->matches()->where('match_number', $matchNumber)->exists()) {
                throw ValidationException::withMessages(['match_number' => 'Nomor pertandingan harus positif dan unik dalam kategori ini.']);
            }
            $this->validateMatchday($matchday);

            $context = $this->validateContext($category, $group, $round);
            $this->validateSlots($category, $context, $group, $round, $homeSlot, $awaySlot);
            $kickoff = $kickoffAt === null ? null : $this->parseKickoff($kickoffAt);

            $attributes = array_merge([
                'competition_category_id' => $category->getKey(),
                'competition_group_id' => $group?->getKey(),
                'competition_round_id' => $round?->getKey(),
                'match_number' => $matchNumber,
                'kickoff_at' => $kickoff,
                'venue_id' => $venue?->getKey(),
                'matchday' => $matchday,
                'notes' => $notes,
            ], $this->slotAttributes('home', $homeSlot), $this->slotAttributes('away', $awaySlot));

            return CompetitionMatch::query()->create($attributes);
        });
    }

    /** @param array{source_type: string, entry_id?: string|null, source_match_id?: string|null} $homeSlot
     * @param  array{source_type: string, entry_id?: string|null, source_match_id?: string|null}  $awaySlot
     */
    public function updateDraft(
        CompetitionMatch $match,
        CompetitionCategory $category,
        int $matchNumber,
        ?CompetitionGroup $group,
        ?CompetitionRound $round,
        array $homeSlot,
        array $awaySlot,
        LtsUser $actor,
        mixed $kickoffAt = null,
        ?Venue $venue = null,
        ?int $matchday = null,
        ?string $notes = null,
    ): CompetitionMatch {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $category, $matchNumber, $group, $round, $homeSlot, $awaySlot, $kickoffAt, $venue, $matchday, $notes): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->ensureStatus($locked, CompetitionMatchStatus::Draft);
            $this->lockDirectEntries($homeSlot, $awaySlot);
            $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
            Competition::query()->lockForUpdate()->findOrFail($competitionId);
            $category = CompetitionCategory::query()->lockForUpdate()->with('competition')->whereKey($category->getKey())->firstOrFail();
            $this->ensureCompetitionAcceptsMatches($category);
            $group = $group === null ? null : CompetitionGroup::query()->lockForUpdate()->whereKey($group->getKey())->firstOrFail();
            $round = $round === null ? null : CompetitionRound::query()->lockForUpdate()->whereKey($round->getKey())->firstOrFail();

            if ($matchNumber < 1 || CompetitionMatch::query()
                ->where('competition_category_id', $category->getKey())
                ->where('match_number', $matchNumber)
                ->where('id', '!=', $locked->getKey())
                ->exists()) {
                throw ValidationException::withMessages(['match_number' => 'Nomor pertandingan harus positif dan unik dalam kategori.']);
            }
            $this->validateMatchday($matchday);

            $context = $this->validateContext($category, $group, $round);
            $this->validateSlots($category, $context, $group, $round, $homeSlot, $awaySlot);
            $kickoff = $kickoffAt === null ? null : $this->parseKickoff($kickoffAt);
            $attributes = array_merge([
                'competition_category_id' => $category->getKey(),
                'competition_group_id' => $group?->getKey(),
                'competition_round_id' => $round?->getKey(),
                'match_number' => $matchNumber,
                'kickoff_at' => $kickoff,
                'venue_id' => $venue?->getKey(),
                'matchday' => $matchday,
                'notes' => $notes,
            ], $this->slotAttributes('home', $homeSlot), $this->slotAttributes('away', $awaySlot));
            $locked->fill($attributes);
            $locked->save();

            return $locked;
        });
    }

    public function schedule(CompetitionMatch $match, mixed $kickoffAt, ?Venue $venue, ?int $matchday, LtsUser $actor): CompetitionMatch
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $kickoffAt, $venue, $matchday): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->lockCompetitionForMatch($locked);
            $this->ensureStatus($locked, CompetitionMatchStatus::Draft);
            $kickoff = $this->parseKickoff($kickoffAt);
            $venue = $this->lockActiveVenue($venue);
            $this->assertSchedulable($locked, $venue, $matchday);
            $locked->fill(['kickoff_at' => $kickoff, 'venue_id' => $venue?->getKey(), 'matchday' => $matchday]);

            $scheduled = $this->transition($locked, CompetitionMatchStatus::Scheduled, null);
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $scheduled->getKey(), 'scheduled');

            return $scheduled;
        });
    }

    public function reschedule(CompetitionMatch $match, mixed $kickoffAt, ?Venue $venue, ?int $matchday, LtsUser $actor): CompetitionMatch
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $kickoffAt, $venue, $matchday): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->lockCompetitionForMatch($locked);
            if (! in_array($locked->status, [CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true)) {
                throw ValidationException::withMessages(['status' => 'Pertandingan pada status ini tidak dapat dijadwalkan ulang.']);
            }

            $kickoff = $this->parseKickoff($kickoffAt);
            $venue = $this->lockActiveVenue($venue);
            $this->assertSchedulable($locked, $venue, $matchday);
            $locked->kickoff_at = $kickoff;
            $locked->venue_id = $venue?->getKey();
            $locked->matchday = $matchday;

            if ($locked->status === CompetitionMatchStatus::Scheduled) {
                $locked->status_reason = null;
                $locked->save();
                app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $locked->getKey(), 'rescheduled');

                return $locked;
            }

            $rescheduled = $this->transition($locked, CompetitionMatchStatus::Scheduled, null);
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $rescheduled->getKey(), 'rescheduled');

            return $rescheduled;
        });
    }

    public function start(CompetitionMatch $match, LtsUser $actor): CompetitionMatch
    {
        $this->authorizeOperational($actor);

        return DB::transaction(function () use ($match): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->ensureStatus($locked, CompetitionMatchStatus::Scheduled);
            $competitionId = (string) $locked->category()->value('competition_id');
            $competition = Competition::query()->lockForUpdate()->findOrFail($competitionId);
            $category = CompetitionCategory::query()->lockForUpdate()->whereKey($locked->competition_category_id)->firstOrFail();

            if (! in_array($competition->status, [CompetitionStatus::Registration, CompetitionStatus::Active], true)) {
                throw ValidationException::withMessages(['competition' => 'Pertandingan hanya dapat dimulai saat kompetisi berada pada tahap Pendaftaran atau Berjalan.']);
            }

            if ($locked->kickoff_at === null || $locked->home_entry_id === null || $locked->away_entry_id === null
                || $locked->home_entry_id === $locked->away_entry_id) {
                throw ValidationException::withMessages(['participants' => 'Pertandingan harus memiliki waktu mulai dan dua peserta yang telah ditetapkan sebelum dimulai.']);
            }

            $entries = CompetitionEntry::query()->lockForUpdate()->whereIn('id', [
                $locked->home_entry_id,
                $locked->away_entry_id,
            ])->orderBy('id')->get()->keyBy('id');
            $home = $entries->get($locked->home_entry_id);
            $away = $entries->get($locked->away_entry_id);

            if ($home === null || $away === null || $home->competition_category_id !== $category->getKey()
                || $away->competition_category_id !== $category->getKey()
                || $home->status !== CompetitionEntryStatus::Approved || $away->status !== CompetitionEntryStatus::Approved) {
                throw ValidationException::withMessages(['participants' => 'Kedua peserta pertandingan harus tetap disetujui dalam kategori yang sama.']);
            }

            $locked->forceFill(['actual_started_at' => now()]);

            return $this->transition($locked, CompetitionMatchStatus::Live, null);
        });
    }

    public function end(CompetitionMatch $match, LtsUser $actor): CompetitionMatch
    {
        $this->authorizeOperational($actor);

        return DB::transaction(function () use ($match, $actor): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->ensureStatus($locked, CompetitionMatchStatus::Live);

            if ($locked->actual_started_at === null) {
                throw ValidationException::withMessages(['actual_started_at' => 'Waktu mulai pertandingan belum tercatat.']);
            }

            $locked->forceFill(['actual_ended_at' => now()]);

            $awaitingResult = $this->transition($locked, CompetitionMatchStatus::AwaitingResult, null);
            app(LtsWorkflowNotificationService::class)->matchAwaitingResult((string) $awaitingResult->getKey(), $actor);

            return $awaitingResult;
        });
    }

    public function recordActualTimesForResult(
        CompetitionMatch $match,
        mixed $actualStartedAt,
        mixed $actualEndedAt,
        LtsUser $actor,
    ): void {
        if (! $actor->is_active || ! $actor->hasPermission('results.manage')) {
            abort(403);
        }

        DB::transaction(function () use ($match, $actualStartedAt, $actualEndedAt): void {
            $locked = $this->lockMatch($match);
            $this->ensureStatus($locked, CompetitionMatchStatus::AwaitingResult);
            $startedAt = $actualStartedAt === null ? null : $this->parseKickoff($actualStartedAt);
            $endedAt = $actualEndedAt === null ? null : $this->parseKickoff($actualEndedAt);

            if ($startedAt === null || $endedAt === null || $endedAt->lt($startedAt)) {
                throw ValidationException::withMessages(['actual_ended_at' => 'Waktu mulai dan selesai wajib diisi. Waktu selesai tidak boleh sebelum waktu mulai.']);
            }

            $locked->forceFill([
                'actual_started_at' => $startedAt,
                'actual_ended_at' => $endedAt,
            ]);
            $locked->authorizeLifecycleTransition();
            $locked->save();
        });
    }

    public function postpone(CompetitionMatch $match, string $reason, LtsUser $actor): CompetitionMatch
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $reason): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->lockCompetitionForMatch($locked);
            $this->ensureStatus($locked, CompetitionMatchStatus::Scheduled);

            $postponed = $this->transition($locked, CompetitionMatchStatus::Postponed, $this->requireReason($reason));
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $postponed->getKey(), 'postponed');

            return $postponed;
        });
    }

    public function cancel(CompetitionMatch $match, string $reason, LtsUser $actor): CompetitionMatch
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $reason): CompetitionMatch {
            $locked = $this->lockMatch($match);
            $this->lockCompetitionForMatch($locked);
            if (! in_array($locked->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true)) {
                throw ValidationException::withMessages(['status' => 'Pertandingan pada status ini tidak dapat dibatalkan.']);
            }

            if ($this->hasNonCancelledDependents($locked)) {
                throw ValidationException::withMessages(['match' => 'Pertandingan ini menjadi sumber bagi pertandingan lain yang belum dibatalkan.']);
            }

            $cancelled = $this->transition($locked, CompetitionMatchStatus::Cancelled, $this->requireReason($reason));
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $cancelled->getKey(), 'cancelled');

            return $cancelled;
        });
    }

    public function deleteDraft(CompetitionMatch $match, LtsUser $actor): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($match): void {
            $locked = $this->lockMatch($match);
            $this->lockCompetitionForMatch($locked);
            $this->ensureStatus($locked, CompetitionMatchStatus::Draft);
            $competition = $locked->category()->with('competition')->firstOrFail()->competition;

            if (in_array($competition->status, [CompetitionStatus::Completed, CompetitionStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['match' => 'Draf pertandingan tidak dapat dihapus setelah kompetisi selesai atau dibatalkan.']);
            }
            if ($this->hasAnyDependents($locked)) {
                throw ValidationException::withMessages(['match' => 'Pertandingan yang dirujuk pertandingan lain tidak dapat dihapus.']);
            }

            $locked->authorizeSafeDeletion();
            $locked->delete();
        });
    }

    public function assertEntryCanWithdraw(CompetitionEntry $entry): void
    {
        $referenced = CompetitionMatch::query()
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value)
            ->where(function (Builder $query) use ($entry): void {
                $query->where('home_entry_id', $entry->getKey())->orWhere('away_entry_id', $entry->getKey());
            })->exists();

        if ($referenced) {
            throw ValidationException::withMessages(['entry' => 'Pendaftaran yang sudah digunakan pada pertandingan aktif tidak dapat ditarik. Batalkan atau ubah pertandingan terlebih dahulu.']);
        }
    }

    private function validateContext(CompetitionCategory $category, ?CompetitionGroup $group, ?CompetitionRound $round): string
    {
        if ($group !== null && $round !== null) {
            throw ValidationException::withMessages(['context' => 'Pilih Grup atau Babak, bukan keduanya.']);
        }
        if ($group !== null && $group->competition_category_id !== $category->getKey()) {
            throw ValidationException::withMessages(['competition_group_id' => 'Grup harus berasal dari kategori pertandingan.']);
        }
        if ($round !== null && $round->competition_category_id !== $category->getKey()) {
            throw ValidationException::withMessages(['competition_round_id' => 'Babak harus berasal dari kategori pertandingan.']);
        }

        return $group !== null ? 'group' : ($round !== null ? 'round' : 'standalone');
    }

    /** @param array{source_type: string, entry_id?: string|null, source_match_id?: string|null} $homeSlot
     * @param  array{source_type: string, entry_id?: string|null, source_match_id?: string|null}  $awaySlot
     */
    private function validateSlots(
        CompetitionCategory $category,
        string $context,
        ?CompetitionGroup $group,
        ?CompetitionRound $round,
        array $homeSlot,
        array $awaySlot,
    ): void {
        $homeType = CompetitionMatchSlotSource::tryFrom($homeSlot['source_type']);
        $awayType = CompetitionMatchSlotSource::tryFrom($awaySlot['source_type']);
        if ($homeType === null || $awayType === null) {
            throw ValidationException::withMessages(['participants' => 'Jenis sumber peserta tidak valid.']);
        }
        if ($context !== 'round' && ($homeType !== CompetitionMatchSlotSource::Direct || $awayType !== CompetitionMatchSlotSource::Direct)) {
            throw ValidationException::withMessages(['participants' => 'Sumber pemenang atau kalah hanya dapat digunakan pada pertandingan Babak.']);
        }

        $home = $this->validateSlot($category, $context, $group, $round, $homeType, $homeSlot);
        $away = $this->validateSlot($category, $context, $group, $round, $awayType, $awaySlot);
        if ($homeType === CompetitionMatchSlotSource::Direct && $awayType === CompetitionMatchSlotSource::Direct && $home?->is($away)) {
            throw ValidationException::withMessages(['participants' => 'Peserta kandang dan tandang harus berbeda.']);
        }
        if ($homeType !== CompetitionMatchSlotSource::Direct && $awayType !== CompetitionMatchSlotSource::Direct
            && ($homeSlot['source_match_id'] ?? null) === ($awaySlot['source_match_id'] ?? null) && $homeType === $awayType) {
            throw ValidationException::withMessages(['participants' => 'Hasil pertandingan sumber yang sama tidak dapat mengisi kedua sisi.']);
        }
    }

    /** @param array{source_type: string, entry_id?: string|null, source_match_id?: string|null} $slot */
    private function validateSlot(
        CompetitionCategory $category,
        string $context,
        ?CompetitionGroup $group,
        ?CompetitionRound $round,
        CompetitionMatchSlotSource $type,
        array $slot,
    ): ?CompetitionEntry {
        if ($type === CompetitionMatchSlotSource::Direct) {
            if (blank($slot['entry_id'] ?? null) || filled($slot['source_match_id'] ?? null)) {
                throw ValidationException::withMessages(['participants' => 'Slot peserta langsung harus berisi satu pendaftaran.']);
            }
            $entry = CompetitionEntry::query()->find($slot['entry_id']);
            if (! $entry || $entry->status !== CompetitionEntryStatus::Approved || $entry->competition_category_id !== $category->getKey()) {
                throw ValidationException::withMessages(['participants' => 'Peserta harus merupakan pendaftaran disetujui pada kategori yang sama.']);
            }
            if ($context === 'group' && ! $entry->groupAssignment()->where('competition_group_id', $group?->getKey())->exists()) {
                throw ValidationException::withMessages(['participants' => 'Peserta harus ditetapkan pada grup pertandingan yang sama.']);
            }

            return $entry;
        }

        if (filled($slot['entry_id'] ?? null) || blank($slot['source_match_id'] ?? null) || $round === null) {
            throw ValidationException::withMessages(['participants' => 'Slot hasil harus menunjuk pertandingan sumber pada babak sebelumnya.']);
        }
        $source = CompetitionMatch::query()->with('round')->find($slot['source_match_id']);
        $sourceRound = $source?->round;
        if (! $source || in_array($source->status, [CompetitionMatchStatus::Cancelled, CompetitionMatchStatus::Completed], true)
            || $source->competition_category_id !== $category->getKey()
            || $source->competition_round_id === null || $sourceRound === null || $sourceRound->sort_order >= $round->sort_order) {
            throw ValidationException::withMessages(['participants' => 'Pertandingan sumber harus belum dibatalkan atau diselesaikan, berada pada babak sebelumnya, dan termasuk kategori yang sama.']);
        }
        $this->ensureAcyclicSourceGraph($source);

        return null;
    }

    /**
     * @param  array{source_type: string, entry_id?: string|null, source_match_id?: string|null}  $slot
     * @return array<string, mixed>
     */
    private function slotAttributes(string $side, array $slot): array
    {
        $type = CompetitionMatchSlotSource::from($slot['source_type']);

        return [
            "{$side}_source_type" => $type,
            "{$side}_entry_id" => $type === CompetitionMatchSlotSource::Direct ? ($slot['entry_id'] ?? null) : null,
            "{$side}_source_match_id" => $type === CompetitionMatchSlotSource::Direct ? null : ($slot['source_match_id'] ?? null),
        ];
    }

    private function ensureAcyclicSourceGraph(CompetitionMatch $source): void
    {
        $visited = [];
        $visiting = [];
        $visit = function (string $matchId) use (&$visit, &$visited, &$visiting): void {
            if (isset($visiting[$matchId])) {
                throw ValidationException::withMessages(['participants' => 'Graf sumber pertandingan harus bebas dari siklus.']);
            }
            if (isset($visited[$matchId])) {
                return;
            }
            $visiting[$matchId] = true;
            $match = CompetitionMatch::query()->find($matchId);
            foreach ([$match?->home_source_match_id, $match?->away_source_match_id] as $sourceId) {
                if ($sourceId !== null) {
                    $visit((string) $sourceId);
                }
            }
            unset($visiting[$matchId]);
            $visited[$matchId] = true;
        };
        $visit((string) $source->getKey());
    }

    /** @param array{source_type: string, entry_id?: string|null, source_match_id?: string|null} $homeSlot
     * @param  array{source_type: string, entry_id?: string|null, source_match_id?: string|null}  $awaySlot
     */
    private function lockDirectEntries(array $homeSlot, array $awaySlot): void
    {
        $entryIds = [];
        foreach ([$homeSlot, $awaySlot] as $slot) {
            if ($slot['source_type'] === CompetitionMatchSlotSource::Direct->value && filled($slot['entry_id'] ?? null)) {
                $entryIds[] = (string) $slot['entry_id'];
            }
        }
        sort($entryIds);
        if ($entryIds !== []) {
            CompetitionEntry::query()->lockForUpdate()->whereIn('id', $entryIds)->orderBy('id')->get();
        }
    }

    private function assertSchedulable(CompetitionMatch $match, ?Venue $venue, ?int $matchday): void
    {
        $this->validateMatchday($matchday);
        $category = $match->category()->with('competition')->firstOrFail();
        $this->ensureCompetitionAcceptsMatches($category);

        if ($match->competition_bracket_tie_id !== null
            && $match->bracketTie()->with('bracket')->firstOrFail()->bracket->status !== CompetitionBracketStatus::Locked) {
            throw ValidationException::withMessages(['bracket' => 'Kunci susunan bagan sebelum menjadwalkan pertandingan CUP.']);
        }
    }

    private function parseKickoff(mixed $kickoffAt): CarbonImmutable
    {
        if ((! is_string($kickoffAt) && ! $kickoffAt instanceof DateTimeInterface)
            || (is_string($kickoffAt) && trim($kickoffAt) === '')) {
            throw ValidationException::withMessages(['kickoff_at' => 'Waktu mulai wajib diisi untuk menjadwalkan pertandingan.']);
        }

        try {
            return CarbonImmutable::parse($kickoffAt)->utc();
        } catch (InvalidFormatException) {
            throw ValidationException::withMessages(['kickoff_at' => 'Waktu mulai pertandingan tidak valid.']);
        }
    }

    private function lockActiveVenue(?Venue $venue): ?Venue
    {
        if ($venue === null) {
            return null;
        }

        $lockedVenue = Venue::query()->lockForUpdate()->whereKey($venue->getKey())->first();
        if ($lockedVenue === null || ! $lockedVenue->is_active) {
            throw ValidationException::withMessages(['venue_id' => 'Venue yang dipilih harus tersedia dan aktif saat penjadwalan.']);
        }

        return $lockedVenue;
    }

    private function validateMatchday(?int $matchday): void
    {
        if ($matchday !== null && $matchday < 1) {
            throw ValidationException::withMessages(['matchday' => 'Pekan pertandingan harus lebih besar dari nol.']);
        }
    }

    private function transition(CompetitionMatch $match, CompetitionMatchStatus $target, ?string $reason): CompetitionMatch
    {
        if (! $match->status->canTransitionTo($target)) {
            throw ValidationException::withMessages(['status' => 'Perubahan status pertandingan tidak diperbolehkan.']);
        }
        $match->status = $target;
        $match->status_reason = $reason;
        $match->authorizeLifecycleTransition();
        $match->save();

        return $match;
    }

    private function lockMatch(CompetitionMatch $match): CompetitionMatch
    {
        return CompetitionMatch::query()->lockForUpdate()->whereKey($match->getKey())->firstOrFail();
    }

    private function lockCompetitionForMatch(CompetitionMatch $match): void
    {
        $competitionId = (string) $match->category()->value('competition_id');
        Competition::query()->lockForUpdate()->findOrFail($competitionId);
    }

    private function ensureCompetitionAcceptsMatches(CompetitionCategory $category): void
    {
        if (! in_array($category->competition->status, [CompetitionStatus::Registration, CompetitionStatus::Active], true)) {
            throw ValidationException::withMessages(['competition' => 'Pertandingan hanya dapat dikelola saat kompetisi berada pada Pendaftaran atau Berjalan.']);
        }
    }

    private function ensureStatus(CompetitionMatch $match, CompetitionMatchStatus $expected): void
    {
        if ($match->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'Status pertandingan telah berubah dan tindakan ini tidak dapat dilakukan.']);
        }
    }

    private function requireReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['status_reason' => 'Alasan wajib diisi.']);
        }

        return $reason;
    }

    private function hasAnyDependents(CompetitionMatch $match): bool
    {
        return CompetitionMatch::query()->where('home_source_match_id', $match->getKey())
            ->orWhere('away_source_match_id', $match->getKey())->exists();
    }

    private function hasNonCancelledDependents(CompetitionMatch $match): bool
    {
        return CompetitionMatch::query()->where('status', '!=', CompetitionMatchStatus::Cancelled->value)
            ->where(function (Builder $query) use ($match): void {
                $query->where('home_source_match_id', $match->getKey())->orWhere('away_source_match_id', $match->getKey());
            })->exists();
    }

    private function authorize(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('matches.manage')) {
            abort(403);
        }
    }

    private function authorizeOperational(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('match-events.manage')) {
            abort(403);
        }
    }
}
