<?php

namespace App\Services;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionLeagueScheduleService
{
    public function __construct(
        private readonly CompetitionMatchService $matches,
        private readonly StandingsService $standings,
        private readonly CompetitionGroupQualificationService $groupQualification,
    ) {}

    public function generate(CompetitionCategory $category, LtsUser $actor): int
    {
        abort_unless($actor->is_active && $actor->hasPermission('matches.manage'), 403);

        return DB::transaction(function () use ($category, $actor): int {
            $categoryId = (string) $category->getKey();
            $competitionId = (string) CompetitionCategory::query()->whereKey($categoryId)->valueOrFail('competition_id');
            Competition::query()->lockForUpdate()->findOrFail($competitionId);
            $category = CompetitionCategory::query()->lockForUpdate()
                ->with(['competition', 'competitionTemplate', 'phaseTemplate', 'groups.groupEntries.entry'])
                ->findOrFail($categoryId);

            $isGroupStage = $category->format() === CompetitionCategoryFormat::GroupKnockout;

            if ($category->competition->type !== CompetitionType::League && ! $isGroupStage) {
                throw ValidationException::withMessages(['competition' => 'Jadwal otomatis ini hanya tersedia untuk kompetisi Liga atau CUP dengan fase grup.']);
            }

            if (! $category->is_active) {
                throw ValidationException::withMessages(['competition_category_id' => 'Kelompok usia ini sedang tidak aktif.']);
            }

            if (! in_array($category->competition->status, [CompetitionStatus::Registration, CompetitionStatus::Active], true)) {
                throw ValidationException::withMessages(['competition' => 'Jadwal hanya dapat dibuat saat kompetisi berada pada masa pendaftaran atau berjalan.']);
            }

            $scheduleTemplate = $category->scheduleTemplate();
            $format = $scheduleTemplate?->format;
            if (! in_array($format, [CompetitionTemplateFormat::LeagueSingleRound, CompetitionTemplateFormat::LeagueHomeAway], true)) {
                throw ValidationException::withMessages(['competition_template_id' => 'Pilih dulu apakah tim bertemu satu putaran atau kandang-tandang.']);
            }

            if (! $scheduleTemplate?->is_active) {
                throw ValidationException::withMessages(['competition_template_id' => 'Format pertandingan yang dipilih sedang tidak aktif.']);
            }

            if ($isGroupStage) {
                if ($category->groups->isEmpty()) {
                    throw ValidationException::withMessages(['groups' => 'Buat grup dulu sebelum membuat jadwal fase grup.']);
                }

                $structureBlocker = $this->groupQualification->structureBlocker($category);

                if ($structureBlocker !== null) {
                    throw ValidationException::withMessages(['groups' => "Perbaiki pembagian grup sebelum membuat jadwal: {$structureBlocker}"]);
                }
            }

            if (CompetitionMatch::query()->where('competition_category_id', $categoryId)->exists()) {
                throw ValidationException::withMessages(['matches' => 'Jadwal kategori ini sudah memiliki pertandingan. Hapus atau selesaikan jadwal yang ada sebelum membuat jadwal baru.']);
            }

            $approvedEntryIds = CompetitionEntry::query()->approved()
                ->where('competition_category_id', $categoryId)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id): string => (string) $id)
                ->all();

            if (count($approvedEntryIds) < 2) {
                throw ValidationException::withMessages(['participants' => 'Minimal dua tim harus disetujui sebelum jadwal Liga dibuat.']);
            }

            $scopes = $this->participantScopes($category, $approvedEntryIds);
            $matchNumber = 1;
            $created = 0;
            $doubleRound = $format === CompetitionTemplateFormat::LeagueHomeAway;

            foreach ($scopes as $scope) {
                $rounds = $this->roundRobinRounds($scope['entry_ids']);
                $legs = $doubleRound ? 2 : 1;

                for ($leg = 0; $leg < $legs; $leg++) {
                    foreach ($rounds as $roundIndex => $roundFixtures) {
                        $matchday = ($leg * count($rounds)) + $roundIndex + 1;

                        foreach ($roundFixtures as $fixture) {
                            $homeEntryId = $leg === 0 ? $fixture['home_entry_id'] : $fixture['away_entry_id'];
                            $awayEntryId = $leg === 0 ? $fixture['away_entry_id'] : $fixture['home_entry_id'];

                            $this->matches->createDraft(
                                $category,
                                $matchNumber++,
                                $scope['group'],
                                null,
                                ['source_type' => 'direct', 'entry_id' => $homeEntryId],
                                ['source_type' => 'direct', 'entry_id' => $awayEntryId],
                                $actor,
                                matchday: $matchday,
                            );
                            $created++;
                        }
                    }
                }
            }

            if ($category->groups->isEmpty()) {
                $this->standings->rebuildCategory($category);
            } else {
                foreach ($category->groups as $group) {
                    $this->standings->rebuildGroup($group);
                }
            }

            return $created;
        }, 3);
    }

    /** @param list<string> $approvedEntryIds
     * @return list<array{group: CompetitionGroup|null, entry_ids: list<string>}>
     */
    private function participantScopes(CompetitionCategory $category, array $approvedEntryIds): array
    {
        $groups = $category->groups;

        if ($groups->isEmpty()) {
            return [['group' => null, 'entry_ids' => $approvedEntryIds]];
        }

        $scopes = [];
        $assignedEntryIds = [];

        foreach ($groups as $group) {
            $entryIds = $group->groupEntries
                ->filter(fn ($assignment): bool => $assignment->entry?->status === CompetitionEntryStatus::Approved)
                ->map(fn ($assignment): string => (string) $assignment->competition_entry_id)
                ->values()
                ->all();

            if (count($entryIds) < 2) {
                throw ValidationException::withMessages([
                    'groups' => "Grup {$group->name} harus memiliki minimal dua tim disetujui.",
                ]);
            }

            $assignedEntryIds = [...$assignedEntryIds, ...$entryIds];
            $scopes[] = ['group' => $group, 'entry_ids' => $entryIds];
        }

        if (count(array_unique($assignedEntryIds)) !== count($approvedEntryIds)
            || array_diff($approvedEntryIds, $assignedEntryIds) !== []) {
            throw ValidationException::withMessages([
                'groups' => 'Tempatkan semua tim disetujui ke grup sebelum membuat jadwal Liga.',
            ]);
        }

        return $scopes;
    }

    /** @param list<string> $entryIds
     * @return list<list<array{home_entry_id: string, away_entry_id: string}>>
     */
    private function roundRobinRounds(array $entryIds): array
    {
        $participants = array_values($entryIds);
        if (count($participants) % 2 !== 0) {
            $participants[] = null;
        }

        $roundCount = count($participants) - 1;
        $rounds = [];

        for ($roundIndex = 0; $roundIndex < $roundCount; $roundIndex++) {
            $fixtures = [];
            $pairCount = (int) (count($participants) / 2);

            for ($pairIndex = 0; $pairIndex < $pairCount; $pairIndex++) {
                $homeEntryId = $participants[$pairIndex];
                $awayEntryId = $participants[count($participants) - 1 - $pairIndex];

                if ($homeEntryId === null || $awayEntryId === null) {
                    continue;
                }

                if (($roundIndex + $pairIndex) % 2 !== 0) {
                    [$homeEntryId, $awayEntryId] = [$awayEntryId, $homeEntryId];
                }

                $fixtures[] = [
                    'home_entry_id' => $homeEntryId,
                    'away_entry_id' => $awayEntryId,
                ];
            }

            $rounds[] = $fixtures;
            $fixedParticipant = array_shift($participants);
            $lastParticipant = array_pop($participants);
            array_unshift($participants, $lastParticipant);
            array_unshift($participants, $fixedParticipant);
        }

        return $rounds;
    }
}
