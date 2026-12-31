<?php

use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Pages\CompetitionStandings;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionStanding;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionGroupQualificationService;
use App\Services\CompetitionPhaseService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\CompetitionCategoryStepGuide;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function gkAdminActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function gkAdminLeaguePage(CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::withQueryParams(['category' => $category->getKey()])->actingAs(gkAdminActor(), 'lts')->test(CompetitionLeague::class);
}

function gkAdminBracketPage(CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::withQueryParams(['category' => $category->getKey()])->actingAs(gkAdminActor(), 'lts')->test(CompetitionBracket::class);
}

function gkAdminHtml(Testable $page): string
{
    return implode("\n", $page->effects['partials'] ?? []) . "\n" . $page->html();
}

function gkAdminCupWithoutGroups(int $teams): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => 16,
        'uses_group_stage' => true,
        'knockout_qualifier_count' => 4,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
    ]);

    for ($number = 1; $number <= $teams; $number++) {
        $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => 'Tim ' . $number]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => 'approved']);
    }

    return $category->refresh();
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>} */
function gkAdminThreeGroups(): array
{
    return groupCupBuild([4, 4, 4], 8, ['A:3-4' => [3, 0], 'B:3-4' => [2, 0], 'C:3-4' => [1, 0]]);
}

test('the league page lists cups with a group stage and not plain cups', function (): void {
    [$groupCup] = groupCupBuild([3, 3], 4);
    $plainCup = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::Tournament]))->create([
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => 8,
    ]);

    $categories = gkAdminLeaguePage($groupCup)->instance()->getViewData()['categories'];

    expect($categories->pluck('id')->all())->toContain($groupCup->getKey())->not->toContain($plainCup->getKey());
});

test('the league page offers closing the group phase', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminLeaguePage($category)
        ->assertActionVisible('closePhase')
        ->assertActionHidden('finishLeague')
        ->assertActionHidden('finishLeagueManually')
        ->assertActionHidden('reopenPhase')
        ->assertSee('Fase grup berjalan')
        ->assertSee('Tutup fase grup');
});

test('closing the group phase previews the qualifiers with their reasons', function (): void {
    [$category] = gkAdminThreeGroups();

    $html = gkAdminHtml(gkAdminLeaguePage($category)->mountAction('closePhase'));

    expect($html)->toContain('Tim yang lolos ke knockout')
        ->toContain('Juara Grup A')
        ->toContain('Runner-up Grup')
        ->toContain('Peringkat 3 terbaik (Grup A)')
        ->toContain('Dua tim dari grup yang sama dihindari bertemu di babak pertama')
        ->and(substr_count($html, 'data-qualifier-row'))->toBe(8);
});

test('closing the group phase builds the knockout and reports it', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminLeaguePage($category)->callAction('closePhase')->assertNotified('Fase grup ditutup');

    expect($category->refresh()->isFirstPhaseClosed())->toBeTrue()->and($category->bracket()->exists())->toBeTrue();
});

test('the group phase can be reopened while the bracket is a draft', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    app(CompetitionPhaseService::class)->closePhase($category, gkAdminActor());

    gkAdminLeaguePage($category->refresh())
        ->assertActionHidden('closePhase')
        ->assertActionVisible('reopenPhase')
        ->assertSee('Buka kembali fase grup')
        ->callAction('reopenPhase')
        ->assertNotified('Fase grup dibuka kembali');

    expect($category->refresh()->isFirstPhaseClosed())->toBeFalse();
});

test('the league page shows the quota summary and the structure warning', function (): void {
    [$category] = gkAdminThreeGroups();
    [$uneven] = groupCupBuild([5, 3], 3);

    gkAdminLeaguePage($category)->assertSee('Lolos: 2 teratas tiap grup + 2 peringkat 3 terbaik');
    gkAdminLeaguePage($uneven)->assertSee('Ukuran grup berbeda lebih dari 1 tim');
});

test('a tie at the best ranked line offers a manual decision', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);

    $page = gkAdminLeaguePage($category)
        ->assertActionVisible('decideBestRanked')
        ->assertActionDisabled('closePhase')
        ->callAction('decideBestRanked', data: ['position_1' => (string) $entries['B2']->getKey(), 'position_2' => (string) $entries['A2']->getKey()])
        ->assertNotified('Urutan diputuskan');

    expect(app(CompetitionGroupQualificationService::class)->lineBlocker($category->refresh()))->toBeNull();

    $page->assertActionHidden('decideBestRanked')->assertActionVisible('clearBestRankedDecision');
});

test('a tie inside a group at the line is decided on the league page', function (): void {
    [$category, $entries] = groupCupBuild([4, 4], 4, [
        'A:1-2' => [1, 0], 'A:1-3' => [1, 0], 'A:1-4' => [1, 0],
        'A:2-3' => [0, 0], 'A:2-4' => [1, 0], 'A:3-4' => [1, 0],
    ]);

    $page = gkAdminLeaguePage($category)
        ->assertActionVisible('decideGroupTie')
        ->assertActionHasLabel('decideGroupTie', 'Putuskan urutan Grup A')
        ->assertActionDisabled('closePhase')
        ->callAction('decideGroupTie', data: ['position_1' => (string) $entries['A3']->getKey(), 'position_2' => (string) $entries['A2']->getKey()])
        ->assertNotified('Urutan diputuskan');

    expect(app(CompetitionGroupQualificationService::class)->lineBlocker($category->refresh()))->toBeNull()
        ->and(CompetitionStanding::query()->where('competition_entry_id', $entries['A3']->getKey())->value('rank'))->toBe(2);

    $page->assertActionHidden('decideGroupTie')->assertActionEnabled('closePhase');
});

test('the league page links to the standings of the same age group', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminLeaguePage($category)
        ->assertActionVisible('viewStandings')
        ->assertActionHasLabel('viewStandings', 'Lihat klasemen')
        ->assertActionHasUrl('viewStandings', CompetitionStandings::getUrl(['filter' => [
            'competition_id' => (string) $category->competition_id,
            'competition_category_id' => (string) $category->getKey(),
        ]], panel: 'lts'));
});

test('the standings link opens the group that is waiting for a draw', function (): void {
    [$category, $entries] = groupCupBuild([4, 4], 4, [
        'B:1-2' => [1, 0], 'B:1-3' => [1, 0], 'B:1-4' => [1, 0],
        'B:2-3' => [0, 0], 'B:2-4' => [1, 0], 'B:3-4' => [1, 0],
    ]);

    gkAdminLeaguePage($category)->assertActionHasUrl('viewStandings', CompetitionStandings::getUrl(['filter' => [
        'competition_id' => (string) $category->competition_id,
        'competition_category_id' => (string) $category->getKey(),
        'competition_group_id' => (string) $category->groups()->where('name', 'Grup B')->value('id'),
    ]], panel: 'lts'));
});

test('the league page offers no group decision when the line is clear', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminLeaguePage($category)->assertActionHidden('decideGroupTie');
});

test('the best ranked decision can be cleared', function (): void {
    [$category, $entries] = groupCupBuild([3, 3], 3);
    app(CompetitionGroupQualificationService::class)->decideBestRanked($category, [(string) $entries['B2']->getKey(), (string) $entries['A2']->getKey()], gkAdminActor());

    gkAdminLeaguePage($category->refresh())->callAction('clearBestRankedDecision')->assertNotified('Keputusan urutan dibatalkan');

    expect(app(CompetitionGroupQualificationService::class)->lineBlocker($category->refresh()))->not->toBeNull();
});

test('the bracket page lists a group cup and explains the automatic bracket', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminBracketPage($category)
        ->assertSee('Bagan knockout dibuat otomatis saat fase grup ditutup.')
        ->assertSee('Buka Grup & Jadwal')
        ->assertSee('4 tim lolos ke knockout')
        ->assertDontSee('Buat bagan otomatis');

    $bracket = app(CompetitionPhaseService::class)->closePhase($category, gkAdminActor());

    gkAdminBracketPage($category->refresh())
        ->assertSee('Semifinal')
        ->assertSee('Fase grup lalu knockout')
        ->callAction('lockBracket');

    expect($bracket->refresh()->status->value)->toBe('locked');
});

test('the generate action refuses a group knockout', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    gkAdminBracketPage($category)->call('generate')->assertNotified('Bagan belum dapat dibuat');

    expect($category->bracket()->exists())->toBeFalse();
});

test('group knockout guide runs from the groups to the champion', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $guide = app(CompetitionCategoryStepGuide::class);

    expect(array_map(fn ($step): string => $step->key, $guide->steps($category)))->toBe([
        'approve_teams', 'create_groups', 'create_schedule', 'start', 'play_groups', 'close_phase', 'lock_bracket', 'play_knockout', 'champion',
    ]);
});

test('group knockout guide asks to close the phase once every result is official', function (): void {
    [$category] = groupCupBuild([3, 3], 4);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('close_phase');
});

test('group knockout guide waits on results while a match has none', function (): void {
    [$category] = groupCupBuild([3, 3], 4, played: false);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('play_groups');
});

test('group knockout guide asks to lock the bracket after the phase is closed', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    app(CompetitionPhaseService::class)->closePhase($category, gkAdminActor());

    expect(app(CompetitionCategoryStepGuide::class)->current($category->refresh())->key)->toBe('lock_bracket');
});

test('group knockout guide moves on to the knockout matches once locked', function (): void {
    [$category] = groupCupBuild([3, 3], 4);
    $actor = gkAdminActor();
    app(CompetitionBracketService::class)->lock(app(CompetitionPhaseService::class)->closePhase($category, $actor), $actor);

    expect(app(CompetitionCategoryStepGuide::class)->current($category->refresh())->key)->toBe('play_knockout');
});

test('group knockout guide asks for groups before anything else once teams are approved', function (): void {
    $category = gkAdminCupWithoutGroups(6);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('create_groups');
});

test('league plus playoff pages keep their wording', function (): void {
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => 4,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
    ]);

    gkAdminBracketPage($category)->assertSee('Bagan playoff dibuat otomatis saat fase liga ditutup.')->assertSee('4 tim lolos ke playoff');
    gkAdminLeaguePage($category)->assertSee('Fase liga berjalan')->assertSee('Tutup fase liga');
});

/** @return array{CompetitionCategory, array<string, CompetitionEntry>} Grup A has teams 2 and 3 level on the qualification line. */
function gkAdminLineTie(bool $played = true): array
{
    return groupCupBuild([4, 4], 4, [
        'A:1-2' => [1, 0], 'A:1-3' => [1, 0], 'A:1-4' => [1, 0],
        'A:2-3' => [0, 0], 'A:2-4' => [1, 0], 'A:3-4' => [1, 0],
    ], $played);
}

function gkAdminStandingsPage(CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::withQueryParams(['filter' => [
        'competition_id' => (string) $category->competition_id,
        'competition_category_id' => (string) $category->getKey(),
    ]])->actingAs(gkAdminActor(), 'lts')->test(CompetitionStandings::class);
}

test('the standings page says what has to be drawn in each group', function (): void {
    [$category] = gkAdminLineTie();

    gkAdminStandingsPage($category)
        ->assertSee('Apa yang perlu diundi?')
        ->assertSee('Yang harus kamu undi sekarang: Grup A.')
        ->assertSee('Wajib diundi, peringkat 2 dan 3: A2 dan A3.')
        ->assertSee('Menentukan siapa yang masuk 2 teratas grup.')
        ->assertSee('Tidak ada tim yang seri.')
        ->assertSee('Buka tabel Grup B');
});

test('the standings page records what was drawn', function (): void {
    [$category, $entries] = gkAdminLineTie();
    $row = CompetitionStanding::query()->where('competition_entry_id', $entries['A2']->getKey())->firstOrFail();
    app(CompetitionStandingOverrideService::class)->decide($row, [(string) $entries['A3']->getKey(), (string) $entries['A2']->getKey()], gkAdminActor());

    gkAdminStandingsPage($category->refresh())
        ->assertSee('Sudah diundi: 2. A3, 3. A2.')
        ->assertSee('Tidak ada undian wajib.')
        ->assertDontSee('Wajib diundi,');
});

test('the draw guide waits for the group results before asking for a draw', function (): void {
    [$category] = groupCupBuild([3, 3], 4, played: false);

    gkAdminStandingsPage($category)
        ->assertSee('Belum perlu mengundi.')
        ->assertSee('1 pertandingan belum punya hasil resmi.')
        ->assertDontSee('Wajib diundi,');
});

test('a finished group can be drawn while another group is still playing', function (): void {
    [$category] = gkAdminLineTie(played: false);

    gkAdminStandingsPage($category)
        ->assertSee('Yang harus kamu undi sekarang: Grup A.')
        ->assertSee('1 pertandingan belum punya hasil resmi.');
});

test('the draw guide marks ties that do not stop the group phase', function (): void {
    [$category] = groupCupBuild([3, 3], 4, [
        'A:1-2' => [0, 0], 'A:1-3' => [1, 0], 'A:2-3' => [1, 0],
    ]);

    gkAdminStandingsPage($category)
        ->assertSee('Boleh diundi, peringkat 1 dan 2: A1 dan A2.')
        ->assertSee('Tidak ada undian wajib.');
});

test('the draw guide sends the best ranked draw to the league page', function (): void {
    [$category] = groupCupBuild([3, 3], 3);

    gkAdminStandingsPage($category)
        ->assertSee('Yang harus kamu undi sekarang: peringkat 2 terbaik.')
        ->assertSee('Wajib diundi: A2 dan B2.')
        ->assertSee('Buka Grup & Jadwal');
});

test('the draw form names the positions and teams being ordered', function (): void {
    [$category] = gkAdminLineTie();

    $html = gkAdminHtml(gkAdminLeaguePage($category)->mountAction('decideGroupTie'));

    expect($html)->toContain('Urutkan peringkat 2 dan 3 Grup A')
        ->toContain('untuk A2 dan A3')
        ->toContain('Peringkat 3');
});

test('no draw is offered or accepted before the group results are in', function (): void {
    [$category] = gkAdminLineTie(played: false);
    $row = CompetitionStanding::query()->where('competition_category_id', $category->getKey())
        ->where('competition_group_id', $category->groups()->where('name', 'Grup B')->value('id'))->firstOrFail();

    gkAdminLeaguePage($category)->assertActionHidden('decideGroupTie')->assertActionHidden('decideBestRanked');

    expect(fn () => app(CompetitionStandingOverrideService::class)->decide($row, [(string) $row->competition_entry_id], gkAdminActor()))
        ->toThrow(ValidationException::class, 'Tunggu semua pertandingan')
        ->and(fn () => app(CompetitionGroupQualificationService::class)->decideBestRanked($category, [], gkAdminActor()))
        ->toThrow(ValidationException::class, 'Tunggu semua pertandingan grup');
});
