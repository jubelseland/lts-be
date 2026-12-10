<?php

use App\Filament\Lts\Resources\Roles\LtsRoleResource;
use App\Models\LtsPermission;
use App\Rules\ReservedCmsPageSlug;
use App\Support\LtsPermissionCatalog;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('the CMS gallery module is tenant scoped and is not exposed by LTS or the public site', function (): void {
    expect(Route::has('filament.ssb.resources.galleries.index'))->toBeTrue()
        ->and(Route::has('filament.lts.resources.cms.galleries.index'))->toBeFalse()
        ->and(Route::has('gallery.index'))->toBeFalse()
        ->and(Route::has('gallery.show'))->toBeFalse();

    $this->get('/app/galleries')->assertNotFound();
    $this->get('/lts/cms/galleries')->assertNotFound();
    $this->get('/gallery')->assertNotFound();
    $this->get('/')->assertOk()->assertDontSee('Galeri');
    expect(ReservedCmsPageSlug::isReserved('gallery'))->toBeFalse();
});

test('the retired gallery permission is no longer offered by LTS authorization', function (): void {
    $permissions = array_column(LtsPermissionCatalog::permissions(), 'key');
    $roles = LtsPermissionCatalog::roles();

    expect($permissions)->not->toContain('cms.galleries.manage')
        ->and($roles['content-admin']['permissions'])->not->toContain('cms.galleries.manage');
});

test('retired gallery grants can no longer be assigned to LTS roles', function (): void {
    $permission = LtsPermission::factory()->create(['key' => 'cms.galleries.manage']);

    expect(fn () => LtsRoleResource::permissionIds([$permission->getKey()]))
        ->toThrow(HttpException::class);
});
