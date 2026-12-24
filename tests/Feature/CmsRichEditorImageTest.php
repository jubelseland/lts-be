<?php

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\EditNewsArticle;
use App\Filament\Lts\Resources\Cms\Pages\Pages\CreatePage;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\RichEditorStorage;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    app(LtsAuthorizationSynchronizer::class)->sync();
    $editor = LtsUser::factory()->create();
    $editor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $this->actingAs($editor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
});

/** @return array<string, mixed> */
function richDocument(string $text, ?string $imageId = null, ?string $src = null): array
{
    return ['type' => 'doc', 'content' => array_values(array_filter([
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]],
        $imageId === null ? null : ['type' => 'paragraph', 'content' => [['type' => 'image', 'attrs' => ['id' => $imageId, 'src' => $src, 'alt' => null]]]],
    ]))];
}

/** @return array<string, mixed> */
function richImage(array $document): array
{
    return $document['content'][1]['content'][0]['attrs'];
}

/** Adds an image the way the editor does: a temporary upload first, then an image node that points to it. */
function addRichImage(Testable $page, string $field, string $text): string
{
    $id = (string) Str::uuid();
    $page->set("componentFileAttachments.data.{$field}.{$id}", UploadedFile::fake()->image('foto.jpg', 800, 600))
        ->set("data.{$field}", richDocument($text, $id, 'https://app.test/preview-file/sementara.jpg'));

    return $id;
}

function draftArticle(array $sections): NewsArticle
{
    return NewsArticle::factory()->for(NewsCategory::factory()->create(['is_active' => true]), 'category')->create([
        'status' => CmsPublicationStatus::Draft,
        'published_at' => null,
        'content_sections' => $sections,
    ]);
}

test('images stored in any article section load again on the edit page and can be saved', function (): void {
    $first = 'rich-editor/cms-news/satu.webp';
    $second = 'rich-editor/cms-news/dua.webp';
    $article = draftArticle([
        ['heading' => 'Satu', 'body' => richDocument('Isi satu', $first)],
        ['heading' => 'Dua', 'body' => richDocument('Isi dua', $second)],
    ]);

    $page = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()]);
    $sections = array_values($page->get('data.content_sections'));

    expect(richImage($sections[0]['body'])['src'])->toBe(RichEditorStorage::url($first, 'rich-editor/cms-news'))
        ->and(richImage($sections[1]['body'])['src'])->toBe(RichEditorStorage::url($second, 'rich-editor/cms-news'));

    $page->call('save')->assertHasNoFormErrors();

    expect(richImage($article->fresh()->content_sections[1]['body'])['id'])->toBe($second);
});

test('an image that does not belong to the article is still refused', function (): void {
    $article = draftArticle([['heading' => 'Satu', 'body' => richDocument('Isi satu')]]);
    $article->update(['status' => CmsPublicationStatus::Published, 'published_at' => now()]);

    $page = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()]);
    $key = array_key_first($page->get('data.content_sections'));

    $page->set("data.content_sections.{$key}.body", richDocument('Isi satu', 'rich-editor/cms-news/milik-berita-lain.webp'))
        ->call('save')
        ->assertHasFormErrors(["content_sections.{$key}.body"]);
});

test('a new article keeps the images of every section in its autosaved draft and stores each file once', function (): void {
    $page = Livewire::test(CreateNewsArticle::class)
        ->set('data.news_category_id', (string) NewsCategory::factory()->create(['is_active' => true])->getKey())
        ->set('data.title', 'Berita Bergambar');
    $first = array_key_first($page->get('data.content_sections'));
    $page->set("data.content_sections.{$first}.heading", 'Satu')
        ->set('data.content_sections.kedua', ['heading' => 'Dua', 'body' => richDocument('Isi dua'), 'quote_text' => null, 'quote_author' => null]);

    $temporaryId = addRichImage($page, "content_sections.{$first}.body", 'Isi satu');
    addRichImage($page, 'content_sections.kedua.body', 'Isi dua');

    $article = NewsArticle::query()->sole();
    $paths = array_map(fn (array $section): string => richImage($section['body'])['id'], $article->content_sections);

    expect($paths)->toHaveCount(2)->each->toStartWith('rich-editor/cms-news/')
        ->and(Storage::disk('s3')->allFiles('rich-editor'))->toEqualCanonicalizing($paths)
        ->and(richImage($page->get("data.content_sections.{$first}.body"))['id'])->toBe($temporaryId);

    $this->get(route('news.preview', ['slug' => $article->slug]))->assertOk()->assertSee(basename($paths[0]))->assertSee(basename($paths[1]));

    $page->call('create')->assertHasNoFormErrors();

    expect(array_map(fn (array $section): string => richImage($section['body'])['id'], $article->fresh()->content_sections))->toBe($paths)
        ->and(Storage::disk('s3')->allFiles('rich-editor'))->toHaveCount(2);
});

test('an image added on the edit page is published without pressing save first', function (): void {
    $article = draftArticle([['heading' => 'Satu', 'body' => richDocument('Isi satu')]]);
    $page = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()]);
    $key = array_key_first($page->get('data.content_sections'));

    addRichImage($page, "content_sections.{$key}.body", 'Isi satu');
    $page->callAction('publish')->assertNotified('Berita diterbitkan');

    $path = richImage($article->fresh()->content_sections[0]['body'])['id'];
    Storage::disk('s3')->assertExists($path);

    expect($article->fresh()->status)->toBe(CmsPublicationStatus::Published)
        ->and(richImage(array_values($page->get('data.content_sections'))[0]['body'])['src'])->toBe(RichEditorStorage::url($path, 'rich-editor/cms-news'));

    $this->get(route('news.detail', ['slug' => $article->slug]))->assertOk()->assertSee(basename($path));
});

test('a new CMS page keeps its rich editor image in the autosaved draft', function (): void {
    $page = Livewire::test(CreatePage::class)->set('data.title', 'Halaman Bergambar');
    addRichImage($page, 'content', 'Isi halaman');

    $path = richImage(Page::query()->sole()->content)['id'];
    Storage::disk('s3')->assertExists($path);

    $page->call('create')->assertHasNoFormErrors();

    expect(richImage(Page::query()->sole()->content)['id'])->toBe($path)
        ->and(Storage::disk('s3')->allFiles('rich-editor'))->toBe([$path]);
});
