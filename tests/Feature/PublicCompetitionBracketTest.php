<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRound;
use App\Models\Tenant;
use App\Models\TournamentTeam;

function bracketPageCategory(CompetitionType $type, CompetitionStatus $status = CompetitionStatus::Registration): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type, 'name' => 'Piala TopSkor']);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'slug' => 'u12',
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function bracketPageEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $tenant = Tenant::factory()->create(['name' => 'SSB ' . $name, 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name]);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

/**
 * Three teams: Garuda vs Elang in the semifinal, Rajawali through on a bye, final waiting on the semifinal.
 *
 * @return array{CompetitionCategory, CompetitionBracket}
 */
function bracketPageCup(string $status): array
{
    $category = bracketPageCategory(CompetitionType::Tournament);
    $garuda = bracketPageEntry($category, 'Garuda');
    $elang = bracketPageEntry($category, 'Elang');
    $rajawali = bracketPageEntry($category, 'Rajawali');
    $bracket = CompetitionBracket::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_template_id' => $category->competition_template_id,
        'status' => $status,
    ]);
    $semiRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Semifinal', 'sort_order' => 1]);
    $finalRound = CompetitionRound::factory()->for($category, 'category')->create(['name' => 'Final', 'sort_order' => 2]);
    $semi = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $semiRound->getKey(), 'tie_number' => 1, 'sort_order' => 1,
        'home_entry_id' => $garuda->getKey(), 'away_entry_id' => $elang->getKey(),
    ]);
    $bye = CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $semiRound->getKey(), 'tie_number' => 2, 'sort_order' => 2,
        'home_entry_id' => $rajawali->getKey(), 'away_bye' => true, 'winner_entry_id' => $rajawali->getKey(), 'resolved_at' => now(),
    ]);
    CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $finalRound->getKey(), 'tie_number' => 1, 'sort_order' => 1,
        'home_source_tie_id' => $semi->getKey(), 'away_source_tie_id' => $bye->getKey(), 'away_entry_id' => $rajawali->getKey(),
    ]);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $bracket];
}

function bracketPageUrl(string $route, CompetitionCategory $category): string
{
    return route($route, ['competition' => $category->competition->slug, 'category' => $category->slug]);
}

test('a cup category shows a Bagan tab instead of Klasemen', function (): void {
    [$category] = bracketPageCup('locked');

    $this->get(bracketPageUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSee(bracketPageUrl('public.competitions.bracket', $category), false)
        ->assertDontSee(bracketPageUrl('public.competitions.standings', $category), false);
});

test('a league category shows Klasemen and no Bagan tab', function (): void {
    $category = bracketPageCategory(CompetitionType::League, CompetitionStatus::Active);

    $this->get(bracketPageUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSee(bracketPageUrl('public.competitions.standings', $category), false)
        ->assertDontSee(bracketPageUrl('public.competitions.bracket', $category), false);
});

test('a locked bracket shows teams, waiting slots and byes', function (): void {
    [$category] = bracketPageCup('locked');

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSeeInOrder(['Semifinal', 'Garuda', 'Elang', 'Rajawali', 'Lolos langsung', 'Final', 'Menunggu hasil', 'Rajawali']);
});

test('a generated but unlocked bracket is not published', function (): void {
    [$category] = bracketPageCup('generated');

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Bagan belum diumumkan')
        ->assertDontSee('Garuda');
});

test('standings of a cup category and bracket of a league category return 404', function (): void {
    [$cup] = bracketPageCup('locked');
    $league = bracketPageCategory(CompetitionType::League, CompetitionStatus::Active);

    $this->get(bracketPageUrl('public.competitions.standings', $cup))->assertNotFound();
    $this->get(bracketPageUrl('public.competitions.bracket', $league))->assertNotFound();
});

test('the overview shows the podium once the champion is recorded', function (): void {
    [$category] = bracketPageCup('locked');
    $entries = $category->entries()->get()->keyBy('display_name');
    CompetitionCategory::query()->whereKey($category->getKey())->update([
        'champion_entry_id' => $entries['Rajawali']->getKey(),
        'runner_up_entry_id' => $entries['Garuda']->getKey(),
        'finished_at' => now(),
    ]);

    $this->get(bracketPageUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSeeInOrder(['Juara U12', 'Juara', 'Rajawali', 'Runner-up', 'Garuda'])
        ->assertDontSee('Juara 3');
});

test('the overview has no podium before the champion is recorded', function (): void {
    [$category] = bracketPageCup('locked');

    $this->get(bracketPageUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertDontSee('Runner-up');
});

function bracketPageThirdPlace(CompetitionBracket $bracket, CompetitionCategory $category, ?CompetitionEntry $home, ?CompetitionEntry $away): void
{
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Registration->value]);
    $round = CompetitionRound::factory()->for($category, 'category')->create([
        'name' => 'Perebutan Juara 3',
        'kind' => CompetitionRoundKind::Placement,
        'sort_order' => 3,
    ]);
    CompetitionBracketTie::query()->create([
        'competition_bracket_id' => $bracket->getKey(), 'competition_round_id' => $round->getKey(), 'tie_number' => 1, 'sort_order' => 1,
        'home_entry_id' => $home?->getKey(), 'away_entry_id' => $away?->getKey(),
        'home_source_outcome' => 'loser', 'away_source_outcome' => 'loser',
    ]);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);
}

test('the public bracket shows the third place match below the rounds', function (): void {
    [$category, $bracket] = bracketPageCup('locked');
    $elang = CompetitionEntry::query()->where('display_name', 'Elang')->firstOrFail();
    bracketPageThirdPlace($bracket, $category, $elang, bracketPageEntry($category, 'Merpati'));

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('id="bracket-third-place"', false)
        ->assertSeeInOrder(['Final', 'Menunggu hasil', 'Perebutan Juara 3', 'Elang', 'Merpati']);
});

test('an unfilled third place match shows only waiting for result', function (): void {
    [$category, $bracket] = bracketPageCup('locked');
    bracketPageThirdPlace($bracket, $category, null, null);

    $html = $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('id="bracket-third-place"', false)
        ->getContent();
    $thirdPlaceSection = substr($html, strpos($html, 'id="bracket-third-place"'));
    $thirdPlaceSection = substr($thirdPlaceSection, 0, strpos($thirdPlaceSection, '</section>'));

    expect(substr_count($thirdPlaceSection, 'Menunggu hasil'))->toBe(2)
        ->and($thirdPlaceSection)->not->toContain('Garuda')
        ->not->toContain('Elang')
        ->not->toContain('absolute -right-')
        ->not->toContain('absolute -left-');
});

test('the competition page keeps its main element below the navigation bar', function (): void {
    [$category] = bracketPageCup('locked');

    $this->get(route('public.competitions.show', $category->competition->slug))
        ->assertSuccessful()
        ->assertSee('<main id="main-content" class="min-h-screen', false);
});

test('the public bracket draws connector lines and a trophy slot while the champion is undecided', function (): void {
    [$category] = bracketPageCup('locked');

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('aria-label="Piala juara"', false)
        ->assertSee('Juara ditentukan di final')
        ->assertSee('-right-[21px]', false);
});

test('the public bracket shows the champion beside the trophy once the final has a winner', function (): void {
    [$category] = bracketPageCup('locked');
    $rajawali = CompetitionEntry::query()->where('display_name', 'Rajawali')->firstOrFail();
    CompetitionBracketTie::query()
        ->whereHas('round', fn ($query) => $query->where('name', 'Final'))
        ->update(['winner_entry_id' => $rajawali->getKey()]);

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertDontSee('Juara ditentukan di final')
        ->assertSeeInOrder(['Final', 'Piala juara', 'Rajawali', 'Juara U12']);
});

test('a finished competition plays the celebration effect and an unfinished one does not', function (): void {
    [$category] = bracketPageCup('locked');
    $rajawali = CompetitionEntry::query()->where('display_name', 'Rajawali')->firstOrFail();

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertDontSee('data-celebration', false);

    CompetitionCategory::query()->whereKey($category->getKey())->update([
        'champion_entry_id' => $rajawali->getKey(),
        'finished_at' => now(),
    ]);

    $this->get(bracketPageUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('data-celebration', false)
        ->assertSee('Selamat kepada Rajawali')
        ->assertSee('Rayakan lagi');
});
