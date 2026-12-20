<?php

use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\CreateNewsCategory;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\EditNewsCategory;
use App\Filament\Lts\Resources\Cms\NewsCategories\Pages\ListNewsCategories;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsCategory;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

function newsCategoryActor(string $permission = 'cms.news.manage'): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permission)->value('id'));
    $actor->roles()->attach($role->getKey());

    return $actor;
}

function signInToNewsCategories(string $permission = 'cms.news.manage'): void
{
    test()->actingAs(newsCategoryActor($permission), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
}

describe('create', function (): void {
    it('saves a valid category', function (): void {
        signInToNewsCategories();

        Livewire::test(CreateNewsCategory::class)
            ->fillForm(['name' => 'Kabar Lapangan', 'slug' => 'kabar-lapangan', 'description' => 'Berita dari pinggir lapangan.', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect();

        $category = NewsCategory::query()->where('slug', 'kabar-lapangan')->firstOrFail();

        expect($category->name)->toBe('Kabar Lapangan')
            ->and($category->description)->toBe('Berita dari pinggir lapangan.')
            ->and($category->is_active)->toBeTrue();
    });

    it('fills the slug from the name and keeps it unique', function (): void {
        signInToNewsCategories();
        NewsCategory::factory()->create(['name' => 'Kabar Lapangan', 'slug' => 'kabar-lapangan']);

        Livewire::test(CreateNewsCategory::class)
            ->set('data.name', 'Kabar Lapangan!')
            ->assertSet('data.slug', 'kabar-lapangan-2');
    });

    it('is active by default and the description is optional', function (): void {
        signInToNewsCategories();

        Livewire::test(CreateNewsCategory::class)
            ->assertSet('data.is_active', true)
            ->fillForm(['name' => 'Tanpa Deskripsi', 'slug' => 'tanpa-deskripsi'])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(NewsCategory::query()->where('slug', 'tanpa-deskripsi')->value('description'))->toBeNull();
    });

    it('rejects invalid input', function (array $input, array $errors): void {
        signInToNewsCategories();
        NewsCategory::factory()->create(['name' => 'Sudah Ada', 'slug' => 'sudah-ada']);

        Livewire::test(CreateNewsCategory::class)
            ->fillForm($input)
            ->call('create')
            ->assertHasFormErrors($errors);

        expect(NewsCategory::query()->count())->toBe(1);
    })->with([
        'name is required' => [['name' => '', 'slug' => 'abc'], ['name' => 'required']],
        'slug is required' => [['name' => 'Abc', 'slug' => ''], ['slug' => 'required']],
        'name is too long' => [['name' => str_repeat('a', 151), 'slug' => 'abc'], ['name' => 'max']],
        'slug is too long' => [['name' => 'Abc', 'slug' => str_repeat('a', 221)], ['slug' => 'max']],
        'slug with spaces' => [['name' => 'Abc', 'slug' => 'ada spasi'], ['slug' => 'regex']],
        'slug with capitals' => [['name' => 'Abc', 'slug' => 'Kabar-Lapangan'], ['slug' => 'regex']],
        'slug with underscores' => [['name' => 'Abc', 'slug' => 'kabar_lapangan'], ['slug' => 'regex']],
        'slug with edge dashes' => [['name' => 'Abc', 'slug' => '-kabar-'], ['slug' => 'regex']],
        'slug already taken' => [['name' => 'Abc', 'slug' => 'sudah-ada'], ['slug' => 'unique']],
        'name already taken' => [['name' => 'Sudah Ada', 'slug' => 'lain'], ['name' => 'Nama kategori sudah digunakan.']],
        'name taken in another letter case' => [['name' => 'sudah ada', 'slug' => 'lain'], ['name' => 'Nama kategori sudah digunakan.']],
        'name of only spaces' => [['name' => '   ', 'slug' => 'abc'], ['name' => 'required']],
        'description is too long' => [['name' => 'Abc', 'slug' => 'abc', 'description' => str_repeat('a', 2001)], ['description' => 'max']],
    ]);

    it('trims the name before saving', function (): void {
        signInToNewsCategories();

        Livewire::test(CreateNewsCategory::class)
            ->fillForm(['name' => '  Kabar Lapangan  ', 'slug' => 'kabar-lapangan'])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(NewsCategory::query()->where('slug', 'kabar-lapangan')->value('name'))->toBe('Kabar Lapangan');
    });
});

describe('edit', function (): void {
    it('loads the stored values and saves changes', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create(['name' => 'Lama', 'slug' => 'lama', 'description' => 'Deskripsi lama', 'is_active' => true]);

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->assertFormSet(['name' => 'Lama', 'slug' => 'lama', 'description' => 'Deskripsi lama', 'is_active' => true])
            ->fillForm(['name' => 'Baru', 'slug' => 'baru', 'description' => null, 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $category->refresh();

        expect($category->name)->toBe('Baru')
            ->and($category->slug)->toBe('baru')
            ->and($category->description)->toBeNull()
            ->and($category->is_active)->toBeFalse();
    });

    it('keeps its own name and slug without a uniqueness error', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create(['name' => 'Kabar', 'slug' => 'kabar']);

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->fillForm(['description' => 'Diperbarui'])
            ->call('save')
            ->assertHasNoFormErrors();
    });

    it('does not rewrite the slug when the name changes', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create(['name' => 'Kabar', 'slug' => 'kabar']);

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->set('data.name', 'Kabar Terbaru')
            ->assertSet('data.slug', 'kabar');
    });

    it('rejects a name or slug that belongs to another category', function (): void {
        signInToNewsCategories();
        NewsCategory::factory()->create(['name' => 'Milik Lain', 'slug' => 'milik-lain']);
        $category = NewsCategory::factory()->create(['name' => 'Saya', 'slug' => 'saya']);

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->fillForm(['name' => 'Milik Lain', 'slug' => 'milik-lain'])
            ->call('save')
            ->assertHasFormErrors(['name' => 'Nama kategori sudah digunakan.', 'slug' => 'unique']);

        expect($category->refresh()->slug)->toBe('saya');
    });

    it('rejects invalid input', function (array $input, array $errors): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create(['name' => 'Saya', 'slug' => 'saya']);

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->fillForm($input)
            ->call('save')
            ->assertHasFormErrors($errors);

        expect($category->refresh()->name)->toBe('Saya');
    })->with([
        'name is required' => [['name' => ''], ['name' => 'required']],
        'slug is required' => [['slug' => ''], ['slug' => 'required']],
        'slug with spaces' => [['slug' => 'ada spasi'], ['slug' => 'regex']],
        'name is too long' => [['name' => str_repeat('a', 151)], ['name' => 'max']],
        'description is too long' => [['description' => str_repeat('a', 2001)], ['description' => 'max']],
    ]);
});

describe('delete', function (): void {
    it('deletes a category nobody uses', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create();

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->callAction(DeleteAction::class)
            ->assertNotified()
            ->assertRedirect();

        expect(NewsCategory::query()->whereKey($category->getKey())->exists())->toBeFalse();
    });

    it('deletes from the list too', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create();

        Livewire::test(ListNewsCategories::class)
            ->callAction(TestAction::make('delete')->table($category))
            ->assertNotified();

        expect(NewsCategory::query()->whereKey($category->getKey())->exists())->toBeFalse();
    });

    it('refuses to delete a category that still has articles', function (): void {
        signInToNewsCategories();
        $category = NewsCategory::factory()->create();
        NewsArticle::factory()->for($category, 'category')->create();

        Livewire::test(EditNewsCategory::class, ['record' => $category->getKey()])
            ->assertActionDisabled(DeleteAction::class)
            ->callAction(DeleteAction::class);

        Livewire::test(ListNewsCategories::class)
            ->assertActionDisabled(TestAction::make('delete')->table($category));

        expect(NewsCategory::query()->whereKey($category->getKey())->exists())->toBeTrue()
            ->and(NewsCategoryResource::deleteBlockerDescription($category->loadCount('articles')))->toBe('Tidak dapat dihapus karena masih digunakan oleh 1 berita.');
    });
});

describe('list', function (): void {
    it('shows each category with its article count and status', function (): void {
        signInToNewsCategories();
        $busy = NewsCategory::factory()->create(['name' => 'Ramai']);
        NewsArticle::factory()->count(2)->for($busy, 'category')->create();
        $idle = NewsCategory::factory()->create(['name' => 'Sepi', 'is_active' => false]);

        Livewire::test(ListNewsCategories::class)
            ->assertCanSeeTableRecords([$busy, $idle])
            ->assertTableColumnStateSet('articles_count', 2, $busy)
            ->assertTableColumnStateSet('articles_count', 0, $idle)
            ->searchTable('Sepi')
            ->assertCanSeeTableRecords([$idle])
            ->assertCanNotSeeTableRecords([$busy]);
    });
});

describe('access', function (): void {
    it('lets a viewer read the list but not create, edit or delete', function (): void {
        signInToNewsCategories('cms.view');
        $category = NewsCategory::factory()->create();

        $this->get('/lts/cms/news-categories')->assertOk();
        $this->get('/lts/cms/news-categories/create')->assertForbidden();
        $this->get('/lts/cms/news-categories/' . $category->getKey() . '/edit')->assertForbidden();

        Livewire::test(ListNewsCategories::class)
            ->assertActionHidden(TestAction::make('delete')->table($category));
    });

    it('keeps users without any CMS permission out', function (): void {
        signInToNewsCategories('lts-users.view');

        $this->get('/lts/cms/news-categories')->assertForbidden();
    });
});

describe('where categories are used', function (): void {
    it('only offers active categories on the public news pages', function (): void {
        NewsCategory::factory()->create(['slug' => 'aktif', 'is_active' => true]);
        NewsCategory::factory()->create(['slug' => 'nonaktif', 'is_active' => false]);

        $this->get('/news/category/aktif')->assertOk();
        $this->get('/news/category/nonaktif')->assertNotFound();
    });
});
