<?php

use App\Enums\CmsPublicationStatus;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('the LTS CMS demo seeder creates complete repeatable content with local media', function (): void {
    $seeder = 'Database\\Seeders\\LtsCmsDemoContentSeeder';

    $this->seed($seeder);

    $article = NewsArticle::query()->where('slug', 'pekan-pembuka-kompetisi-remaja')->firstOrFail();
    $banner = Banner::query()->where('title', 'Panggung untuk Generasi Berikutnya')->firstOrFail();
    $partner = EcosystemPartner::query()->where('name', 'BRI Liga 1')->firstOrFail();

    expect(NewsCategory::query()->count())->toBe(4)
        ->and(NewsArticle::query()->count())->toBe(7)
        ->and(NewsArticle::query()->where('status', CmsPublicationStatus::Published)->count())->toBe(5)
        ->and(Page::query()->count())->toBe(3)
        ->and(Banner::query()->count())->toBe(3)
        ->and(EcosystemPartner::query()->count())->toBe(4)
        ->and($article->getFirstMedia('hero'))->not->toBeNull()
        ->and($banner->getFirstMedia('image'))->not->toBeNull()
        ->and($partner->getFirstMedia('logo')?->mime_type)->toBe('image/webp')
        ->and($partner->getFirstMedia('logo')?->file_name)->toEndWith('.webp');

    $this->seed($seeder);

    expect(NewsCategory::query()->count())->toBe(4)
        ->and(NewsArticle::query()->count())->toBe(7)
        ->and(Page::query()->count())->toBe(3)
        ->and(Banner::query()->count())->toBe(3)
        ->and(EcosystemPartner::query()->count())->toBe(4);
});

test('the main database seeder does not create development records in production', function (): void {
    $this->app['env'] = 'production';

    $databaseSeeder = app(DatabaseSeeder::class);
    $databaseSeeder->setContainer(app());
    $databaseSeeder->run();

    expect(Tenant::query()->where('slug', 'development')->exists())->toBeFalse()
        ->and(PlatformUser::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0)
        ->and(LtsUser::query()->count())->toBe(0);
});
