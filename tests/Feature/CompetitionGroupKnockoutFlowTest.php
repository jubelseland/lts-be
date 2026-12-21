<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionPhaseService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function gkFlowActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/** @return array{CompetitionCategory, list<CompetitionEntry>} */
function gkFlowCup(int $teams, int $qualifiers = 4, bool $groupStage = true, CompetitionTemplateFormat $groupFormat = CompetitionTemplateFormat::LeagueSingleRound, int $teamLimit = 16): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => $groupStage ? $teamLimit : 16,
        'uses_group_stage' => $groupStage,
        'knockout_qualifier_count' => $groupStage ? $qualifiers : null,
        'phase_template_id' => $groupStage ? CompetitionTemplate::factory()->create(['format' => $groupFormat, 'is_active' => true])->getKey() : null,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    for ($number = 1; $number <= $teams; $number++) {
        $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => 'Tim ' . $number]);
        DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);
        $entries[] = $entry->refresh();
    }

    return [$category->refresh(), $entries];
}

function gkFlowLifecycle(CompetitionCategory $category, CompetitionStatus $target): Competition
{
    return app(CompetitionLifecycleService::class)->transition($category->competition()->firstOrFail(), $target);
}

test('groups can be generated automatically for a cup with a group stage', function (): void {
    [$category] = gkFlowCup(12, 8);

    $groups = app(CompetitionGroupService::class)->autoGenerateGroups($category, 3, false, gkFlowActor());

    expect($groups)->toHaveCount(3)
        ->and($groups->map(fn ($group): int => $group->groupEntries()->count())->all())->toBe([4, 4, 4]);
});

test('a plain cup still cannot auto-generate groups', function (): void {
    [$category] = gkFlowCup(8, groupStage: false);

    expect(fn () => app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, gkFlowActor()))
        ->toThrow(ValidationException::class, 'Pembagian grup otomatis hanya tersedia untuk kompetisi Liga atau CUP dengan fase grup.');
});

test('the group schedule uses the group stage template', function (CompetitionTemplateFormat $format, int $expected): void {
    [$category] = gkFlowCup(12, 8, groupFormat: $format);
    $actor = gkFlowActor();
    app(CompetitionGroupService::class)->autoGenerateGroups($category, 3, false, $actor);

    $created = app(CompetitionLeagueScheduleService::class)->generate($category->refresh(), $actor);

    expect($created)->toBe($expected)
        ->and(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->whereNull('competition_group_id')->count())->toBe(0)
        ->and(CompetitionMatch::query()->where('competition_category_id', $category->getKey())->whereNotNull('competition_round_id')->count())->toBe(0);
})->with([
    'one round' => [CompetitionTemplateFormat::LeagueSingleRound, 18],
    'home and away' => [CompetitionTemplateFormat::LeagueHomeAway, 36],
]);

test('a cup with a group stage needs groups before the schedule', function (): void {
    [$category] = gkFlowCup(8, 4);

    expect(fn () => app(CompetitionLeagueScheduleService::class)->generate($category, gkFlowActor()))
        ->toThrow(ValidationException::class, 'Buat grup dulu sebelum membuat jadwal fase grup.');
});

test('the schedule is refused while the group structure is invalid', function (): void {
    [$category] = gkFlowCup(6, 8);
    $actor = gkFlowActor();
    app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, $actor);

    expect(fn () => app(CompetitionLeagueScheduleService::class)->generate($category->refresh(), $actor))
        ->toThrow(ValidationException::class, 'Perbaiki pembagian grup sebelum membuat jadwal: Grup A hanya punya 3 tim, kurang dari 4 yang dibutuhkan untuk pembagian kuota (4 teratas tiap grup).');
});

test('a plain cup cannot take a league schedule', function (): void {
    [$category] = gkFlowCup(8, groupStage: false);

    expect(fn () => app(CompetitionLeagueScheduleService::class)->generate($category, gkFlowActor()))
        ->toThrow(ValidationException::class, 'Jadwal otomatis ini hanya tersedia untuk kompetisi Liga atau CUP dengan fase grup.');
});

test('a cup with a group stage cannot start without groups', function (): void {
    [$category] = gkFlowCup(8, 4);

    expect(fn () => gkFlowLifecycle($category, CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'Buat grup dan tempatkan semua tim ke grup untuk setiap kelompok usia dengan fase grup sebelum kompetisi dimulai.');

    $actor = gkFlowActor();
    app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, $actor);

    expect(fn () => gkFlowLifecycle($category, CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'Buat jadwal pertandingan setiap kelompok usia sebelum kompetisi dimulai: U12.');

    app(CompetitionLeagueScheduleService::class)->generate($category, $actor);

    expect(gkFlowLifecycle($category, CompetitionStatus::Active)->status)->toBe(CompetitionStatus::Active);
});

test('a plain cup still needs a locked bracket to start', function (): void {
    [$category] = gkFlowCup(8, groupStage: false);

    expect(fn () => gkFlowLifecycle($category, CompetitionStatus::Active))
        ->toThrow(ValidationException::class, 'Kunci bagan CUP setiap kelompok usia aktif yang memiliki minimal dua tim disetujui sebelum kompetisi dimulai.');
});

test('a group stage with fewer than two approved teams does not block starting', function (): void {
    [$category] = gkFlowCup(1, 4);

    expect(gkFlowLifecycle($category, CompetitionStatus::Active)->status)->toBe(CompetitionStatus::Active);
});

test('the competition completes after the group knockout has its champion', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkFlowActor();
    app(CompetitionBracketService::class)->lock(app(CompetitionPhaseService::class)->closePhase($category, $actor), $actor);
    $results = app(MatchResultService::class);

    for ($pass = 0; $pass < 6; $pass++) {
        $pending = CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNotNull('competition_bracket_tie_id')
            ->where('status', CompetitionMatchStatus::Draft->value)
            ->whereNotNull('home_entry_id')->whereNotNull('away_entry_id')
            ->get();

        foreach ($pending as $match) {
            DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
            $draft = $results->saveDraft($match->refresh(), [
                'home_score' => 1,
                'away_score' => 0,
                'decision_method' => 'regular_time',
                'discrepancy_reason' => 'Sesuai berita acara.',
            ], $actor);
            $results->confirm($draft, $actor);
        }
    }

    expect(gkFlowLifecycle($category, CompetitionStatus::Completed)->status)->toBe(CompetitionStatus::Completed);
});
