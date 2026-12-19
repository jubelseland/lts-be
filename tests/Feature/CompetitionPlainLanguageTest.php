<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Validation\ValidationException;

function plainActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/**
 * Builds a valid category, then overwrites columns with plain queries so the model's own checks do not interfere.
 *
 * @param  array<string, mixed>  $overrides
 */
function plainCategory(CompetitionType $type, CompetitionStatus $status, array $overrides = [], bool $activeTemplate = true): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $template = CompetitionTemplate::factory()->create([
        'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    if (! $activeTemplate) {
        CompetitionTemplate::query()->whereKey($template->getKey())->update(['is_active' => false]);
    }

    if ($overrides !== []) {
        CompetitionCategory::query()->whereKey($category->getKey())->update($overrides);
    }

    return $category->refresh();
}

function plainApprovedEntries(CompetitionCategory $category, int $count): void
{
    for ($index = 0; $index < $count; $index++) {
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => Tenant::factory()->create(['status' => 'active'])->getKey(),
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
    }
}

/** @return list<string> */
function plainMessages(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return collect($exception->errors())->flatten()->all();
    }

    return [];
}

test('opening cup registration without a match format explains it in plain words', function (): void {
    $category = plainCategory(CompetitionType::Tournament, CompetitionStatus::Draft, ['competition_template_id' => null]);

    $messages = plainMessages(fn () => app(CompetitionLifecycleService::class)
        ->transition($category->competition, CompetitionStatus::Registration));

    expect($messages)->toBe(['Sebelum membuka pendaftaran CUP, tambahkan kelompok usia dan tentukan format pertandingan serta batas tim untuk setiap kelompok usia aktif.']);
});

test('generating a bracket without a match format explains it in plain words', function (): void {
    $category = plainCategory(CompetitionType::Tournament, CompetitionStatus::Registration, ['competition_template_id' => null]);

    $messages = plainMessages(fn () => app(CompetitionBracketService::class)->generate($category, plainActor()));

    expect($messages)->toBe(['Kelompok usia harus aktif dan sudah memiliki format pertandingan CUP serta batas tim.']);
});

test('generating a bracket with an inactive match format explains it in plain words', function (): void {
    $category = plainCategory(CompetitionType::Tournament, CompetitionStatus::Registration, activeTemplate: false);
    plainApprovedEntries($category, 2);

    $messages = plainMessages(fn () => app(CompetitionBracketService::class)->generate($category, plainActor()));

    expect($messages)->toContain('Pilih format pertandingan knockout yang aktif sebelum membuat bagan.');
});

test('creating a league schedule without a round format explains it in plain words', function (): void {
    $single = CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true]);
    $category = plainCategory(CompetitionType::League, CompetitionStatus::Registration, ['competition_template_id' => $single->getKey()]);

    $messages = plainMessages(fn () => app(CompetitionLeagueScheduleService::class)->generate($category, plainActor()));

    expect($messages)->toBe(['Pilih dulu apakah tim bertemu satu putaran atau kandang-tandang.']);
});

test('creating a league schedule with an inactive round format explains it in plain words', function (): void {
    $category = plainCategory(CompetitionType::League, CompetitionStatus::Registration, activeTemplate: false);

    $messages = plainMessages(fn () => app(CompetitionLeagueScheduleService::class)->generate($category, plainActor()));

    expect($messages)->toBe(['Format pertandingan yang dipilih sedang tidak aktif.']);
});

test('saving a category with a wrong match format explains it in plain words', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $league = CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true]);
    $ageGroup = CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true]);

    $missing = plainMessages(fn () => CompetitionCategory::factory()->for($cup)->create([
        'competition_age_group_id' => $ageGroup->getKey(), 'competition_template_id' => null, 'team_limit' => 8,
    ]));
    $wrong = plainMessages(fn () => CompetitionCategory::factory()->for($cup)->create([
        'competition_age_group_id' => $ageGroup->getKey(), 'competition_template_id' => $league->getKey(), 'team_limit' => 8,
    ]));

    expect($missing)->toBe(['Format pertandingan CUP dan batas tim wajib diatur.'])
        ->and($wrong)->toBe(['Pilih format pertandingan CUP yang sesuai.']);
});

test('validation messages in the competition code avoid internal words', function (): void {
    $files = [
        'Services/CompetitionBracketService.php',
        'Services/CompetitionLeagueScheduleService.php',
        'Services/CompetitionLifecycleService.php',
        'Services/CompetitionPhaseService.php',
        'Services/CompetitionGroupQualificationService.php',
        'Models/CompetitionCategory.php',
    ];

    foreach ($files as $file) {
        $source = (string) file_get_contents(app_path($file));
        preg_match_all('/withMessages\(\[[^\]]*\]\)/s', $source, $matches);

        expect($matches[0])->not->toBeEmpty();

        foreach ($matches[0] as $call) {
            preg_match_all("/=>\s*(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\")/s", $call, $texts);
            $text = implode(' ', array_merge($texts[1], $texts[2]));

            expect($text)->not->toMatch('/\b(template|seed|entry|tie|bye|override)\b/i', "{$file}: {$text}");
        }
    }
});
