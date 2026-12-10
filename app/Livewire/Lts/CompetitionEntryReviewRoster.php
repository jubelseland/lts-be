<?php

namespace App\Livewire\Lts;

use App\Enums\CompetitionRosterStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class CompetitionEntryReviewRoster extends Component
{
    use WithPagination;

    public string $entryId;

    public function mount(string $entryId): void
    {
        $this->entryId = $entryId;
        $this->authorizeEntry();
    }

    public function render(): View
    {
        $entry = CompetitionEntry::query()->findOrFail($this->entryId);
        abort_unless(CompetitionEntryResource::canView($entry), 403);

        return view('livewire.lts.competition-entry-review-roster', [
            'rosters' => $this->rosterQuery()
                ->with('student')
                ->orderBy('created_at')
                ->orderBy('id')
                ->paginate(10, ['*'], 'rosterPage'),
            'totalStudents' => $this->rosterQuery()->count(),
        ]);
    }

    private function authorizeEntry(): void
    {
        $entry = CompetitionEntry::query()->findOrFail($this->entryId);
        abort_unless(CompetitionEntryResource::canView($entry), 403);
    }

    /** @return Builder<CompetitionRoster> */
    private function rosterQuery(): Builder
    {
        return CompetitionRoster::query()
            ->where('competition_entry_id', $this->entryId)
            ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified]);
    }
}
