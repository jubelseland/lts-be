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
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\LtsAuthorizationSynchronizer;

/** @return array{CompetitionCategory, list<CompetitionEntry>} */
function publicPlayoffCategory(int $teams = 6, int $qualifiers = 4): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'name' => 'Liga Playoff']);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'slug' => 'u12',
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::LeagueSingleRound, 'is_active' => true])->getKey(),
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    foreach (array_slice(['Garuda', 'Elang', 'Rajawali', 'Kakatua', 'Merpati', 'Jalak'], 0, $teams) as $name) {
        $tenant = Tenant::factory()->create(['name' => 'SSB ' . $name, 'status' => 'active']);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name]);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'display_name' => $name,
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
        $entries[] = $entry->refresh();
    }

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $entries];
}

/** @param list<CompetitionEntry> $entries */
function publicPlayoffBracket(CompetitionCategory $category, array $entries, bool $locked): void
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    CompetitionCategory::query()->whereKey($category->getKey())->update(['group_phase_closed_at' => now()]);
    $service = app(CompetitionBracketService::class);
    $bracket = $service->generateSeeded(
        $category->refresh(),
        array_map(fn (CompetitionEntry $entry): string => (string) $entry->getKey(), array_slice($entries, 0, (int) $category->knockout_qualifier_count)),
        $actor,
    );

    if ($locked) {
        $service->lock($bracket, $actor);
    }
}

function publicPlayoffUrl(string $route, CompetitionCategory $category): string
{
    return route($route, ['competition' => $category->competition->slug, 'category' => $category->slug]);
}

test('a league plus playoff shows both Klasemen and Playoff tabs', function (): void {
    [$category] = publicPlayoffCategory();

    $this->get(publicPlayoffUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSee(publicPlayoffUrl('public.competitions.standings', $category), false)
        ->assertSee(publicPlayoffUrl('public.competitions.bracket', $category), false)
        ->assertSee('Playoff');
});

test('a plain league shows no Playoff tab', function (): void {
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'slug' => 'u12',
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);

    $this->get(publicPlayoffUrl('public.competitions.show', $category->refresh()))
        ->assertSuccessful()
        ->assertDontSee(publicPlayoffUrl('public.competitions.bracket', $category), false);
});

test('the playoff page waits for the league phase', function (): void {
    [$category] = publicPlayoffCategory();

    $this->get(publicPlayoffUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Playoff dimulai setelah fase liga selesai dan penyelenggara mengunci bagan.');
});

test('a draft playoff bracket is not published', function (): void {
    [$category, $entries] = publicPlayoffCategory();
    publicPlayoffBracket($category, $entries, locked: false);

    $this->get(publicPlayoffUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Playoff dimulai setelah fase liga selesai dan penyelenggara mengunci bagan.')
        ->assertDontSee('Garuda');
});

test('a locked playoff bracket is published', function (): void {
    [$category, $entries] = publicPlayoffCategory(6, 4);
    publicPlayoffBracket($category, $entries, locked: true);

    $this->get(publicPlayoffUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSeeInOrder(['Semifinal', 'Garuda', 'Kakatua', 'Elang', 'Rajawali', 'Final'])
        ->assertSee('Playoff');
});

test('byes are labelled in a published playoff bracket', function (): void {
    [$category, $entries] = publicPlayoffCategory(6, 6);
    publicPlayoffBracket($category, $entries, locked: true);

    $this->get(publicPlayoffUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Lolos langsung');
});

test('the overview shows the current phase', function (): void {
    [$category, $entries] = publicPlayoffCategory();

    $this->get(publicPlayoffUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Liga');

    publicPlayoffBracket($category, $entries, locked: true);

    $this->get(publicPlayoffUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Playoff');

    CompetitionCategory::query()->whereKey($category->getKey())->update(['finished_at' => now()]);

    $this->get(publicPlayoffUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Selesai');
});

test('the standings of a league plus playoff stay visible during the playoff', function (): void {
    [$category, $entries] = publicPlayoffCategory();
    publicPlayoffBracket($category, $entries, locked: true);

    $this->get(publicPlayoffUrl('public.competitions.standings', $category))->assertSuccessful();
});
