<?php

namespace App\Services;

use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionRound;
use App\Models\LtsUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionRoundService
{
    public function create(CompetitionCategory $category, string $name, ?string $code, CompetitionRoundKind $kind, int $sortOrder, ?int $expectedParticipants, LtsUser $actor): CompetitionRound
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionRound => DB::transaction(function () use ($category, $name, $kind, $sortOrder): CompetitionRound {
            [$competition, $lockedCategory] = $this->lockCategoryContext($category);
            $this->ensureEditable($competition);
            $this->validateValues($name, $sortOrder);
            $round = new CompetitionRound([
                'competition_category_id' => $lockedCategory->getKey(),
                'name' => $name,
                'code' => null,
                'kind' => $kind,
                'sort_order' => $sortOrder,
                'expected_participants' => null,
            ]);
            $round->save();

            return $round;
        }));
    }

    public function update(CompetitionRound $round, CompetitionCategory $category, string $name, ?string $code, CompetitionRoundKind $kind, int $sortOrder, ?int $expectedParticipants, LtsUser $actor): CompetitionRound
    {
        $this->authorizeManage($actor);

        return $this->translateDuplicate(fn (): CompetitionRound => DB::transaction(function () use ($round, $category, $name, $kind, $sortOrder): CompetitionRound {
            [$competition, $lockedCategory] = $this->lockCategoryContext($category);
            $this->ensureEditable($competition);
            $lockedRound = CompetitionRound::query()->lockForUpdate()->whereKey($round->getKey())->firstOrFail();
            $currentCompetitionId = $lockedRound->category()->value('competition_id');

            if ($currentCompetitionId !== $competition->getKey()) {
                throw ValidationException::withMessages(['competition_category_id' => 'Babak harus tetap berada dalam kompetisi yang sama.']);
            }

            $this->validateValues($name, $sortOrder);
            $lockedRound->fill([
                'competition_category_id' => $lockedCategory->getKey(),
                'name' => $name,
                'code' => null,
                'kind' => $kind,
                'sort_order' => $sortOrder,
                'expected_participants' => null,
            ])->save();

            return $lockedRound;
        }));
    }

    public function delete(CompetitionRound $round, LtsUser $actor): void
    {
        $this->authorizeManage($actor);

        DB::transaction(function () use ($round): void {
            $categoryId = (string) CompetitionRound::query()->whereKey($round->getKey())->valueOrFail('competition_category_id');
            [$competition] = $this->lockCategoryContext(CompetitionCategory::query()->whereKey($categoryId)->firstOrFail());
            $this->ensureEditable($competition);
            CompetitionRound::query()->lockForUpdate()->whereKey($round->getKey())->firstOrFail()->delete();
        });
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

    private function ensureEditable(Competition $competition): void
    {
        if (! in_array($competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
            throw ValidationException::withMessages(['round' => 'Babak hanya dapat dikelola sebelum kompetisi dimulai.']);
        }
    }

    private function validateValues(string $name, int $sortOrder): void
    {
        if (blank(trim($name))) {
            throw ValidationException::withMessages(['name' => 'Nama babak wajib diisi.']);
        }

        if ($sortOrder < 0) {
            throw ValidationException::withMessages(['sort_order' => 'Urutan babak tidak boleh negatif.']);
        }

    }

    /** @param callable(): CompetitionRound $callback */
    private function translateDuplicate(callable $callback): CompetitionRound
    {
        try {
            return $callback();
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'competition_rounds_category_name_unique')
                || str_contains($exception->getMessage(), 'competition_rounds.competition_category_id, competition_rounds.normalized_name')) {
                throw ValidationException::withMessages(['name' => 'Nama babak sudah digunakan dalam kategori ini.']);
            }

            if (str_contains($exception->getMessage(), 'competition_rounds_category_code_unique')
                || str_contains($exception->getMessage(), 'competition_rounds.competition_category_id, competition_rounds.normalized_code')) {
                throw ValidationException::withMessages(['code' => 'Kode babak sudah digunakan dalam kategori ini.']);
            }

            throw $exception;
        }
    }
}
