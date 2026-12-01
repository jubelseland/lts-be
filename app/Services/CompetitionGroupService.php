<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionGroupEntry;
use App\Models\LtsUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionGroupService
{
    public function create(CompetitionCategory $category, string $name, ?int $maxEntries, int $sortOrder, LtsUser $actor): CompetitionGroup
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionGroup => DB::transaction(function () use ($category, $name, $sortOrder): CompetitionGroup {
            [$competition, $lockedCategory] = $this->lockCategoryContext($category);
            $this->ensureStructureEditable($competition);
            $this->validateGroupValues($name, $sortOrder);

            $group = new CompetitionGroup([
                'competition_category_id' => $lockedCategory->getKey(),
                'name' => $name,
                'max_entries' => null,
                'sort_order' => $sortOrder,
            ]);
            $group->save();

            return $group;
        }));
    }

    public function update(CompetitionGroup $group, string $name, ?int $maxEntries, int $sortOrder, LtsUser $actor): CompetitionGroup
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionGroup => DB::transaction(function () use ($group, $name, $sortOrder): CompetitionGroup {
            $categoryId = (string) CompetitionGroup::query()->whereKey($group->getKey())->valueOrFail('competition_category_id');
            [$competition, $category] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($categoryId)->firstOrFail());
            $this->ensureStructureEditable($competition);
            $lockedGroup = CompetitionGroup::query()->lockForUpdate()->whereKey($group->getKey())->firstOrFail();
            $this->validateGroupValues($name, $sortOrder);

            $lockedGroup->fill([
                'competition_category_id' => $category->getKey(),
                'name' => $name,
                'max_entries' => null,
                'sort_order' => $sortOrder,
            ])->save();

            return $lockedGroup;
        }));
    }

    public function delete(CompetitionGroup $group, LtsUser $actor): void
    {
        $this->authorizeManage($actor);

        DB::transaction(function () use ($group): void {
            $categoryId = (string) CompetitionGroup::query()->whereKey($group->getKey())->valueOrFail('competition_category_id');
            [$competition] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($categoryId)->firstOrFail());
            $this->ensureStructureEditable($competition);
            $lockedGroup = CompetitionGroup::query()->lockForUpdate()->whereKey($group->getKey())->firstOrFail();

            if ($lockedGroup->groupEntries()->exists()) {
                throw ValidationException::withMessages(['group' => 'Grup dengan peserta tidak dapat dihapus.']);
            }

            $lockedGroup->delete();
        });
    }

    public function assign(CompetitionGroup $group, CompetitionEntry $entry, ?int $seedNumber, LtsUser $actor, int $sortOrder = 0): CompetitionGroupEntry
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionGroupEntry => DB::transaction(function () use ($group, $entry, $seedNumber, $sortOrder): CompetitionGroupEntry {
            $lockedEntry = CompetitionEntry::query()->lockForUpdate()->whereKey((string) $entry->getKey())->firstOrFail();
            [$competition, $category] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($lockedEntry->competition_category_id)->firstOrFail());
            $lockedGroup = CompetitionGroup::query()->lockForUpdate()->whereKey($group->getKey())->firstOrFail();

            $this->ensureRegistration($competition);
            $this->ensureApproved($lockedEntry);
            $this->ensureGroupCategory($lockedGroup, $category);
            $this->validateAssignmentValues($seedNumber, $sortOrder);

            $assignment = new CompetitionGroupEntry([
                'competition_entry_id' => $lockedEntry->getKey(),
                'seed_number' => $seedNumber,
                'sort_order' => $sortOrder,
            ]);
            $assignment->competition_group_id = $lockedGroup->getKey();
            $assignment->authorizeAssignmentMutation();
            $assignment->save();

            return $assignment;
        }));
    }

    public function updateAssignment(CompetitionGroupEntry $assignment, ?int $seedNumber, int $sortOrder, LtsUser $actor): CompetitionGroupEntry
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionGroupEntry => DB::transaction(function () use ($assignment, $seedNumber, $sortOrder): CompetitionGroupEntry {
            $entryId = (string) CompetitionGroupEntry::query()->whereKey($assignment->getKey())->valueOrFail('competition_entry_id');
            $lockedEntry = CompetitionEntry::query()->lockForUpdate()->whereKey($entryId)->firstOrFail();
            [$competition] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($lockedEntry->competition_category_id)->firstOrFail());
            $assignmentGroupId = (string) CompetitionGroupEntry::query()->whereKey($assignment->getKey())->valueOrFail('competition_group_id');
            CompetitionGroup::query()->lockForUpdate()->whereKey($assignmentGroupId)->firstOrFail();
            $lockedAssignment = CompetitionGroupEntry::query()->lockForUpdate()->whereKey($assignment->getKey())->firstOrFail();

            $this->ensureRegistration($competition);
            $this->ensureApproved($lockedEntry);
            $this->validateAssignmentValues($seedNumber, $sortOrder);
            $lockedAssignment->fill(['seed_number' => $seedNumber, 'sort_order' => $sortOrder]);
            $lockedAssignment->authorizeAssignmentMutation();
            $lockedAssignment->save();

            return $lockedAssignment;
        }));
    }

    public function removeAssignment(CompetitionGroupEntry $assignment, LtsUser $actor): void
    {
        $this->authorizeManage($actor);

        DB::transaction(fn (): int => $this->removeAssignmentForRegistration($assignment));
    }

    /**
     * Remove an approved participant's group assignment during the enclosing withdrawal transaction.
     */
    public function removeForApprovedEntryWithdrawal(CompetitionEntry $entry, Competition $competition): void
    {
        $assignmentGroupId = CompetitionGroupEntry::query()->where('competition_entry_id', $entry->getKey())->value('competition_group_id');

        if ($assignmentGroupId === null) {
            return;
        }

        CompetitionGroup::query()->lockForUpdate()->whereKey($assignmentGroupId)->firstOrFail();

        if ($competition->status !== CompetitionStatus::Registration || $entry->status !== CompetitionEntryStatus::Approved) {
            throw ValidationException::withMessages(['assignment' => 'Penetapan peserta hanya dapat dilepas saat peserta disetujui dalam masa pendaftaran.']);
        }

        DB::table('competition_group_entries')->where('competition_entry_id', $entry->getKey())->delete();
    }

    private function removeAssignmentForRegistration(CompetitionGroupEntry $assignment): int
    {
        $entryId = (string) CompetitionGroupEntry::query()->whereKey($assignment->getKey())->valueOrFail('competition_entry_id');
        $entry = CompetitionEntry::query()->lockForUpdate()->whereKey($entryId)->firstOrFail();
        [$competition] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($entry->competition_category_id)->firstOrFail());
        $groupId = (string) CompetitionGroupEntry::query()->whereKey($assignment->getKey())->valueOrFail('competition_group_id');
        CompetitionGroup::query()->lockForUpdate()->whereKey($groupId)->firstOrFail();
        $lockedAssignment = CompetitionGroupEntry::query()->lockForUpdate()->whereKey($assignment->getKey())->firstOrFail();

        $this->ensureRegistration($competition);
        $this->ensureApproved($entry);

        return DB::table('competition_group_entries')->where('id', $lockedAssignment->getKey())->delete();
    }

    /** @return array{Competition, CompetitionCategory} */
    private function lockCategoryContext(CompetitionCategory $category): array
    {
        $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
        $competition = Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
        $lockedCategory = CompetitionCategory::query()->lockForUpdate()->whereKey((string) $category->getKey())->firstOrFail();

        return [$competition, $lockedCategory];
    }

    private function authorizeManage(LtsUser $actor): void
    {
        abort_unless($actor->hasPermission('competitions.manage'), 403);
    }

    private function ensureStructureEditable(Competition $competition): void
    {
        if (! in_array($competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
            throw ValidationException::withMessages(['competition' => 'Struktur kompetisi tidak dapat diubah setelah kompetisi dimulai.']);
        }
    }

    private function ensureRegistration(Competition $competition): void
    {
        if ($competition->status !== CompetitionStatus::Registration) {
            throw ValidationException::withMessages(['competition' => 'Penetapan peserta hanya dapat diubah selama masa pendaftaran.']);
        }
    }

    private function ensureApproved(CompetitionEntry $entry): void
    {
        if ($entry->status !== CompetitionEntryStatus::Approved) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Hanya peserta yang disetujui yang dapat dimasukkan ke grup.']);
        }
    }

    private function ensureGroupCategory(CompetitionGroup $group, CompetitionCategory $category): void
    {
        if ($group->competition_category_id !== $category->getKey()) {
            throw ValidationException::withMessages(['competition_entry_id' => 'Peserta harus berasal dari kategori grup yang sama.']);
        }
    }

    private function validateGroupValues(string $name, int $sortOrder): void
    {
        if (blank(trim($name))) {
            throw ValidationException::withMessages(['name' => 'Nama grup wajib diisi.']);
        }

        if ($sortOrder < 0) {
            throw ValidationException::withMessages(['sort_order' => 'Urutan grup tidak boleh negatif.']);
        }
    }

    private function validateAssignmentValues(?int $seedNumber, int $sortOrder): void
    {
        if ($seedNumber !== null && $seedNumber < 1) {
            throw ValidationException::withMessages(['seed_number' => 'Unggulan harus lebih besar dari nol.']);
        }

        if ($sortOrder < 0) {
            throw ValidationException::withMessages(['sort_order' => 'Urutan peserta tidak boleh negatif.']);
        }
    }

    /**
     * @template TResult of CompetitionGroup|CompetitionGroupEntry
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    private function translateDuplicate(callable $callback): CompetitionGroup | CompetitionGroupEntry
    {
        try {
            return $callback();
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'competition_groups_category_name_unique')
                || str_contains($exception->getMessage(), 'competition_groups.competition_category_id, competition_groups.normalized_name')) {
                throw ValidationException::withMessages(['name' => 'Nama grup sudah digunakan dalam kategori ini.']);
            }

            if (str_contains($exception->getMessage(), 'competition_group_entries_entry_unique')
                || str_contains($exception->getMessage(), 'competition_group_entries.competition_entry_id')) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Peserta sudah ditetapkan pada grup lain.']);
            }

            if (str_contains($exception->getMessage(), 'competition_group_entries_group_seed_unique')
                || str_contains($exception->getMessage(), 'competition_group_entries.competition_group_id, competition_group_entries.seed_number')) {
                throw ValidationException::withMessages(['seed_number' => 'Nomor unggulan sudah digunakan dalam grup ini.']);
            }

            throw $exception;
        }
    }
}
