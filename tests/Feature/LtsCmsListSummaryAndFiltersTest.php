<?php

use App\Enums\CmsPublicationStatus;
use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\Banners\Pages\ListBanners;
use App\Filament\Lts\Resources\Cms\Banners\Widgets\BannerSummaryStats;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\ListEcosystemPartners;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Widgets\EcosystemPartnerSummaryStats;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\ListNewsArticles;
use App\Filament\Lts\Resources\Cms\NewsArticles\Widgets\NewsArticleSummaryStats;
use App\Filament\Lts\Resources\Cms\Pages\Pages\ListPages;
use App\Filament\Lts\Resources\Cms\Pages\Widgets\PageSummaryStats;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\Page;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

beforeEach(function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
});

function cmsRecord(string $model, array $attributes): Model
{
    $record = $model::factory()->create();
    $model::query()->whereKey($record->getKey())->update($attributes);

    return $record->refresh();
}

test('news list shows summary stats and filters by publication state', function (): void {
    $published = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Published->value, 'published_at' => now()->subDay()]);
    $scheduled = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Published->value, 'published_at' => now()->addDay()]);
    $draft = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Draft->value]);
    $archived = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Archived->value]);

    Livewire::test(NewsArticleSummaryStats::class)
        ->assertSee('Total berita')
        ->assertSee('Terjadwal')
        ->assertSee('Total dibaca');

    Livewire::test(ListNewsArticles::class)
        ->assertSeeLivewire(NewsArticleSummaryStats::class)
        ->filterTable('publication_state', 'scheduled')
        ->assertCanSeeTableRecords([$scheduled])
        ->assertCanNotSeeTableRecords([$published, $draft, $archived])
        ->filterTable('publication_state', 'published')
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$scheduled, $draft, $archived])
        ->filterTable('publication_state', 'archived')
        ->assertCanSeeTableRecords([$archived])
        ->assertCanNotSeeTableRecords([$published, $scheduled, $draft]);
});

test('news list filters by published date range', function (): void {
    $recent = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Published->value, 'published_at' => now()->subDays(2)]);
    $old = cmsRecord(NewsArticle::class, ['status' => CmsPublicationStatus::Published->value, 'published_at' => now()->subDays(40)]);

    Livewire::test(ListNewsArticles::class)
        ->filterTable('published_between', ['from' => now()->subDays(7)->toDateString(), 'until' => null])
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$old]);
});

test('page list shows summary stats and filters by publication state', function (): void {
    $published = cmsRecord(Page::class, ['status' => CmsPublicationStatus::Published->value, 'published_at' => now()->subDay()]);
    $draft = cmsRecord(Page::class, ['status' => CmsPublicationStatus::Draft->value]);

    Livewire::test(PageSummaryStats::class)
        ->assertSee('Total halaman')
        ->assertSee('Terakhir diubah');

    Livewire::test(ListPages::class)
        ->assertSeeLivewire(PageSummaryStats::class)
        ->filterTable('publication_state', 'draft')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$published]);
});

test('banner display window status resolves and filters correctly', function (): void {
    $live = cmsRecord(Banner::class, ['is_active' => true, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30)]);
    $endingSoon = cmsRecord(Banner::class, ['is_active' => true, 'starts_at' => null, 'ends_at' => now()->addDays(3)]);
    $upcoming = cmsRecord(Banner::class, ['is_active' => true, 'starts_at' => now()->addDays(2), 'ends_at' => null]);
    $expired = cmsRecord(Banner::class, ['is_active' => true, 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDay()]);
    $inactive = cmsRecord(Banner::class, ['is_active' => false]);

    expect($live->displayWindowStatus())->toBe(DisplayWindowStatus::Live)
        ->and($upcoming->displayWindowStatus())->toBe(DisplayWindowStatus::Upcoming)
        ->and($expired->displayWindowStatus())->toBe(DisplayWindowStatus::Expired)
        ->and($inactive->displayWindowStatus())->toBe(DisplayWindowStatus::Inactive)
        ->and(Banner::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->count())->toBe(2)
        ->and(Banner::query()->endingWithinDays(7)->pluck('id')->all())->toBe([$endingSoon->getKey()]);

    Livewire::test(BannerSummaryStats::class)
        ->assertSee('Total banner')
        ->assertSee('Segera berakhir');

    Livewire::test(ListBanners::class)
        ->assertSeeLivewire(BannerSummaryStats::class)
        ->filterTable('display_window_status', 'upcoming')
        ->assertCanSeeTableRecords([$upcoming])
        ->assertCanNotSeeTableRecords([$live, $endingSoon, $expired, $inactive])
        ->filterTable('display_window_status', null)
        ->filterTable('ending_soon', true)
        ->assertCanSeeTableRecords([$endingSoon])
        ->assertCanNotSeeTableRecords([$live, $upcoming, $expired, $inactive]);
});

test('ecosystem partner list shows summary stats and filters by status', function (): void {
    $live = cmsRecord(EcosystemPartner::class, ['is_active' => true]);
    $expired = cmsRecord(EcosystemPartner::class, ['is_active' => true, 'ends_at' => now()->subDay()]);
    $inactive = cmsRecord(EcosystemPartner::class, ['is_active' => false]);

    Livewire::test(EcosystemPartnerSummaryStats::class)
        ->assertSee('Ringkasan sponsor')
        ->assertSee('Total sponsor')
        ->assertDontSee('mitra')
        ->assertSee('Tayang sekarang');

    Livewire::test(ListEcosystemPartners::class)
        ->assertSee('Buat Sponsor')
        ->assertDontSee('Mitra')
        ->assertSeeLivewire(EcosystemPartnerSummaryStats::class)
        ->filterTable('display_window_status', 'inactive')
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$live, $expired])
        ->filterTable('display_window_status', 'expired')
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$live, $inactive]);
});

test('cms list filters are always visible and apply immediately', function (string $listPage): void {
    $table = Livewire::test($listPage)->instance()->getTable();

    expect($table->getFiltersLayout())->toBe(FiltersLayout::AboveContent)
        ->and($table->hasDeferredFilters())->toBeFalse();
})->with([
    'berita' => ListNewsArticles::class,
    'halaman' => ListPages::class,
    'banner' => ListBanners::class,
    'sponsor' => ListEcosystemPartners::class,
]);
