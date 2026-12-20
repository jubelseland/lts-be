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

function gkTemplate(CompetitionTemplateFormat $format): CompetitionTemplate
{
    return CompetitionTemplate::factory()->create(['format' => $format, 'is_active' => true]);
}

function gkCategory(
    ?int $qualifiers = 8,
    ?int $teamLimit = 12,
    CompetitionStatus $status = CompetitionStatus::Registration,
    CompetitionTemplateFormat $groupFormat = CompetitionTemplateFormat::LeagueSingleRound,
): CompetitionCategory {
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
        'team_limit' => $teamLimit,
        'uses_group_stage' => true,
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => gkTemplate($groupFormat)->getKey(),
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function gkPlainCup(?int $teamLimit = 8): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    return CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
        'team_limit' => $teamLimit,
    ])->refresh();
}

test('a cup with a group stage is a group plus knockout format', function (): void {
    $category = gkCategory();

    expect($category->format())->toBe(CompetitionCategoryFormat::GroupKnockout)
        ->and(gkPlainCup()->format())->toBe(CompetitionCategoryFormat::Knockout)
        ->and(CompetitionCategoryFormat::GroupKnockout->getLabel())->toBe('Fase grup lalu knockout')
        ->and(CompetitionCategoryFormat::GroupKnockout->hasTwoPhases())->toBeTrue()
        ->and(CompetitionCategoryFormat::GroupKnockout->showsStandings())->toBeTrue()
        ->and(CompetitionCategoryFormat::GroupKnockout->showsBracket())->toBeTrue()
        ->and(CompetitionCategoryFormat::GroupKnockout->firstPhaseName())->toBe('grup')
        ->and(CompetitionCategoryFormat::GroupKnockout->secondPhaseName())->toBe('knockout')
        ->and(CompetitionCategoryFormat::GroupKnockout->standingsTabLabel())->toBe('Fase Grup')
        ->and(CompetitionCategoryFormat::GroupKnockout->bracketTabLabel())->toBe('Bagan')
        ->and(CompetitionCategoryFormat::LeaguePlayoff->firstPhaseName())->toBe('liga')
        ->and(CompetitionCategoryFormat::LeaguePlayoff->secondPhaseName())->toBe('playoff')
        ->and(CompetitionCategoryFormat::LeaguePlayoff->standingsTabLabel())->toBe('Klasemen')
        ->and(CompetitionCategoryFormat::LeaguePlayoff->bracketTabLabel())->toBe('Playoff')
        ->and(CompetitionCategoryFormat::Knockout->bracketTabLabel())->toBe('Bagan');
});

test('the group stage template schedules the group matches and the cup template drives the bracket', function (): void {
    $category = gkCategory();

    expect($category->scheduleTemplate()?->getKey())->toBe($category->phase_template_id)
        ->and($category->knockoutTemplate()?->getKey())->toBe($category->competition_template_id)
        ->and(gkPlainCup()->scheduleTemplate())->toBeNull();
});

test('a cup with a group stage may use a team limit that is not a power of two', function (): void {
    $category = gkCategory(8, 12);

    expect($category->team_limit)->toBe(12)
        ->and(fn () => $category->forceFill(['team_limit' => 3, 'knockout_qualifier_count' => 2])->save())
        ->toThrow(ValidationException::class, 'Batas tim CUP dengan fase grup minimal 4 tim.');

    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    expect(fn () => CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
        'team_limit' => 12,
    ]))->toThrow(ValidationException::class, 'Batas tim CUP harus 2, 4, 8, 16, 32, atau 64 tim.');
});

test('a group stage needs a qualifier count and a league match format', function (): void {
    $category = gkCategory(8, 12);

    $attempt = function (array $changes) use ($category): void {
        $category->forceFill($changes)->save();
    };

    expect(fn () => $attempt(['knockout_qualifier_count' => null]))
        ->toThrow(ValidationException::class, 'Jumlah tim lolos wajib diisi untuk fase grup.');
    $category->refresh();
    expect(fn () => $attempt(['knockout_qualifier_count' => 1]))->toThrow(ValidationException::class, 'Jumlah tim lolos minimal 2.');
    $category->refresh();
    expect(fn () => $attempt(['knockout_qualifier_count' => 13]))->toThrow(ValidationException::class, 'Jumlah tim lolos tidak boleh melebihi batas tim.');
    $category->refresh();
    expect(fn () => $attempt(['phase_template_id' => null]))->toThrow(ValidationException::class, 'Pilih format pertandingan fase grup.');
    $category->refresh();
    expect(fn () => $attempt(['phase_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey()]))
        ->toThrow(ValidationException::class, 'Pilih format pertandingan fase grup.');
});

test('a group stage is only for cups', function (): void {
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    expect(fn () => CompetitionCategory::factory()->for($league)->create([
        'uses_group_stage' => true,
        'knockout_qualifier_count' => 4,
        'phase_template_id' => gkTemplate(CompetitionTemplateFormat::LeagueSingleRound)->getKey(),
    ]))->toThrow(ValidationException::class, 'Fase grup hanya untuk kompetisi CUP.');
});

test('a qualifier count on a plain cup is refused', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    expect(fn () => CompetitionCategory::factory()->for($cup)->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
        'team_limit' => 8,
        'knockout_qualifier_count' => 4,
        'phase_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
    ]))->toThrow(ValidationException::class, 'Jumlah tim lolos hanya untuk kompetisi Liga atau CUP dengan fase grup.');
});

test('the group stage setup locks once the competition starts', function (): void {
    $category = gkCategory(8, 12, CompetitionStatus::Active);

    expect(fn () => $category->forceFill(['knockout_qualifier_count' => 6])->save())
        ->toThrow(ValidationException::class, 'Format fase grup lalu knockout tidak dapat diubah setelah kompetisi dimulai.');

    $category->refresh();

    expect(fn () => $category->forceFill(['uses_group_stage' => false, 'knockout_qualifier_count' => null, 'phase_template_id' => null])->save())
        ->toThrow(ValidationException::class, 'Format fase grup lalu knockout tidak dapat diubah setelah kompetisi dimulai.');
});

test('a cup with a group stage can have groups but a league plus playoff cannot', function (): void {
    $cup = gkCategory();
    $group = CompetitionGroup::factory()->for($cup, 'category')->create();

    expect($group->exists)->toBeTrue();

    $playoff = Competition::factory()->create(['type' => CompetitionType::League]);
    $playoffCategory = CompetitionCategory::factory()->for($playoff)->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::LeagueSingleRound)->getKey(),
        'knockout_qualifier_count' => 4,
        'phase_template_id' => gkTemplate(CompetitionTemplateFormat::SingleMatch)->getKey(),
    ]);

    expect(fn () => CompetitionGroup::factory()->for($playoffCategory, 'category')->create())
        ->toThrow(ValidationException::class, 'Liga lalu playoff tidak memakai grup.');
});

test('the league page scope covers leagues and cups with a group stage', function (): void {
    $groupCup = gkCategory();
    $plainCup = gkPlainCup();
    $league = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::League]))->create([
        'competition_template_id' => gkTemplate(CompetitionTemplateFormat::LeagueSingleRound)->getKey(),
    ]);

    $ids = CompetitionCategory::query()->withLeaguePageFormat()->pluck('id')->all();

    expect($ids)->toContain($groupCup->getKey(), $league->getKey())
        ->and($ids)->not->toContain($plainCup->getKey());
});
