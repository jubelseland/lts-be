<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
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
use App\Services\CompetitionMatchService;
use App\Services\CompetitionPhaseService;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function gdnActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function gdnPage(string $page, CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::withQueryParams(['category' => $category->getKey()])->actingAs(gdnActor(), 'lts')->test($page);
}

function gdnHtml(Testable $page): string
{
    return html_entity_decode(implode("\n", $page->effects['partials'] ?? []) . "\n" . $page->html());
}

/** @return array{0: CompetitionCategory, 1: Competition} */
function gdnCategory(CompetitionType $type, int $teams, bool $groupStage = false): array
{
    $competition = Competition::factory()->create(['type' => $type]);
    $attributes = [
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create([
            'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
            'is_active' => true,
        ])->getKey(),
        'team_limit' => $type === CompetitionType::League ? null : 16,
    ];

    if ($groupStage) {
        $attributes += [
            'uses_group_stage' => true,
            'knockout_qualifier_count' => 4,
            'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        ];
    }

    $category = CompetitionCategory::factory()->for($competition)->create($attributes);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    for ($number = 1; $number <= $teams; $number++) {
        $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => 'Tim ' . $number]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
    }

    return [$category->refresh(), $competition];
}

function gdnLockedGroupCupBracket(): array
{
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gdnActor();
    $bracket = app(CompetitionPhaseService::class)->closePhase($category, $actor);

    return [$category->refresh(), $bracket, $actor];
}

test('locking the bracket warns that it goes public', function (): void {
    [$category] = gdnLockedGroupCupBracket();

    expect(gdnHtml(gdnPage(CompetitionBracket::class, $category)->mountAction('lockBracket')))
        ->toContain('bagan langsung tampil di halaman publik')
        ->toContain('tim tidak dapat dipindah');
});

test('the schedule modal speaks of the group phase for a cup with groups', function (): void {
    [$category] = gdnCategory(CompetitionType::Tournament, 6, groupStage: true);
    app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, gdnActor());

    expect(gdnHtml(gdnPage(CompetitionLeague::class, $category->refresh())->mountAction('generateSchedule')))
        ->toContain('Buat jadwal fase grup?');
});

test('the schedule modal speaks of the league for a plain league', function (): void {
    [$category] = gdnCategory(CompetitionType::League, 4);

    expect(gdnHtml(gdnPage(CompetitionLeague::class, $category)->mountAction('generateSchedule')))
        ->toContain('Buat jadwal Liga?')
        ->not->toContain('Generate');
});

test('the schedule button is explained when a cup with groups has no groups yet', function (): void {
    [$category] = gdnCategory(CompetitionType::Tournament, 6, groupStage: true);

    expect(strip_tags(gdnHtml(gdnPage(CompetitionLeague::class, $category))))
        ->toContain('Jadwal belum bisa dibuat: Buat grup dulu sebelum membuat jadwal fase grup.');
});

test('the schedule button is explained when too few teams are approved', function (): void {
    [$category] = gdnCategory(CompetitionType::League, 1);

    expect(strip_tags(gdnHtml(gdnPage(CompetitionLeague::class, $category))))
        ->toContain('Jadwal belum bisa dibuat: Jadwal baru bisa dibuat setelah minimal 2 tim disetujui.');
});

test('no schedule explanation shows once the schedule is ready', function (): void {
    [$category] = gdnCategory(CompetitionType::League, 4);

    expect(strip_tags(gdnHtml(gdnPage(CompetitionLeague::class, $category))))->not->toContain('Jadwal belum bisa dibuat');
});

test('reopening the group phase is explained once the bracket is locked', function (): void {
    [$category, $bracket, $actor] = gdnLockedGroupCupBracket();
    app(CompetitionBracketService::class)->lock($bracket, $actor);

    gdnPage(CompetitionLeague::class, $category->refresh())
        ->assertActionVisible('reopenPhase')
        ->assertActionDisabled('reopenPhase')
        ->assertSee('Bagan knockout sudah dikunci. Buka kunci bagan di menu Bagan Knockout dulu.');
});

test('reopening the group phase stays possible while the bracket is a draft', function (): void {
    [$category] = gdnLockedGroupCupBracket();

    gdnPage(CompetitionLeague::class, $category)->assertActionEnabled('reopenPhase');
});

test('unlocking the bracket is explained once a knockout match has a result', function (): void {
    [$category, $bracket, $actor] = gdnLockedGroupCupBracket();
    app(CompetitionBracketService::class)->lock($bracket, $actor);
    $match = CompetitionMatch::query()
        ->where('competition_category_id', $category->getKey())
        ->whereNotNull('competition_bracket_tie_id')
        ->whereNotNull('home_entry_id')->whereNotNull('away_entry_id')
        ->firstOrFail();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => 'confirmed',
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(gdnHtml(gdnPage(CompetitionBracket::class, $category)))
        ->toContain('Susunan bagan sudah final karena ada pertandingan yang dijadwalkan atau dicatat.')
        ->not->toContain('Buka kunci bagan');
});

test('no guidance text uses internal words', function (): void {
    [$category] = gdnLockedGroupCupBracket();
    $text = strip_tags(gdnHtml(gdnPage(CompetitionBracket::class, $category)->mountAction('lockBracket')))
        . strip_tags(gdnHtml(gdnPage(CompetitionLeague::class, $category)));

    expect($text)->not->toMatch('/\b(template|seed|entry|override)\b/i');
});

test('header actions that do not apply are left out instead of shown disabled', function (): void {
    [$category] = gdnCategory(CompetitionType::League, 4);

    expect(strip_tags(gdnHtml(gdnPage(CompetitionLeague::class, $category))))
        ->not->toContain('Putuskan urutan peringkat')
        ->not->toContain('Batalkan keputusan urutan');
});

test('starting a match from the league page is refused out loud until the competition is running', function (): void {
    [$category, $competition] = gdnCategory(CompetitionType::League, 4);
    $actor = gdnActor();
    app(CompetitionLeagueScheduleService::class)->generate($category, $actor);
    $match = $category->matches()->firstOrFail();
    app(CompetitionMatchService::class)->schedule($match, now()->addHour(), null, null, $actor);

    gdnPage(CompetitionLeague::class, $category->refresh())
        ->callAction('matchInput', arguments: ['matchId' => (string) $match->getKey()])
        ->assertNotified('Pertandingan belum bisa dimulai');

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::Scheduled);

    setCompetitionStatus($competition, CompetitionStatus::Active);

    gdnPage(CompetitionLeague::class, $category->refresh())
        ->callAction('matchInput', arguments: ['matchId' => (string) $match->getKey()])
        ->assertNotified('Pertandingan dimulai');

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::Live);
});

test('a refused bracket generation is explained instead of doing nothing', function (): void {
    [$category] = gdnCategory(CompetitionType::Tournament, 1);

    gdnPage(CompetitionBracket::class, $category)
        ->call('generate')
        ->assertNotified('Bagan belum dapat dibuat');

    expect($category->bracket()->exists())->toBeFalse();
});

test('a refused bracket swap is explained and hands back the saved order', function (): void {
    [$category, $bracket] = gdnLockedGroupCupBracket();
    $savedOrder = $bracket->ties()->whereHas('round', fn ($query) => $query->where('sort_order', 1))
        ->orderBy('tie_number')->get()
        ->flatMap(fn ($tie): array => [$tie->home_entry_id, $tie->away_entry_id])->values()->all();

    $page = gdnPage(CompetitionBracket::class, $category)
        ->call('reorder', [])
        ->assertNotified('Susunan bagan tidak dapat diubah');

    expect($page->effects['returns'][0])->toBe($savedOrder);
});

test('a refused bracket reopen is explained instead of doing nothing', function (): void {
    [$category] = gdnLockedGroupCupBracket();

    gdnPage(CompetitionBracket::class, $category)
        ->call('reopen')
        ->assertNotified('Bagan tidak dapat dibuka kembali');
});

test('a cup with groups asks for groups first and never offers a single league table', function (): void {
    [$category] = gdnCategory(CompetitionType::Tournament, 6, groupStage: true);

    gdnPage(CompetitionLeague::class, $category)
        ->assertSee('Buat grup dulu')
        ->assertSee('Buat & acak grup otomatis')
        ->assertDontSee('Jadwal & grup siap dibuat')
        ->assertDontSee('Buat jadwal otomatis');

    app(CompetitionGroupService::class)->autoGenerateGroups($category, 2, false, gdnActor());

    gdnPage(CompetitionLeague::class, $category->refresh())
        ->assertSee('Acak / Buat ulang grup')
        ->assertDontSee('Hapus grup (1 klasemen)')
        ->assertActionHidden('clearGroups');
});
