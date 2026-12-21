<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\Banners\Pages\CreateBanner;
use App\Filament\Lts\Resources\Cms\Banners\Pages\EditBanner;
use App\Filament\Lts\Resources\Cms\Banners\Pages\ListBanners;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\CreateEcosystemPartner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\EditEcosystemPartner;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages\ListEcosystemPartners;
use App\Filament\Lts\Resources\Cms\Pages\Pages\CreatePage;
use App\Filament\Lts\Resources\Cms\Pages\Pages\EditPage;
use App\Filament\Lts\Resources\Cms\Pages\Pages\ListPages;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Page;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function cmsFlowActor(string ...$permissions): void
{
    Storage::fake('s3');
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', $permissions)->pluck('id')->all());
    $actor->roles()->attach($role->getKey());

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
}

/** @return array<string, mixed> */
function cmsFlowDoc(string $text = 'Isi halaman uji.'): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

describe('Halaman', function (): void {
    it('creates a draft page from the form and opens its edit page', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Tentang Kami', 'slug' => 'tentang-kami', 'excerpt' => 'Profil singkat.', 'content' => cmsFlowDoc()])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::query()->where('slug', 'tentang-kami')->firstOrFail();

        expect($page->status)->toBe(CmsPublicationStatus::Draft)
            ->and($page->published_at)->toBeNull();
    });

    it('fills the slug from the title and keeps it unique', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        Page::factory()->create(['slug' => 'kebijakan-privasi']);

        Livewire::test(CreatePage::class)
            ->set('data.title', 'Kebijakan Privasi')
            ->assertSet('data.slug', 'kebijakan-privasi-2');
    });

    it('lets the editor press save after autosave already stored the draft', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');

        Livewire::test(CreatePage::class)
            ->set('data.title', 'Syarat dan Ketentuan')
            ->assertSet('data.slug', 'syarat-dan-ketentuan')
            ->fillForm(['content' => cmsFlowDoc()])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Page::query()->where('slug', 'syarat-dan-ketentuan')->count())->toBe(1);
    });

    it('rejects invalid page input', function (array $input, array $errors): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        Page::factory()->create(['slug' => 'sudah-dipakai']);

        Livewire::test(CreatePage::class)
            ->fillForm([...['title' => 'Judul', 'slug' => 'judul-baru', 'content' => cmsFlowDoc()], ...$input])
            ->call('create')
            ->assertHasFormErrors($errors);
    })->with([
        'no title' => [['title' => null], ['title' => 'required']],
        'no content' => [['content' => null], ['content' => 'Isi halaman wajib diisi.']],
        'no slug' => [['slug' => null], ['slug' => 'required']],
        'slug with spaces and capitals' => [['slug' => 'Judul Baru'], ['slug' => 'regex']],
        'slug already used' => [['slug' => 'sudah-dipakai'], ['slug' => 'unique']],
        'reserved slug' => [['slug' => 'login'], ['slug']],
        'title too long' => [['title' => str_repeat('a', 221)], ['title' => 'max']],
    ]);

    it('loads the stored values and saves changes on a draft', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $page = Page::factory()->create(['title' => 'Lama', 'slug' => 'lama']);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertSet('data.title', 'Lama')
            ->fillForm(['title' => 'Baru', 'excerpt' => 'Ringkasan baru.'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($page->refresh())->title->toBe('Baru')->excerpt->toBe('Ringkasan baru.');
    });

    it('publishes a complete draft and then archives it', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $page = Page::factory()->create();

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->callAction('publish')
            ->assertHasNoActionErrors();

        expect($page->refresh()->status)->toBe(CmsPublicationStatus::Published)
            ->and($page->published_at)->not->toBeNull();

        $this->get(route('cms.page', $page->slug))->assertOk()->assertSee($page->title);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->callAction('archive');

        expect($page->refresh()->status)->toBe(CmsPublicationStatus::Archived);
        $this->get(route('cms.page', $page->slug))->assertNotFound();
    });

    it('does not publish a page without content', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $page = Page::factory()->create();
        Page::query()->whereKey($page->getKey())->update(['content' => null]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->callAction('publish');

        expect($page->refresh()->status)->toBe(CmsPublicationStatus::Draft);
    });

    it('locks the slug of a published page', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $page = Page::factory()->create(['status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay()]);

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertFormFieldIsDisabled('slug');
    });

    it('keeps a draft out of the public site but lets an editor preview it', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $page = Page::factory()->create();

        auth('lts')->logout();
        $this->get(route('cms.page', $page->slug))->assertNotFound();
        $this->get(route('cms.page.preview', $page->slug))->assertRedirect();
    });

    it('deletes a page from the edit page and from the list', function (): void {
        cmsFlowActor('cms.view', 'cms.pages.manage');
        $first = Page::factory()->create();
        $second = Page::factory()->create();

        Livewire::test(EditPage::class, ['record' => $first->getKey()])
            ->callAction(DeleteAction::class);

        Livewire::test(ListPages::class)
            ->assertCanSeeTableRecords([$second])
            ->callAction(TestAction::make('delete')->table($second));

        expect(Page::query()->count())->toBe(0);
    });

    it('lets a viewer read the list but not create, edit, publish or delete', function (): void {
        cmsFlowActor('cms.view');
        $page = Page::factory()->create();

        Livewire::test(ListPages::class)
            ->assertCanSeeTableRecords([$page])
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($page))
            ->assertActionHidden(TestAction::make('delete')->table($page));

        $this->get('/lts/cms/pages/create')->assertForbidden();
        $this->get("/lts/cms/pages/{$page->getKey()}/edit")->assertForbidden();
    });

    it('keeps users without CMS permission out', function (): void {
        cmsFlowActor();

        $this->get('/lts/cms/pages')->assertForbidden();
    });
});

describe('Banner', function (): void {
    /** @return array<string, mixed> */
    function cmsFlowBannerInput(array $overrides = []): array
    {
        return [...[
            'title' => 'Pendaftaran Dibuka',
            'subtitle' => 'Daftar sekarang.',
            'image' => UploadedFile::fake()->image('banner.jpg', 1600, 600),
            'alt_text' => 'Banner pendaftaran',
            'cta_label' => 'Daftar',
            'cta_url' => 'https://example.com/daftar',
            'is_active' => true,
            'sort_order' => 1,
        ], ...$overrides];
    }

    it('creates a banner with an image converted to WebP on S3', function (): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');

        Livewire::test(CreateBanner::class)
            ->fillForm(cmsFlowBannerInput())
            ->call('create')
            ->assertHasNoFormErrors();

        $banner = Banner::query()->where('title', 'Pendaftaran Dibuka')->firstOrFail();
        $media = $banner->getFirstMedia('image');

        expect($media)->not->toBeNull()
            ->and($media->disk)->toBe('s3')
            ->and($media->mime_type)->toBe('image/webp')
            ->and($banner->is_active)->toBeTrue()
            ->and($banner->sort_order)->toBe(1);
    });

    it('rejects invalid banner input', function (array $input, array $errors): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');

        Livewire::test(CreateBanner::class)
            ->fillForm(cmsFlowBannerInput($input))
            ->call('create')
            ->assertHasFormErrors($errors);
    })->with([
        'no image' => [['image' => null], ['image' => 'required']],
        'no alt text' => [['alt_text' => null], ['alt_text' => 'required']],
        'negative order' => [['sort_order' => -1], ['sort_order']],
        'javascript url' => [['cta_url' => 'javascript:alert(1)'], ['cta_url']],
        'end before start' => [['starts_at' => '2026-12-20 08:00:00', 'ends_at' => '2026-12-20 07:00:00'], ['ends_at']],
        'title too long' => [['title' => str_repeat('a', 221)], ['title' => 'max']],
    ]);

    it('accepts a relative button url and a banner without a title', function (): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');

        Livewire::test(CreateBanner::class)
            ->fillForm(cmsFlowBannerInput(['title' => null, 'cta_url' => '/gabung-ssb']))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Banner::query()->whereNull('title')->where('cta_url', '/gabung-ssb')->exists())->toBeTrue();
    });

    it('loads the stored values and saves changes', function (): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');
        $banner = Banner::factory()->create(['title' => 'Lama', 'is_active' => true]);
        $banner->addMedia(UploadedFile::fake()->image('lama.jpg', 1600, 600))->toMediaCollection('image');

        Livewire::test(EditBanner::class, ['record' => $banner->getKey()])
            ->assertSet('data.title', 'Lama')
            ->fillForm(['title' => 'Baru', 'is_active' => false, 'sort_order' => 5])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($banner->refresh())->title->toBe('Baru')->is_active->toBeFalse()->sort_order->toBe(5);
    });

    it('shows only active banners inside their window on the home page', function (): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');
        $live = Banner::factory()->create(['title' => 'Banner Tayang']);
        $off = Banner::factory()->create(['title' => 'Banner Dimatikan', 'is_active' => false]);
        $expired = Banner::factory()->create(['title' => 'Banner Kedaluwarsa', 'ends_at' => now()->subDay()]);
        $upcoming = Banner::factory()->create(['title' => 'Banner Mendatang', 'starts_at' => now()->addDay()]);

        expect(Banner::query()->visible()->pluck('id')->all())->toBe([$live->getKey()])
            ->and(Banner::query()->whereKey([$off->getKey(), $expired->getKey(), $upcoming->getKey()])->visible()->exists())->toBeFalse();
    });

    it('deletes from the edit page and the list', function (): void {
        cmsFlowActor('cms.view', 'cms.banners.manage');
        $first = Banner::factory()->create();
        $second = Banner::factory()->create();

        Livewire::test(ListBanners::class)
            ->assertCanSeeTableRecords([$first, $second])
            ->callAction(TestAction::make('delete')->table($second));

        expect(Banner::query()->whereKey($second->getKey())->exists())->toBeFalse();

        Livewire::test(EditBanner::class, ['record' => $first->getKey()])
            ->callAction(DeleteAction::class);

        expect(Banner::query()->count())->toBe(0);
    });

    it('searches the list by title', function (): void {
        cmsFlowActor('cms.view');
        $match = Banner::factory()->create(['title' => 'Turnamen Akhir Tahun']);
        $other = Banner::factory()->create(['title' => 'Promo Lain']);

        Livewire::test(ListBanners::class)
            ->searchTable('Turnamen')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    });

    it('lets a viewer read the list but not create, edit or delete', function (): void {
        cmsFlowActor('cms.view');
        $banner = Banner::factory()->create();

        Livewire::test(ListBanners::class)
            ->assertCanSeeTableRecords([$banner])
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($banner))
            ->assertActionHidden(TestAction::make('delete')->table($banner));

        $this->get('/lts/cms/banners/create')->assertForbidden();
    });
});

describe('Sponsor', function (): void {
    it('creates a sponsor with its logo converted to WebP on S3', function (): void {
        cmsFlowActor('cms.view', 'cms.ecosystem-partners.manage');

        Livewire::test(CreateEcosystemPartner::class)
            ->fillForm(['name' => 'Sponsor Utama', 'logo' => UploadedFile::fake()->image('logo.png', 600, 200), 'alt_text' => 'Logo sponsor utama', 'sort_order' => 2])
            ->call('create')
            ->assertHasNoFormErrors();

        $partner = EcosystemPartner::query()->where('name', 'Sponsor Utama')->firstOrFail();

        expect($partner->is_active)->toBeTrue()
            ->and($partner->getFirstMedia('logo')?->mime_type)->toBe('image/webp');
    });

    it('rejects invalid sponsor input', function (array $input, array $errors): void {
        cmsFlowActor('cms.view', 'cms.ecosystem-partners.manage');

        Livewire::test(CreateEcosystemPartner::class)
            ->fillForm([...['name' => 'Sponsor', 'logo' => UploadedFile::fake()->image('logo.png', 600, 200)], ...$input])
            ->call('create')
            ->assertHasFormErrors($errors);
    })->with([
        'no name' => [['name' => null], ['name' => 'required']],
        'name too long' => [['name' => str_repeat('a', 181)], ['name' => 'max']],
        'negative order' => [['sort_order' => -1], ['sort_order']],
        'a pdf instead of an image' => [['logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf')], ['logo']],
    ]);

    it('loads the stored values and saves changes', function (): void {
        cmsFlowActor('cms.view', 'cms.ecosystem-partners.manage');
        $partner = EcosystemPartner::factory()->create(['name' => 'Lama']);
        $partner->addMedia(UploadedFile::fake()->image('lama.png', 600, 200))->toMediaCollection('logo');

        Livewire::test(EditEcosystemPartner::class, ['record' => $partner->getKey()])
            ->assertSet('data.name', 'Lama')
            ->fillForm(['name' => 'Baru', 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($partner->refresh())->name->toBe('Baru')->is_active->toBeFalse();
    });

    it('shows only active sponsors inside their window on the home page', function (): void {
        cmsFlowActor('cms.view');
        $live = EcosystemPartner::factory()->create();
        EcosystemPartner::factory()->create(['is_active' => false]);
        EcosystemPartner::factory()->create(['ends_at' => now()->subDay()]);
        EcosystemPartner::factory()->create(['starts_at' => now()->addDay()]);

        expect(EcosystemPartner::query()->visible()->pluck('id')->all())->toBe([$live->getKey()]);
    });

    it('deletes from the edit page and the list', function (): void {
        cmsFlowActor('cms.view', 'cms.ecosystem-partners.manage');
        $first = EcosystemPartner::factory()->create();
        $second = EcosystemPartner::factory()->create();

        Livewire::test(ListEcosystemPartners::class)
            ->assertCanSeeTableRecords([$first, $second])
            ->callAction(TestAction::make('delete')->table($second));

        Livewire::test(EditEcosystemPartner::class, ['record' => $first->getKey()])
            ->callAction(DeleteAction::class);

        expect(EcosystemPartner::query()->count())->toBe(0);
    });

    it('searches the list by name', function (): void {
        cmsFlowActor('cms.view');
        $match = EcosystemPartner::factory()->create(['name' => 'Bank Sejahtera']);
        $other = EcosystemPartner::factory()->create(['name' => 'Toko Olahraga']);

        Livewire::test(ListEcosystemPartners::class)
            ->searchTable('Sejahtera')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    });

    it('lets a viewer read the list but not create, edit or delete', function (): void {
        cmsFlowActor('cms.view');
        $partner = EcosystemPartner::factory()->create();

        Livewire::test(ListEcosystemPartners::class)
            ->assertCanSeeTableRecords([$partner])
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($partner))
            ->assertActionHidden(TestAction::make('delete')->table($partner));

        $this->get('/lts/cms/ecosystem-partners/create')->assertForbidden();
    });
});
