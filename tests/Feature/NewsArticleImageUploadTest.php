<?php

use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\CreateNewsArticle;
use App\Filament\Lts\Resources\Cms\NewsArticles\Pages\EditNewsArticle;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function newsImageUploadActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', 'cms.news.manage')->value('id'));
    $actor->roles()->attach($role->getKey());

    return $actor;
}

function assertNewsArticleMediaIsWebp(NewsArticle $article, string $collection): void
{
    $media = $article->getFirstMedia($collection);

    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe('s3')
        ->and($media->mime_type)->toBe('image/webp')
        ->and($media->file_name)->toEndWith('.webp');

    Storage::disk('s3')->assertExists($media->getPathRelativeToRoot());
}

test('news article create saves hero and author images to S3 as WebP', function (): void {
    Storage::fake('s3');
    $actor = newsImageUploadActor();
    $category = NewsCategory::factory()->create();

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateNewsArticle::class)
        ->fillForm([
            'news_category_id' => (string) $category->getKey(),
            'title' => 'Berita Dengan Foto',
            'slug' => 'berita-dengan-foto',
            'content_sections' => [[
                'heading' => 'Bagian utama',
                'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Isi berita']]]]],
            ]],
            'hero' => UploadedFile::fake()->image('hero.jpg', 1600, 900),
            'hero_alt_text' => 'Pemain merayakan gol',
            'author_avatar' => UploadedFile::fake()->image('author.png', 400, 400),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = NewsArticle::query()->where('slug', 'berita-dengan-foto')->firstOrFail();

    assertNewsArticleMediaIsWebp($article, 'hero');
    assertNewsArticleMediaIsWebp($article, 'author-avatar');
});

test('news article draft keeps its newly uploaded hero image after save', function (): void {
    Storage::fake('s3');
    $actor = newsImageUploadActor();
    $article = NewsArticle::factory()->for(NewsCategory::factory())->create([
        'slug' => 'berita-edit-foto',
        'content_sections' => [[
            'heading' => 'Bagian utama',
            'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Isi berita']]]]],
        ]],
    ]);

    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::test(EditNewsArticle::class, ['record' => $article->getKey()])
        ->set('data.hero', UploadedFile::fake()->image('updated-hero.png', 1200, 675));

    $component->call('save')->assertHasNoFormErrors();

    $article->refresh();

    assertNewsArticleMediaIsWebp($article, 'hero');
    expect($article->getMedia('hero'))->toHaveCount(1);
});
