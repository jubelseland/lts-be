<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\MatchResultStatus;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\LtsUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records and clears the order an organiser decided by draw for teams that stay level on every standings criterion.
 */
class CompetitionStandingOverrideService
{
    public function __construct(private readonly StandingsService $standings) {}

    /** @param list<string> $orderedEntryIds */
    public function decide(CompetitionStanding $row, array $orderedEntryIds, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($row, $orderedEntryIds, $actor): void {
            $current = $this->freshRow($row);
            $category = $this->assertEditable($current);

            if ($this->awaitsResults($category, $current->competition_group_id)) {
                throw ValidationException::withMessages(['order' => 'Tunggu semua pertandingan punya hasil resmi sebelum mengundi.']);
            }

            if ($current->tie_group === null) {
                throw ValidationException::withMessages(['order' => 'Tim ini tidak sedang seri.']);
            }

            $tiedEntryIds = $this->tiedGroupRows($current)->pluck('competition_entry_id')->map(fn (mixed $id): string => (string) $id)->all();
            $sortedRequest = $orderedEntryIds;
            $sortedTied = $tiedEntryIds;
            sort($sortedRequest);
            sort($sortedTied);

            if ($sortedRequest !== $sortedTied) {
                throw ValidationException::withMessages(['order' => 'Urutan harus memuat semua tim yang seri, masing-masing satu kali.']);
            }

            $this->scopedOverrides($category, $current->competition_group_id)->whereIn('competition_entry_id', $tiedEntryIds)->delete();

            foreach (array_values($orderedEntryIds) as $index => $entryId) {
                CompetitionStandingOverride::query()->create([
                    'competition_category_id' => $category->getKey(),
                    'competition_group_id' => $current->competition_group_id,
                    'competition_entry_id' => $entryId,
                    'position' => $index + 1,
                    'decided_by_lts_user_id' => $actor->getKey(),
                ]);
            }

            $this->rebuild($category, $current->competition_group_id);
        });
    }

    public function clear(CompetitionStanding $row, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($row): void {
            $current = $this->freshRow($row);
            $category = $this->assertEditable($current);

            if ($current->tie_group === null) {
                throw ValidationException::withMessages(['order' => 'Tim ini tidak sedang seri.']);
            }

            $tiedEntryIds = $this->tiedGroupRows($current)->pluck('competition_entry_id')->all();
            $this->scopedOverrides($category, $current->competition_group_id)->whereIn('competition_entry_id', $tiedEntryIds)->delete();

            $this->rebuild($category, $current->competition_group_id);
        });
    }

    /**
     * Whether a league or group table can still change: a draw recorded now could silently apply to the final table.
     * Without a group this looks at every match of the first phase of the age group.
     */
    public function awaitsResults(CompetitionCategory $category, ?string $groupId = null): bool
    {
        $matches = CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_round_id')
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value)
            ->when($groupId !== null, fn (Builder $query) => $query->where('competition_group_id', $groupId));

        return (clone $matches)->doesntExist() || $matches
            ->where(fn (Builder $query) => $query
                ->where('status', '!=', CompetitionMatchStatus::Completed->value)
                ->orWhereDoesntHave('result', fn (Builder $result) => $result->where('status', MatchResultStatus::Confirmed->value)))
            ->exists();
    }

    /**
     * The standings rows that are level with the given row, in table order.
     *
     * @return Collection<int, CompetitionStanding>
     */
    public function tiedGroupRows(CompetitionStanding $row): Collection
    {
        $query = CompetitionStanding::query()
            ->where('competition_category_id', $row->competition_category_id)
            ->where('tie_group', $row->tie_group)
            ->with('entry');
        $row->competition_group_id === null
            ? $query->whereNull('competition_group_id')
            : $query->where('competition_group_id', $row->competition_group_id);

        return $query->orderBy('rank')->get();
    }

    private function freshRow(CompetitionStanding $row): CompetitionStanding
    {
        return CompetitionStanding::query()->findOrFail((string) $row->getKey());
    }

    private function assertEditable(CompetitionStanding $row): CompetitionCategory
    {
        $category = CompetitionCategory::query()->lockForUpdate()->with('competition')->findOrFail((string) $row->competition_category_id);

        if ($category->competition->status === CompetitionStatus::Completed) {
            throw ValidationException::withMessages(['order' => 'Kompetisi sudah selesai. Urutan klasemen tidak bisa diubah.']);
        }

        if ($category->isFinished()) {
            throw ValidationException::withMessages(['order' => 'Juara sudah ditetapkan. Buka kembali liga dulu sebelum mengubah urutan.']);
        }

        return $category;
    }

    /** @return Builder<CompetitionStandingOverride> */
    private function scopedOverrides(CompetitionCategory $category, ?string $groupId): Builder
    {
        $query = CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey());

        return $groupId === null ? $query->whereNull('competition_group_id') : $query->where('competition_group_id', $groupId);
    }

    private function rebuild(CompetitionCategory $category, ?string $groupId): void
    {
        if ($groupId === null) {
            $this->standings->rebuildCategory($category);

            return;
        }

        $this->standings->rebuildGroup(CompetitionGroup::query()->findOrFail($groupId));
    }

    private function authorize(LtsUser $actor): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('competitions.manage'), 403);
    }
}
