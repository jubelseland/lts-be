<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class CompetitionCategoryEntryCapacity
{
    public const MAX_SSB_PER_CATEGORY = 8;

    public function registeredSsbCount(CompetitionCategory $category, ?CompetitionEntry $exceptEntry = null): int
    {
        return $this->activeEntriesQuery($category, $exceptEntry)
            ->distinct()
            ->count('tenant_id');
    }

    public function hasAvailableSlots(CompetitionCategory $category): bool
    {
        return $this->registeredSsbCount($category) < $this->limitFor($category);
    }

    public function limitFor(CompetitionCategory $category): int
    {
        return min(self::MAX_SSB_PER_CATEGORY, $category->team_limit ?? self::MAX_SSB_PER_CATEGORY);
    }

    public function assertSsbCanBeAssigned(
        CompetitionCategory $category,
        string $tenantId,
        ?CompetitionEntry $exceptEntry = null,
    ): void {
        if ($this->activeEntriesQuery($category, $exceptEntry)->where('tenant_id', $tenantId)->exists()) {
            throw ValidationException::withMessages([
                'tenant_id' => 'SSB ini sudah terdaftar pada kategori kompetisi tersebut.',
            ]);
        }

        if ($this->registeredSsbCount($category, $exceptEntry) >= $this->limitFor($category)) {
            throw ValidationException::withMessages([
                'competition_category_id' => 'Kuota SSB untuk kategori ini sudah penuh.',
            ]);
        }
    }

    /**
     * @return Builder<CompetitionEntry>
     */
    private function activeEntriesQuery(CompetitionCategory $category, ?CompetitionEntry $exceptEntry = null): Builder
    {
        return CompetitionEntry::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNotIn('status', [
                CompetitionEntryStatus::Rejected->value,
                CompetitionEntryStatus::Withdrawn->value,
            ])
            ->when($exceptEntry, fn (Builder $query): Builder => $query->whereKeyNot($exceptEntry->getKey()));
    }
}
