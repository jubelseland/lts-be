<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\EditNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\ListNewsArticles;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsArticleView;
use App\Models\NewsCategory;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\NewsArticleDraftAutosaver;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function newsDoc(string $text = 'Isi bagian berita.'): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

function newsSection(array $overrides = []): array
{
    return [...['heading' => 'Bagian utama', 'body' => newsDoc()], ...$overrides];
}

/** @return array<string, mixed> */
function validNewsInput(NewsCategory $category, array $overrides = []): array
{
    return [...[
        'news_category_id' => $category->getKey(),
        'title' => 'Pekan Pembuka Kompetisi',
        'slug' => 'pekan-pembuka-kompetisi',
        'excerpt' => 'Ringkasan singkat berita.',
        'content_sections' => [newsSection()],
    ], ...$overrides];
}

function newsActor(string $permission = 'cms.news.manage'): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->value('id'));
    $actor->roles()->attach($role->getKey());

    return $actor;
}

function signInToNews(string $permission = 'cms.news.manage'): LtsUser
{
    Storage::fake('s3');
    $actor = newsActor($permission);
    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return $actor;
}

function draftNews(array $attributes = []): NewsArticle
{
    return NewsArticle::factory()->for(NewsCategory::factory(), 'category')->create([
        'content_sections' => [newsSection()],
        ...$attributes,
    ]);
}

describe('create', function (): void {
    it('saves a complete draft attributed to the signed-in user', function (): void {
        $actor = signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, [
                'hero' => UploadedFile::fake()->image('hero.jpg', 1600, 900),
                'hero_alt_text' => 'Pemain merayakan gol',
                'hero_caption' => 'Pertandingan pembuka',
                'author_display_name' => 'Tim Redaksi',
                'author_role' => 'Redaksi',
                'stats' => [['value' => '24', 'label' => 'Tim peserta']],
                'key_takeaways' => [['point' => 'Kompetisi dimulai Sabtu']],
                'tags' => ['liga', 'u13'],
            ]))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $article = NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->firstOrFail();

        expect($article->status)->toBe(CmsPublicationStatus::Draft)
            ->and($article->author_id)->toBe($actor->getKey())
            ->and($article->news_category_id)->toBe($category->getKey())
            ->and($article->hero_alt_text)->toBe('Pemain merayakan gol')
            ->and($article->tags)->toBe(['liga', 'u13'])
            ->and(array_values($article->stats ?? [])[0])->toMatchArray(['value' => '24', 'label' => 'Tim peserta'])
            ->and($article->getFirstMedia('hero')?->mime_type)->toBe('image/webp');
    });

    it('lets the editor pick another author account', function (): void {
        signInToNews();
        $other = LtsUser::factory()->create();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, ['author_id' => $other->getKey()]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->value('author_id'))->toBe($other->getKey());
    });

    it('creates a draft with only the required fields and no sections', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(['news_category_id' => $category->getKey(), 'title' => 'Hanya Judul', 'slug' => 'hanya-judul', 'content_sections' => []])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(NewsArticle::query()->where('slug', 'hanya-judul')->value('status'))->toBe(CmsPublicationStatus::Draft);
    });

    it('fills the slug from the title and keeps it unique', function (): void {
        signInToNews();
        draftNews(['slug' => 'judul-berita']);

        Livewire::test(CreateNewsArticle::class)
            ->set('data.title', 'Judul Berita')
            ->assertSet('data.slug', 'judul-berita-2');
    });

    it('trims text fields before saving', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, [
                'title' => '  Judul Rapi  ',
                'excerpt' => '  Ringkasan  ',
                'author_display_name' => '  Redaksi  ',
                'content_sections' => [newsSection(['heading' => '  Bagian  ', 'quote_text' => '  Kutipan  '])],
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $article = NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->firstOrFail();

        expect($article->title)->toBe('Judul Rapi')
            ->and($article->excerpt)->toBe('Ringkasan')
            ->and($article->author_display_name)->toBe('Redaksi')
            ->and($article->content_sections[0]['heading'])->toBe('Bagian')
            ->and($article->content_sections[0]['quote_text'])->toBe('Kutipan');
    });

    it('rejects invalid fields', function (array $overrides, array $errors): void {
        signInToNews();
        $category = NewsCategory::factory()->create();
        draftNews(['slug' => 'sudah-dipakai']);
        $before = NewsArticle::query()->count();

        $component = Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, $overrides))
            ->call('create');

        foreach ($errors as $key => $rule) {
            $component->assertHasFormErrors([$key => $rule]);
        }

        expect(NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->exists())->toBeFalse()
            ->and(NewsArticle::query()->count())->toBe($before);
    })->with([
        'category is required' => [['news_category_id' => null], ['news_category_id' => 'required']],
        'title is required' => [['title' => ''], ['title' => 'required']],
        'title is too long' => [['title' => str_repeat('a', 221)], ['title' => 'max']],
        'title of only spaces' => [['title' => '   '], ['title' => 'required']],
        'slug is required' => [['slug' => ''], ['slug' => 'required']],
        'slug is too long' => [['slug' => str_repeat('a', 221)], ['slug' => 'max']],
        'slug with spaces' => [['slug' => 'ada spasi'], ['slug' => 'regex']],
        'slug with capitals' => [['slug' => 'Judul-Besar'], ['slug' => 'regex']],
        'slug with slashes' => [['slug' => 'a/b'], ['slug' => 'regex']],
        'slug already used' => [['slug' => 'sudah-dipakai'], ['slug' => 'unique']],
        'excerpt is too long' => [['excerpt' => str_repeat('a', 1001)], ['excerpt' => 'max']],
        'hero caption is too long' => [['hero_caption' => str_repeat('a', 501)], ['hero_caption' => 'max']],
        'hero alt text is too long' => [['hero_alt_text' => str_repeat('a', 256)], ['hero_alt_text' => 'max']],
        'hero without alt text' => [['hero' => UploadedFile::fake()->image('hero.jpg', 1600, 900), 'hero_alt_text' => ''], ['hero_alt_text' => 'required']],
        'author name is too long' => [['author_display_name' => str_repeat('a', 181)], ['author_display_name' => 'max']],
        'author role is too long' => [['author_role' => str_repeat('a', 181)], ['author_role' => 'max']],
        'author account does not exist' => [['author_id' => '00000000-0000-0000-0000-000000000000'], ['author_id' => 'Akun penulis yang dipilih tidak valid.']],
        'too many sections' => [['content_sections' => array_fill(0, 31, newsSection())], ['content_sections' => 'max']],
        'section without heading' => [['content_sections' => [newsSection(['heading' => ''])]], ['content_sections.0.heading' => 'required']],
        'section heading too long' => [['content_sections' => [newsSection(['heading' => str_repeat('a', 181)])]], ['content_sections.0.heading' => 'max']],
        'section without body' => [['content_sections' => [newsSection(['body' => null])]], ['content_sections.0.body' => 'Isi bagian wajib diisi.']],
        'section with an empty editor' => [['content_sections' => [newsSection(['body' => newsDoc('   ')])]], ['content_sections.0.body' => 'Isi bagian wajib diisi.']],
        'quote is too long' => [['content_sections' => [newsSection(['quote_text' => str_repeat('a', 1001)])]], ['content_sections.0.quote_text' => 'max']],
        'quote source is too long' => [['content_sections' => [newsSection(['quote_text' => 'Kutipan', 'quote_author' => str_repeat('a', 181)])]], ['content_sections.0.quote_author' => 'max']],
        'stat without value' => [['stats' => [['value' => '', 'label' => 'Tim']]], ['stats.0.value' => 'required']],
        'stat without label' => [['stats' => [['value' => '24', 'label' => '']]], ['stats.0.label' => 'required']],
        'stat value too long' => [['stats' => [['value' => str_repeat('a', 81), 'label' => 'Tim']]], ['stats.0.value' => 'max']],
        'stat label too long' => [['stats' => [['value' => '24', 'label' => str_repeat('a', 101)]]], ['stats.0.label' => 'max']],
        'too many stats' => [['stats' => array_fill(0, 5, ['value' => '1', 'label' => 'Tim'])], ['stats' => 'max']],
        'takeaway is empty' => [['key_takeaways' => [['point' => '']]], ['key_takeaways.0.point' => 'required']],
        'takeaway is too long' => [['key_takeaways' => [['point' => str_repeat('a', 501)]]], ['key_takeaways.0.point' => 'max']],
        'too many takeaways' => [['key_takeaways' => array_fill(0, 9, ['point' => 'Poin'])], ['key_takeaways' => 'max']],
        'too many tags' => [['tags' => array_map(fn (int $i): string => 'tag' . $i, range(1, 16))], ['tags' => 'max']],
        'tag is too long' => [['tags' => [str_repeat('a', 51)]], ['tags.0' => 'max']],
        'published_at is not a date' => [['published_at' => 'bukan-tanggal'], ['published_at' => 'date']],
    ]);

    it('rejects an inactive category', function (): void {
        signInToNews();
        $inactive = NewsCategory::factory()->create(['is_active' => false]);

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($inactive))
            ->call('create')
            ->assertHasFormErrors(['news_category_id']);
    });

    it('rejects hero images that are not allowed', function (UploadedFile $file): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, ['hero' => $file, 'hero_alt_text' => 'Alt']))
            ->call('create')
            ->assertHasFormErrors(['hero']);

        expect(NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->exists())->toBeFalse();
    })->with([
        'a pdf' => [fn () => UploadedFile::fake()->create('berkas.pdf', 100, 'application/pdf')],
        'an svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
        'a file over 5 MB' => [fn () => UploadedFile::fake()->image('besar.jpg', 1600, 900)->size(5121)],
    ]);
});

describe('edit', function (): void {
    it('loads the stored values and saves changes', function (): void {
        signInToNews();
        $article = draftNews(['title' => 'Judul Lama', 'slug' => 'judul-lama', 'excerpt' => 'Lama', 'tags' => ['lama']]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->assertFormSet(['title' => 'Judul Lama', 'slug' => 'judul-lama', 'excerpt' => 'Lama', 'tags' => ['lama']])
            ->fillForm(['title' => 'Judul Baru', 'slug' => 'judul-baru', 'excerpt' => 'Baru', 'tags' => ['baru', 'liga']])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $article->refresh();

        expect($article->title)->toBe('Judul Baru')
            ->and($article->slug)->toBe('judul-baru')
            ->and($article->excerpt)->toBe('Baru')
            ->and($article->tags)->toBe(['baru', 'liga'])
            ->and($article->status)->toBe(CmsPublicationStatus::Draft);
    });

    it('keeps its own slug without a uniqueness error', function (): void {
        signInToNews();
        $article = draftNews(['slug' => 'slug-saya']);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->fillForm(['excerpt' => 'Diperbarui'])
            ->call('save')
            ->assertHasNoFormErrors();
    });

    it('rejects a slug that belongs to another article', function (): void {
        signInToNews();
        draftNews(['slug' => 'milik-lain']);
        $article = draftNews(['slug' => 'slug-saya']);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->fillForm(['slug' => 'milik-lain'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'unique']);

        expect($article->refresh()->slug)->toBe('slug-saya');
    });

    it('does not rewrite the slug when the title changes', function (): void {
        signInToNews();
        $article = draftNews(['slug' => 'slug-tetap']);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->set('data.title', 'Judul Yang Berbeda')
            ->assertSet('data.slug', 'slug-tetap');
    });

    it('keeps the current category even after it was deactivated', function (): void {
        signInToNews();
        $article = draftNews();
        $article->category->update(['is_active' => false]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->fillForm(['excerpt' => 'Diperbarui'])
            ->call('save')
            ->assertHasNoFormErrors();
    });

    it('rejects invalid fields', function (array $input, array $errors): void {
        signInToNews();
        $article = draftNews(['title' => 'Judul Asli']);

        $component = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->fillForm($input)
            ->call('save');

        foreach ($errors as $key => $rule) {
            $component->assertHasFormErrors([$key => $rule]);
        }

        expect($article->refresh()->title)->toBe('Judul Asli');
    })->with([
        'title is required' => [['title' => ''], ['title' => 'required']],
        'slug with spaces' => [['slug' => 'ada spasi'], ['slug' => 'regex']],
        'excerpt is too long' => [['excerpt' => str_repeat('a', 1001)], ['excerpt' => 'max']],
        'section without heading' => [['content_sections' => [newsSection(['heading' => ''])]], ['content_sections.0.heading' => 'required']],
        'too many tags' => [['tags' => array_map(fn (int $i): string => 'tag' . $i, range(1, 16))], ['tags' => 'max']],
    ]);

    it('requires a publish date while the article is published', function (): void {
        signInToNews();
        $article = draftNews(['status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay()]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->fillForm(['published_at' => null])
            ->call('save')
            ->assertHasFormErrors(['published_at' => 'required']);

        expect($article->refresh()->published_at)->not->toBeNull();
    });

    it('locks the slug of a published article', function (): void {
        signInToNews();
        $article = draftNews(['slug' => 'sudah-terbit', 'status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay()]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->assertFormFieldDisabled('slug')
            ->fillForm(['slug' => 'diubah', 'excerpt' => 'Diperbarui'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($article->refresh()->slug)->toBe('sudah-terbit')
            ->and($article->excerpt)->toBe('Diperbarui');
    });
});

describe('publishing', function (): void {
    it('publishes a complete draft and keeps a future schedule', function (): void {
        signInToNews();
        $draft = draftNews();
        $scheduled = draftNews(['published_at' => now()->addDays(3)]);

        Livewire::test(EditNewsArticle::class, ['record' => $draft->getKey()])
            ->callAction('publish')
            ->assertNotified();
        Livewire::test(EditNewsArticle::class, ['record' => $scheduled->getKey()])
            ->callAction('publish');

        expect($draft->refresh()->status)->toBe(CmsPublicationStatus::Published)
            ->and($draft->published_at)->not->toBeNull()
            ->and(NewsArticle::query()->published()->whereKey($draft->getKey())->exists())->toBeTrue()
            ->and($scheduled->refresh()->published_at->isFuture())->toBeTrue()
            ->and(NewsArticle::query()->published()->whereKey($scheduled->getKey())->exists())->toBeFalse();
    });

    it('tells the editor why an incomplete article cannot be published', function (): void {
        signInToNews();
        $article = draftNews(['content' => null, 'content_sections' => [newsSection(['body' => newsDoc('')])]]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->callAction('publish')
            ->assertNotified('Berita belum bisa diterbitkan');

        expect($article->refresh()->status)->toBe(CmsPublicationStatus::Draft);
    });

    it('does not publish into an inactive category', function (): void {
        signInToNews();
        $article = draftNews();
        $article->category->update(['is_active' => false]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->callAction('publish')
            ->assertNotified('Berita belum bisa diterbitkan');

        expect($article->refresh()->status)->toBe(CmsPublicationStatus::Draft);
    });

    it('archives a published article and can publish it again', function (): void {
        signInToNews();
        $article = draftNews(['status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay()]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->assertActionHidden('publish')
            ->callAction('archive');

        expect($article->refresh()->status)->toBe(CmsPublicationStatus::Archived)
            ->and(NewsArticle::query()->published()->whereKey($article->getKey())->exists())->toBeFalse();

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->assertActionHidden('archive')
            ->callAction('publish');

        expect($article->refresh()->status)->toBe(CmsPublicationStatus::Published);
    });
});

describe('autosave', function (): void {
    it('creates a draft while the editor is still typing', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        $component = Livewire::test(CreateNewsArticle::class)
            ->set('data.news_category_id', $category->getKey())
            ->set('data.title', 'Draf Otomatis');

        expect(NewsArticle::query()->where('title', 'Draf Otomatis')->value('status'))->toBe(CmsPublicationStatus::Draft);

        $component->assertSet('data.slug', 'draf-otomatis');
    });

    it('lets the editor press save after autosave already stored the draft', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->set('data.title', 'Draf Lalu Simpan')
            ->set('data.news_category_id', $category->getKey())
            ->fillForm(['content_sections' => [newsSection()]])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        expect(NewsArticle::query()->where('slug', 'draf-lalu-simpan')->count())->toBe(1);
    });

    it('does not add a suffix to the slug when the title returns to what autosave already stored', function (): void {
        signInToNews();

        Livewire::test(CreateNewsArticle::class)
            ->set('data.title', 'Judul Awal')
            ->set('data.title', 'Judul Awal Diubah')
            ->set('data.title', 'Judul Awal')
            ->assertSet('data.slug', 'judul-awal');
    });

    it('does not take over the author of an article someone else wrote', function (): void {
        signInToNews();
        $original = LtsUser::factory()->create();
        $article = draftNews(['author_id' => $original->getKey()]);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->set('data.excerpt', 'Diubah editor lain');

        expect($article->refresh()->excerpt)->toBe('Diubah editor lain')
            ->and($article->author_id)->toBe($original->getKey());
    });

    it('never rewrites a published article', function (): void {
        signInToNews();
        $article = draftNews(['status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay(), 'excerpt' => 'Asli']);

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->set('data.excerpt', 'Belum disimpan');

        expect($article->refresh()->excerpt)->toBe('Asli');
    });

    it('keeps out values the form would have rejected', function (): void {
        $actor = signInToNews();
        $article = draftNews(['tags' => ['aman'], 'stats' => [['value' => '1', 'label' => 'Tim']]]);

        app(NewsArticleDraftAutosaver::class)->save([
            'title' => 'Judul Sah',
            'news_category_id' => $article->news_category_id,
            'stats' => array_fill(0, 40, ['value' => str_repeat('a', 500), 'label' => 'Tim']),
            'tags' => array_map(fn (int $i): string => str_repeat('t', 200) . $i, range(1, 200)),
            'key_takeaways' => array_fill(0, 50, ['point' => str_repeat('p', 2000)]),
            'content_sections' => array_fill(0, 100, newsSection(['heading' => str_repeat('h', 500)])),
        ], $actor, $article);

        $article->refresh();

        expect(count($article->stats ?? []))->toBeLessThanOrEqual(4)
            ->and(count($article->tags ?? []))->toBeLessThanOrEqual(15)
            ->and(collect($article->tags)->every(fn (string $tag): bool => mb_strlen($tag) <= 50))->toBeTrue()
            ->and(count($article->key_takeaways ?? []))->toBeLessThanOrEqual(8)
            ->and(count($article->content_sections ?? []))->toBeLessThanOrEqual(30)
            ->and(collect($article->content_sections)->every(fn (array $section): bool => mb_strlen($section['heading']) <= 180))->toBeTrue()
            ->and(collect($article->stats)->every(fn (array $stat): bool => mb_strlen($stat['value']) <= 80))->toBeTrue();
    });

    it('ignores state that is not the shape the form produces', function (): void {
        $actor = signInToNews();
        $article = draftNews();

        app(NewsArticleDraftAutosaver::class)->save([
            'title' => 'Judul Sah',
            'news_category_id' => $article->news_category_id,
            'stats' => ['bukan', 'struktur', 'benar'],
            'content_sections' => ['teks biasa', 42, ['heading' => ['bukan string'], 'body' => 'teks']],
            'key_takeaways' => [['point' => ['x']], 7],
            'tags' => [['x'], 5, 'sah'],
        ], $actor, $article);

        $article->refresh();

        expect($article->stats ?? [])->toBe([])
            ->and($article->tags)->toBe(['sah'])
            ->and($article->key_takeaways ?? [])->toBe([]);

        $this->get(route('news.preview', ['slug' => $article->slug]))->assertOk();
    });
});

describe('delete', function (): void {
    it('deletes a draft with its views and hero image', function (): void {
        signInToNews();
        $article = draftNews();
        $article->addMedia(UploadedFile::fake()->image('hero.jpg'))->toMediaCollection('hero');
        NewsArticleView::query()->create(['news_article_id' => $article->getKey(), 'visitor_hash' => str_repeat('a', 64), 'viewed_at' => now()]);
        $mediaPath = $article->getFirstMedia('hero')->getPathRelativeToRoot();

        Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->callAction(DeleteAction::class)
            ->assertNotified()
            ->assertRedirect();

        expect(NewsArticle::query()->whereKey($article->getKey())->exists())->toBeFalse()
            ->and(NewsArticleView::query()->where('news_article_id', $article->getKey())->exists())->toBeFalse();
        Storage::disk('s3')->assertMissing($mediaPath);
    });

    it('deletes from the list', function (): void {
        signInToNews();
        $article = draftNews();

        Livewire::test(ListNewsArticles::class)
            ->callAction(TestAction::make('delete')->table($article))
            ->assertNotified();

        expect(NewsArticle::query()->whereKey($article->getKey())->exists())->toBeFalse();
    });
});

describe('access', function (): void {
    it('lets a viewer read the list but not create, edit, publish or delete', function (): void {
        signInToNews('cms.view');
        $article = draftNews();

        $this->get('/lts/cms/news-articles')->assertOk();
        $this->get('/lts/cms/news-articles/create')->assertForbidden();
        $this->get('/lts/cms/news-articles/' . $article->getKey() . '/edit')->assertForbidden();
        $this->get(route('news.preview', ['slug' => $article->slug]))->assertForbidden();

        Livewire::test(ListNewsArticles::class)
            ->assertActionHidden(TestAction::make('delete')->table($article));

        expect(NewsArticleResource::canCreate())->toBeFalse();
    });

    it('keeps users without CMS permission out', function (): void {
        signInToNews('lts-users.view');

        $this->get('/lts/cms/news-articles')->assertForbidden();
    });

    it('lets an editor preview a draft but the public cannot see it', function (): void {
        signInToNews();
        $article = draftNews(['title' => 'Judul Rahasia', 'slug' => 'judul-rahasia']);

        $this->get(route('news.preview', ['slug' => 'judul-rahasia']))->assertOk()->assertSee('Judul Rahasia');

        auth('lts')->logout();
        $this->get('/news/judul-rahasia')->assertNotFound();
    });
});

describe('friendly input', function (): void {
    it('stores a schedule typed in WIB as the same moment in UTC', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category, ['published_at' => '2026-12-20 09:00:00']))
            ->call('create')
            ->assertHasNoFormErrors();

        $article = NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->firstOrFail();

        expect($article->published_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-20 02:00');
    });

    it('keeps the same moment when the schedule is autosaved and then published', function (): void {
        signInToNews();
        $article = draftNews();

        $component = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
            ->set('data.published_at', '2026-12-20 09:00:00');

        expect($article->refresh()->published_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-20 02:00');

        $component->call('save')->assertHasNoFormErrors();

        expect($article->refresh()->published_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-20 02:00');
    });

    it('opens on the edit page after creating so the editor can publish', function (): void {
        signInToNews();
        $category = NewsCategory::factory()->create();

        Livewire::test(CreateNewsArticle::class)
            ->fillForm(validNewsInput($category))
            ->call('create')
            ->assertRedirect(NewsArticleResource::getUrl('edit', ['record' => NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi')->firstOrFail()]));
    });

    it('explains the steps on create and the status on edit', function (): void {
        signInToNews();

        $this->get('/lts/cms/news-articles/create')
            ->assertOk()
            ->assertSee('Cara mengisi berita')
            ->assertSee('1. Tulis berita')
            ->assertSee('Simpan sebagai draf')
            ->assertSee('Alamat berita')
            ->assertDontSee('Buat &amp; buat lainnya', false);

        $draft = draftNews();
        $this->get('/lts/cms/news-articles/' . $draft->getKey() . '/edit')->assertOk()->assertSee('Status: Draf');

        $published = draftNews(['status' => CmsPublicationStatus::Published, 'published_at' => now()->subDay()]);
        $this->get('/lts/cms/news-articles/' . $published->getKey() . '/edit')->assertOk()->assertSee('Status: Sudah terbit');

        $scheduled = draftNews(['status' => CmsPublicationStatus::Published, 'published_at' => now()->addDay()]);
        $this->get('/lts/cms/news-articles/' . $scheduled->getKey() . '/edit')->assertOk()->assertSee('Status: Terjadwal');
    });

    it('lets an editor add a category from the article form', function (): void {
        signInToNews();
        NewsCategory::factory()->create(['name' => 'Kabar Lapangan', 'slug' => 'kabar-lapangan']);

        $component = Livewire::test(CreateNewsArticle::class);
        $component->fillForm(['title' => 'Berita Baru'])
            ->callFormComponentAction('news_category_id', 'createOption', ['name' => 'Profil Pemain']);

        $category = NewsCategory::query()->where('name', 'Profil Pemain')->firstOrFail();

        expect($category->slug)->toBe('profil-pemain')
            ->and($category->is_active)->toBeTrue();

        $component->callFormComponentAction('news_category_id', 'createOption', ['name' => 'kabar lapangan'])
            ->assertHasFormComponentActionErrors(['name']);

        expect(NewsCategory::query()->count())->toBe(2);
    });

    it('hides the add category button from users who cannot manage news', function (): void {
        signInToNews('cms.view');

        expect(NewsArticleResource::canCreate())->toBeFalse();
    });
});
