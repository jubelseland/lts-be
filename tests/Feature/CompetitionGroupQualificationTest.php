<?php

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionGroupQualificationService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function qualService(): CompetitionGroupQualificationService
{
    return app(CompetitionGroupQualificationService::class);
}

function qualActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function qualCategoryWithoutGroups(): CompetitionCategory
{
    return CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::Tournament]))->create([
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => 8,
        'uses_group_stage' => true,
        'knockout_qualifier_count' => 4,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
    ]);
}

/** @return list<string> */
function qualNames(CompetitionCategory $category): array
{
    return qualService()->qualifiers($category)->map(fn (array $qualifier): string => $qualifier['entry']->display_name)->all();
}

test('twelve teams in three groups with eight qualifiers send two per group and the two best third placed', function (): void {
    [$category] = groupCupBuild([4, 4, 4], 8, [
        'A:3-4' => [3, 0],
        'B:3-4' => [2, 0],
        'C:3-4' => [1, 0],
    ]);

    $qualifiers = qualService()->qualifiers($category);

    expect(qualService()->quotaSplit($category)->describe())->toBe('2 teratas tiap grup + 2 peringkat 3 terbaik')
        ->and($qualifiers)->toHaveCount(8)
        ->and(array_slice(qualNames($category), 0, 6))->toEqualCanonicalizing(['A1', 'B1', 'C1', 'A2', 'B2', 'C2'])
        ->and(array_slice(qualNames($category), 6))->toBe(['A3', 'B3'])
        ->and($qualifiers[6]['reason'])->toBe('Peringkat 3 terbaik (Grup A)')
        ->and($qualifiers[0]['reason'])->toStartWith('Juara Grup')
        ->and($qualifiers->pluck('advances_directly')->unique()->all())->toBe([false])
        ->and($qualifiers->pluck('rank')->all())->toBe([1, 2, 3, 4, 5, 6, 7, 8]);
});

test('winners are ordered by the cross group comparison', function (): void {
    [$category] = groupCupBuild([3, 3, 3], 3, [
        'A:1-2' => [2, 0], 'A:1-3' => [2, 0],
        'B:1-2' => [4, 0], 'B:1-3' => [4, 0],
        'C:1-2' => [1, 0], 'C:1-3' => [1, 0],
    ]);

    expect(qualNames($category))->toBe(['B1', 'A1', 'C1']);
});

test('six qualifiers from two groups of four need no best ranked remainder', function (): void {
    [$category] = groupCupBuild([4, 4], 6);

    $qualifiers = qualService()->qualifiers($category);

    expect($qualifiers)->toHaveCount(6)
        ->and($qualifiers->pluck('advances_directly')->all())->toBe([true, true, false, false, false, false])
        ->and(qualService()->quotaSplit($category)->bestRanked)->toBe(0);
});

test('results against the last placed team of a larger group are not counted', function (): void {
    [$category] = groupCupBuild([4, 3], 3, ['A:2-4' => [5, 0]]);

    $rows = qualService()->comparableRows($category, 2);
    $byName = $rows->keyBy(fn (array $row): string => $row['entry']->display_name);

    expect($byName['A2']['points'])->toBe(3)
        ->and($byName['A2']['goal_difference'])->toBe(0)
        ->and($byName['A2']['goals_for'])->toBe(1)
        ->and($byName['B2']['points'])->toBe(3)
        ->and($byName['B2']['goal_difference'])->toBe(0)
        ->and($byName['B2']['goals_for'])->toBe(1);
});

test('group sizes that differ by more than one block the quota split with a remainder', function (): void {
    [$category] = groupCupBuild([5, 3], 3);

    expect(qualService()->structureBlocker($category))
        ->toBe('Ukuran grup berbeda lebih dari 1 tim, sehingga peringkat 2 terbaik antar grup tidak bisa dibandingkan adil. Ratakan isi grup.');

    CompetitionCategory::query()->whereKey($category->getKey())->update(['knockout_qualifier_count' => 4]);

    expect(qualService()->structureBlocker($category->refresh()))->toBeNull();
});

test('the structure blockers are reported in order', function (): void {
    [$category] = groupCupBuild([3, 3, 3], 8);
    $service = qualService();

    expect($service->structureBlocker($category))->toBeNull();

    CompetitionCategory::query()->whereKey($category->getKey())->update(['knockout_qualifier_count' => 2]);
    expect($service->structureBlocker($category->refresh()))
        ->toBe('Jumlah tim lolos (2) kurang dari jumlah grup (3). Setiap grup mengirim minimal juaranya.');

    CompetitionCategory::query()->whereKey($category->getKey())->update(['knockout_qualifier_count' => 10]);
    expect($service->structureBlocker($category->refresh()))
        ->toBe('Grup A hanya punya 3 tim, kurang dari 4 yang dibutuhkan untuk pembagian kuota (3 teratas tiap grup + 1 peringkat 4 terbaik).');

    CompetitionEntry::factory()->create(['competition_category_id' => $category->getKey(), 'display_name' => 'Z']);
    CompetitionEntry::query()->where('display_name', 'Z')->update(['status' => 'approved']);
    expect($service->structureBlocker($category->refresh()))->toBe('Masih ada tim disetujui yang belum masuk grup.');

    expect($service->structureBlocker(qualCategoryWithoutGroups()))->toBe('Buat grup dulu sebelum membuat jadwal atau menutup fase grup.');
});

test('a tie inside a group across the qualification line blocks closing', function (): void {
    [$category, $entries] = groupCupBuild([4, 4], 4, [
        'A:1-2' => [1, 0], 'A:1-3' => [1, 0], 'A:1-4' => [1, 0],
        'A:2-3' => [0, 0], 'A:2-4' => [1, 0], 'A:3-4' => [1, 0],
    ]);
    $service = qualService();

    expect(CompetitionStanding::query()->where('competition_entry_id', $entries['A2']->getKey())->value('is_tied'))->toBeTrue()
        ->and($service->lineBlocker($category))
        ->toBe('A2 dan A3 (Grup A) nilainya sama persis di peringkat 2 dan 3. Undi dulu, lalu klik "Putuskan urutan Grup A".');

    $row = CompetitionStanding::query()->where('competition_entry_id', $entries['A2']->getKey())->firstOrFail();
    $first = $entries['A2'];
    $second = $entries['A3'];
    app(CompetitionStandingOverrideService::class)->decide($row, [(string) $first->getKey(), (string) $second->getKey()], qualActor());

    expect($service->lineBlocker($category->refresh()))->toBeNull();
});

test('a tie between groups at the best ranked line blocks until it is decided', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    $service = qualService();

    expect($service->lineBlocker($category))
        ->toBe('A2 (Grup A) dan B2 (Grup B) nilainya sama persis, padahal jatah peringkat 2 terbaik tinggal 1. Undi dulu, lalu klik "Putuskan urutan peringkat 2 terbaik".')
        ->and($service->tiedAtBestRankedLine($category)->map(fn (CompetitionEntry $entry): string => $entry->display_name)->sort()->values()->all())
        ->toBe(['A2', 'B2']);

    $service->decideBestRanked($category, [(string) $entries['B2']->getKey(), (string) $entries['A2']->getKey()], qualActor());

    expect($service->lineBlocker($category->refresh()))->toBeNull()
        ->and(qualNames($category))->toBe(['A1', 'B1', 'B2']);
});

test('a tie between group winners does not block', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    expect(qualService()->lineBlocker($category))->toBeNull()
        ->and(qualService()->qualifiers($category))->toHaveCount(4);
});

test('a best ranked decision must list exactly the tied teams', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);

    expect(fn () => qualService()->decideBestRanked($category, [(string) $entries['A2']->getKey()], qualActor()))
        ->toThrow(ValidationException::class, 'Urutan harus memuat semua tim yang setara, masing-masing satu kali.');
});

test('only organisers can decide the best ranked order', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = LtsUser::factory()->create();

    expect(fn () => qualService()->decideBestRanked($category, [(string) $entries['A2']->getKey(), (string) $entries['B2']->getKey()], $viewer))
        ->toThrow(HttpException::class);
});

test('a decision cannot be made after the phase is closed', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    CompetitionCategory::query()->whereKey($category->getKey())->update(['group_phase_closed_at' => now()]);

    expect(fn () => qualService()->decideBestRanked($category->refresh(), [(string) $entries['A2']->getKey(), (string) $entries['B2']->getKey()], qualActor()))
        ->toThrow(ValidationException::class, 'Fase grup sudah ditutup. Buka kembali fase grup dulu sebelum mengubah urutan.');
});

test('a cleared decision falls back to the automatic order', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    $service = qualService();
    $service->decideBestRanked($category, [(string) $entries['B2']->getKey(), (string) $entries['A2']->getKey()], qualActor());

    expect(CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey())->whereNull('competition_group_id')->count())->toBe(2);

    $service->clearBestRankedDecision($category->refresh(), qualActor());

    expect(CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey())->whereNull('competition_group_id')->count())->toBe(0)
        ->and($service->lineBlocker($category->refresh()))->not->toBeNull();
});

test('a competition that is not running cannot take a best ranked decision', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Registration->value]);

    expect(fn () => qualService()->decideBestRanked($category->refresh(), [(string) $entries['A2']->getKey(), (string) $entries['B2']->getKey()], qualActor()))
        ->toThrow(ValidationException::class, 'Kompetisi harus sudah berjalan untuk memutuskan urutan.');
});
