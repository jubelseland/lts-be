<?php

namespace App\Services;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Jobs\AnnounceOpenCompetitionRegistration;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Support\CompetitionStartReadiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionLifecycleService
{
    public function transition(Competition $competition, CompetitionStatus $target): Competition
    {
        return DB::transaction(function () use ($competition, $target): Competition {
            $record = Competition::query()->lockForUpdate()->whereKey((string) $competition->getKey())->firstOrFail();

            if (! $record->status->canTransitionTo($target)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status kompetisi tidak diperbolehkan.']);
            }

            if ($record->type === CompetitionType::Tournament && $target === CompetitionStatus::Registration
                && (! $record->categories()->where('is_active', true)->exists()
                    || $record->categories()->where('is_active', true)->where(fn ($query) => $query->whereNull('competition_template_id')->orWhereNull('team_limit'))->exists())) {
                throw ValidationException::withMessages(['status' => 'Sebelum membuka pendaftaran CUP, tambahkan kelompok usia dan tentukan format pertandingan serta batas tim untuk setiap kelompok usia aktif.']);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active
                && ($blocker = $this->pendingEntriesBlocker($record)) !== null) {
                throw ValidationException::withMessages(['status' => $blocker]);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active
                && $record->type === CompetitionType::Tournament
                && $record->categories()->where('is_active', true)->where('uses_group_stage', false)
                    ->whereHas('entries', fn ($query) => $query->approved(), '>=', 2)
                    ->whereDoesntHave('bracket', fn ($query) => $query->where('status', CompetitionBracketStatus::Locked->value))
                    ->exists()) {
                throw ValidationException::withMessages(['status' => 'Kunci bagan CUP setiap kelompok usia aktif yang memiliki minimal dua tim disetujui sebelum kompetisi dimulai.']);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active
                && $record->type === CompetitionType::Tournament
                && $record->categories()->where('is_active', true)->where('uses_group_stage', true)
                    ->whereHas('entries', fn ($query) => $query->approved(), '>=', 2)
                    ->whereDoesntHave('groups')
                    ->exists()) {
                throw ValidationException::withMessages(['status' => 'Buat grup dan tempatkan semua tim ke grup untuk setiap kelompok usia dengan fase grup sebelum kompetisi dimulai.']);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active
                && ($blocker = $this->pendingRosterBlocker($record)) !== null) {
                throw ValidationException::withMessages(['status' => $blocker]);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active
                && $record->hasUnassignedApprovedEntriesInGroupedCategories()) {
                throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat dimulai selama ada peserta disetujui dalam kategori bergrup yang belum ditetapkan.']);
            }

            if ($record->status === CompetitionStatus::Registration && $target === CompetitionStatus::Active) {
                $this->ensureEveryAgeGroupHasSchedule($record);
            }

            if ($record->status === CompetitionStatus::Active && $target === CompetitionStatus::Completed
                && $record->hasMatchesWithoutConfirmedResults()) {
                throw ValidationException::withMessages(['status' => 'Kompetisi tidak dapat diselesaikan selama masih ada pertandingan aktif tanpa hasil resmi terkonfirmasi.']);
            }

            if ($record->status === CompetitionStatus::Active && $target === CompetitionStatus::Completed) {
                $this->ensureEveryAgeGroupHasChampion($record);
            }

            $record->status = $target;
            $record->authorizeLifecycleTransition();
            $record->save();

            if ($target === CompetitionStatus::Registration) {
                AnnounceOpenCompetitionRegistration::dispatch((string) $record->getKey())->afterCommit();
            } else {
                app(SsbWorkflowNotificationService::class)->competitionStatusChanged((string) $record->getKey());
            }

            return $record;
        });
    }

    public function pendingEntriesBlocker(Competition $competition): ?string
    {
        $hasPendingEntries = CompetitionEntry::query()
            ->whereIn('status', [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview])
            ->whereHas('category', fn (Builder $query): Builder => $query->where('competition_id', $competition->getKey()))
            ->exists();

        return $hasPendingEntries ? 'Kompetisi tidak dapat dimulai selama ada pendaftaran yang menunggu peninjauan.' : null;
    }

    public function pendingRosterBlocker(Competition $competition): ?string
    {
        return $competition->hasPendingRosterVerification()
            ? 'Kompetisi tidak dapat dimulai selama ada roster peserta yang menunggu verifikasi.'
            : null;
    }

    private function ensureEveryAgeGroupHasSchedule(Competition $competition): void
    {
        $unscheduled = app(CompetitionStartReadiness::class)->categories($competition)
            ->where('task', CompetitionStartReadiness::CREATE_SCHEDULE)
            ->map(fn (array $item): string => $item['category']->ageGroup->name);

        if ($unscheduled->isNotEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'Buat jadwal pertandingan setiap kelompok usia sebelum kompetisi dimulai: ' . $unscheduled->implode(', ') . '.',
            ]);
        }
    }

    private function ensureEveryAgeGroupHasChampion(Competition $competition): void
    {
        if (! in_array($competition->type, [CompetitionType::League, CompetitionType::Tournament], true)) {
            return;
        }

        $unfinishedNames = $competition->categories()
            ->where('is_active', true)
            ->whereNull('finished_at')
            ->whereHas('entries', fn ($query) => $query->approved(), '>=', 2)
            ->orderBy('sort_order')
            ->pluck('name');

        if ($unfinishedNames->isNotEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'Tetapkan juara setiap kelompok usia sebelum menyelesaikan kompetisi: ' . $unfinishedNames->implode(', ') . '.',
            ]);
        }
    }
}
