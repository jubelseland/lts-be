<?php

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionTemplate;
use Illuminate\Validation\ValidationException;

function playoffTemplate(CompetitionTemplateFormat $format): CompetitionTemplate
{
    return CompetitionTemplate::factory()->create(['format' => $format, 'is_active' => true]);
}

function playoffCategory(?int $qualifiers = 4, CompetitionStatus $status = CompetitionStatus::Registration, ?int $teamLimit = null): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);

    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => playoffTemplate(CompetitionTemplateFormat::LeagueSingleRound)->getKey(),
        'team_limit' => $teamLimit,
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => $qualifiers === null ? null : playoffTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

test('a league age group with a qualifier count is a league plus playoff', function (): void {
    $playoff = playoffCategory(4);
    $plain = playoffCategory(null);

    expect($playoff->refresh()->format())->toBe(CompetitionCategoryFormat::LeaguePlayoff)
        ->and($plain->refresh()->format())->toBe(CompetitionCategoryFormat::League)
        ->and(CompetitionCategoryFormat::LeaguePlayoff->getLabel())->toBe('Liga lalu playoff')
        ->and(CompetitionCategoryFormat::LeaguePlayoff->hasTwoPhases())->toBeTrue()
        ->and(CompetitionCategoryFormat::League->hasTwoPhases())->toBeFalse()
        ->and(CompetitionCategoryFormat::LeaguePlayoff->showsStandings())->toBeTrue()
        ->and(CompetitionCategoryFormat::LeaguePlayoff->showsBracket())->toBeTrue();
});

test('the knockout template of a league plus playoff is the phase template', function (): void {
    $category = playoffCategory(4);

    expect($category->knockoutTemplate()?->getKey())->toBe($category->phase_template_id)
        ->and($category->isFirstPhaseClosed())->toBeFalse()
        ->and(playoffCategory(null)->knockoutTemplate())->toBeNull();
});

test('a playoff needs a knockout match format and a sensible qualifier count', function (): void {
    $category = playoffCategory(4, teamLimit: 8);

    $attempt = function (array $changes) use ($category): void {
        $category->forceFill($changes)->save();
    };

    expect(fn () => $attempt(['knockout_qualifier_count' => 1]))->toThrow(ValidationException::class, 'Jumlah tim lolos minimal 2.');
    $category->refresh();
    expect(fn () => $attempt(['knockout_qualifier_count' => 9]))->toThrow(ValidationException::class, 'Jumlah tim lolos tidak boleh melebihi batas tim.');
    $category->refresh();
    expect(fn () => $attempt(['phase_template_id' => null]))->toThrow(ValidationException::class, 'Pilih format pertandingan playoff.');
    $category->refresh();
    expect(fn () => $attempt(['phase_template_id' => playoffTemplate(CompetitionTemplateFormat::LeagueSingleRound)->getKey()]))
        ->toThrow(ValidationException::class, 'Pilih format pertandingan playoff.');
});

test('only league competitions take a qualifier count', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    expect(fn () => CompetitionCategory::factory()->for($cup)->create([
        'knockout_qualifier_count' => 4,
        'phase_template_id' => playoffTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
    ]))->toThrow(ValidationException::class, 'Jumlah tim lolos hanya untuk kompetisi Liga atau CUP dengan fase grup.');
});

test('the playoff setup locks once the competition starts', function (): void {
    $category = playoffCategory(4, CompetitionStatus::Active);

    expect(fn () => $category->forceFill(['knockout_qualifier_count' => 6])->save())
        ->toThrow(ValidationException::class, 'Format liga lalu playoff tidak dapat diubah setelah kompetisi dimulai.');
});

test('a league plus playoff cannot have groups', function (): void {
    $category = playoffCategory(4);

    expect(fn () => CompetitionGroup::factory()->for($category, 'category')->create())
        ->toThrow(ValidationException::class, 'Liga lalu playoff tidak memakai grup. Untuk grup lalu knockout, buat kompetisi berjenis CUP.');
});
