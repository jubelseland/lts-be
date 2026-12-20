<?php

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionPhaseService;
use App\Services\LtsAuthorizationSynchronizer;

function publicGkActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>} */
function publicGkCategory(array $groupSizes = [3, 3], int $qualifiers = 4): array
{
    [$category, $entries] = groupCupBuild($groupSizes, $qualifiers);

    foreach (['A1' => 'Garuda', 'B1' => 'Elang', 'A2' => 'Rajawali', 'B2' => 'Kakatua'] as $old => $name) {
        CompetitionEntry::query()->whereKey($entries[$old]->getKey())->update(['display_name' => $name]);
        TournamentTeam::query()->whereKey($entries[$old]->tournament_team_id)->update(['name' => $name]);
        Tenant::query()->whereKey($entries[$old]->tenant_id)->update(['name' => 'SSB ' . $name]);
    }

    return [$category->refresh(), $entries];
}

function publicGkClose(CompetitionCategory $category, bool $lock): void
{
    $actor = publicGkActor();
    $bracket = app(CompetitionPhaseService::class)->closePhase($category, $actor);

    if ($lock) {
        app(CompetitionBracketService::class)->lock($bracket, $actor);
    }
}

function publicGkUrl(string $route, CompetitionCategory $category): string
{
    return route($route, ['competition' => $category->competition->slug, 'category' => $category->slug]);
}

test('a group knockout shows Fase Grup and Bagan tabs', function (): void {
    [$category] = publicGkCategory();

    $this->get(publicGkUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSee(publicGkUrl('public.competitions.standings', $category), false)
        ->assertSee(publicGkUrl('public.competitions.bracket', $category), false)
        ->assertSee('Fase Grup');
});

test('a plain cup still shows only Bagan and its standings page is not found', function (): void {
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);
    $category->refresh();

    $this->get(publicGkUrl('public.competitions.show', $category))
        ->assertSuccessful()
        ->assertSee(publicGkUrl('public.competitions.bracket', $category), false)
        ->assertDontSee(publicGkUrl('public.competitions.standings', $category), false);

    $this->get(publicGkUrl('public.competitions.standings', $category))->assertNotFound();
});

test('the bracket page waits for the group phase', function (): void {
    [$category] = publicGkCategory();

    $this->get(publicGkUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Fase knockout dimulai setelah fase grup selesai dan penyelenggara mengunci bagan.');
});

test('a draft knockout bracket is not published', function (): void {
    [$category] = publicGkCategory();
    publicGkClose($category, lock: false);

    $this->get(publicGkUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Fase knockout dimulai setelah fase grup selesai dan penyelenggara mengunci bagan.')
        ->assertDontSee('Garuda');
});

test('a locked knockout bracket is published', function (): void {
    [$category] = publicGkCategory();
    publicGkClose($category, lock: true);

    $this->get(publicGkUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSeeInOrder(['Semifinal', 'Elang', 'Rajawali', 'Garuda', 'Kakatua', 'Final']);
});

test('byes are labelled in a published knockout bracket', function (): void {
    [$category] = publicGkCategory([4, 4], 6);
    publicGkClose($category, lock: true);

    $this->get(publicGkUrl('public.competitions.bracket', $category))
        ->assertSuccessful()
        ->assertSee('Lolos langsung');
});

test('the overview shows the current phase', function (): void {
    [$category] = publicGkCategory();

    $this->get(publicGkUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Grup');

    publicGkClose($category, lock: true);

    $this->get(publicGkUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Knockout');

    CompetitionCategory::query()->whereKey($category->getKey())->update(['finished_at' => now()]);

    $this->get(publicGkUrl('public.competitions.show', $category))->assertSee('Fase saat ini: Selesai');
});

test('the group tables stay visible during the knockout', function (): void {
    [$category] = publicGkCategory();
    publicGkClose($category, lock: true);

    $this->get(publicGkUrl('public.competitions.standings', $category))
        ->assertSuccessful()
        ->assertSee('Fase Grup')
        ->assertSee('Grup A')
        ->assertSee('Grup B');
});
