<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FriendlyMatchService
{
    public function __construct(private readonly CompetitionMatchService $matches) {}

    public function create(
        Competition $competition,
        CompetitionCategory $category,
        CompetitionEntry $home,
        CompetitionEntry $away,
        int $matchNumber,
        LtsUser $actor,
        mixed $kickoffAt = null,
        ?Venue $venue = null,
        ?string $notes = null,
    ): CompetitionMatch {
        $this->authorizeManage($actor);

        return DB::transaction(function () use ($competition, $category, $home, $away, $matchNumber, $actor, $kickoffAt, $venue, $notes): CompetitionMatch {
            $lockedCompetition = Competition::query()->lockForUpdate()->findOrFail($competition->getKey());
            $lockedCategory = CompetitionCategory::query()->where('competition_id', $lockedCompetition->getKey())
                ->lockForUpdate()->whereKey($category->getKey())->firstOrFail();

            if ($lockedCompetition->type !== CompetitionType::Friendly) {
                throw ValidationException::withMessages(['competition_id' => 'Laga persahabatan hanya dapat dibuat pada Kompetisi Persahabatan.']);
            }

            if (! in_array($lockedCompetition->status, [CompetitionStatus::Registration, CompetitionStatus::Active], true)) {
                throw ValidationException::withMessages(['competition_id' => 'Kompetisi belum berada pada tahap yang menerima pertandingan.']);
            }

            if ($home->is($away)) {
                throw ValidationException::withMessages(['away_entry_id' => 'Peserta kandang dan tandang harus berbeda.']);
            }

            $entries = CompetitionEntry::query()->where('competition_category_id', $lockedCategory->getKey())
                ->whereIn('id', [$home->getKey(), $away->getKey()])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedHome = $entries->get($home->getKey());
            $lockedAway = $entries->get($away->getKey());

            if ($lockedHome === null || $lockedAway === null
                || $lockedHome->status !== CompetitionEntryStatus::Approved
                || $lockedAway->status !== CompetitionEntryStatus::Approved) {
                throw ValidationException::withMessages(['participants' => 'Kedua peserta harus merupakan pendaftaran yang disetujui pada kategori terpilih.']);
            }

            $lockedVenue = $venue === null ? null : Venue::query()->lockForUpdate()->findOrFail($venue->getKey());

            if ($lockedVenue !== null && ! $lockedVenue->is_active) {
                throw ValidationException::withMessages(['venue_id' => 'Venue tidak aktif.']);
            }

            return $this->matches->createDraft(
                $lockedCategory,
                $matchNumber,
                null,
                null,
                ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => (string) $lockedHome->getKey()],
                ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => (string) $lockedAway->getKey()],
                $actor,
                $kickoffAt,
                $lockedVenue,
                null,
                $notes,
            );
        });
    }

    private function authorizeManage(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('matches.manage')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk membuat pertandingan.');
        }
    }
}
