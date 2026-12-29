<?php

use App\Enums\CompetitionStatus;
use App\Filament\App\Pages\CompetitionTitles;
use App\Filament\App\Resources\CompetitionRegistrations\CompetitionRegistrationResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\Notification;
use App\Models\Tenant;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->admin = subscriptionAdmin($this->tenant->getKey());
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

function titlesCategory(string $competitionName, string $ageName, CompetitionStatus $status = CompetitionStatus::Active): CompetitionCategory
{
    $competition = Competition::factory()->create(['name' => $competitionName]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return CompetitionCategory::factory()->create(['competition_id' => $competition->getKey(), 'name' => $ageName]);
}

function titlesEntry(CompetitionCategory $category, Tenant $tenant, string $teamName): CompetitionEntry
{
    return CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => competitionTeamFor($category, $teamName, $tenant)->getKey(),
    ]);
}

/** @param array<string, mixed> $podium */
function titlesPodium(CompetitionCategory $category, array $podium): void
{
    CompetitionCategory::query()->whereKey($category->getKey())->update($podium);
}

it('lists only the finished podium places of this SSB', function (): void {
    $otherTenant = Tenant::factory()->create();

    $finished = titlesCategory('Piala Nusantara', 'U12');
    titlesPodium($finished, [
        'champion_entry_id' => titlesEntry($finished, $this->tenant, 'Garuda Emas')->getKey(),
        'runner_up_entry_id' => titlesEntry($finished, $otherTenant, 'Tim Tetangga')->getKey(),
        'third_place_entry_id' => titlesEntry($finished, $this->tenant, 'Garuda Muda')->getKey(),
        'finished_at' => '2026-12-12 10:00:00',
    ]);

    $unfinished = titlesCategory('Piala Berjalan', 'U14');
    titlesPodium($unfinished, ['champion_entry_id' => titlesEntry($unfinished, $this->tenant, 'Garuda Menunggu')->getKey()]);

    $cancelled = titlesCategory('Piala Batal', 'U10', CompetitionStatus::Cancelled);
    titlesPodium($cancelled, [
        'champion_entry_id' => titlesEntry($cancelled, $this->tenant, 'Garuda Batal')->getKey(),
        'finished_at' => now(),
    ]);

    Livewire::test(CompetitionTitles::class)
        ->assertSeeInOrder(['Piala Nusantara', 'Garuda Emas', 'Garuda Muda'])
        ->assertSee('12 Desember 2026')
        ->assertSeeHtml('data-title-card="1"')
        ->assertSeeHtml('data-title-card="3"')
        ->assertDontSeeHtml('data-title-card="2"')
        ->assertSeeHtml(route('public.competitions.show', ['competition' => $finished->competition->slug, 'category' => $finished->slug]))
        ->assertDontSee('Tim Tetangga')
        ->assertDontSee('Piala Berjalan')
        ->assertDontSee('Piala Batal');
});

it('sums every title in the trophy cabinet and counts each podium place', function (): void {
    $first = titlesCategory('Piala Nusantara', 'U12');
    titlesPodium($first, [
        'champion_entry_id' => titlesEntry($first, $this->tenant, 'Garuda Emas')->getKey(),
        'third_place_entry_id' => titlesEntry($first, $this->tenant, 'Garuda Muda')->getKey(),
        'finished_at' => now(),
    ]);

    $second = titlesCategory('Piala Garuda', 'U14');
    titlesPodium($second, [
        'champion_entry_id' => titlesEntry($second, $this->tenant, 'Garuda Juara')->getKey(),
        'finished_at' => now(),
    ]);

    Livewire::test(CompetitionTitles::class)
        ->assertSeeInOrder(['Lemari Piala', '3', 'gelar juara', 'di 2 kompetisi'])
        ->assertSeeHtml('data-place-count="1">2<')
        ->assertSeeHtml('data-place-count="2">0<')
        ->assertSeeHtml('data-place-count="3">1<')
        ->assertSeeHtml('title="Piala Nusantara"')
        ->assertSeeHtml('title="Piala Garuda"');
});

it('removes a title once the age group result is reopened', function (): void {
    $category = titlesCategory('Piala Nusantara', 'U12');
    titlesPodium($category, [
        'runner_up_entry_id' => titlesEntry($category, $this->tenant, 'Garuda Perak')->getKey(),
        'finished_at' => now(),
    ]);

    Livewire::test(CompetitionTitles::class)->assertSee('Garuda Perak');

    titlesPodium($category, ['runner_up_entry_id' => null, 'finished_at' => null]);

    Livewire::test(CompetitionTitles::class)->assertDontSee('Garuda Perak');
});

it('opens a title notification on the competition it is about', function (): void {
    $older = titlesCategory('Piala Lama', 'U12');
    $olderEntry = titlesEntry($older, $this->tenant, 'Garuda Lama');
    titlesPodium($older, ['third_place_entry_id' => $olderEntry->getKey(), 'finished_at' => '2026-01-10 10:00:00']);

    $newer = titlesCategory('Piala Baru', 'U14');
    titlesPodium($newer, ['champion_entry_id' => titlesEntry($newer, $this->tenant, 'Garuda Baru')->getKey(), 'finished_at' => '2026-12-10 10:00:00']);

    $notification = Notification::factory()->create([
        'tenant_id' => $this->tenant->getKey(),
        'user_id' => $this->admin->getKey(),
        'type' => 'competition_entry_podium',
        'source_type' => null,
        'source_id' => null,
        'data' => ['competition_entry_id' => (string) $olderEntry->getKey()],
    ]);
    $destination = CompetitionTitles::getUrl(['tim' => (string) $olderEntry->getKey()]);

    $this->get(route('notifications.open', ['notification' => $notification]))->assertRedirect($destination);
    $this->get($destination)
        ->assertOk()
        ->assertSeeInOrder(['data-highlighted', 'Piala Lama', 'Garuda Lama', 'Piala Baru'], escape: false);

    Livewire::test(CompetitionTitles::class)
        ->assertSeeInOrder(['Piala Baru', 'Piala Lama'])
        ->assertDontSeeHtml('data-highlighted');
});

it('keeps the page open with an empty state for an SSB without titles', function (): void {
    $this->get(CompetitionTitles::getUrl())
        ->assertOk()
        ->assertSee('Belum ada gelar juara')
        ->assertSee('Lihat kompetisi tersedia');
});

it('sits in the Kompetisi menu below the registration history', function (): void {
    expect(CompetitionTitles::canAccess())->toBeTrue()
        ->and(CompetitionTitles::getNavigationGroup())->toBe(CompetitionRegistrationResource::getNavigationGroup())
        ->and(CompetitionTitles::getNavigationSort())->toBeGreaterThan(CompetitionRegistrationResource::getNavigationSort());
});

it('is closed to an SSB user without the tournament permission', function (): void {
    $this->actingAs(subscriptionAdmin($this->tenant->getKey(), 'pelatih'));

    expect(CompetitionTitles::canAccess())->toBeFalse();
    $this->get(CompetitionTitles::getUrl())->assertForbidden();
});
