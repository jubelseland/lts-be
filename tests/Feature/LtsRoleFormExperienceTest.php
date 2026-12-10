<?php

use App\Filament\Lts\Resources\Roles\Pages\CreateLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\EditLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\ListLtsRoles;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
});

function selectedPermissionKeys(string $roleKey): array
{
    return LtsRole::query()->where('key', $roleKey)->firstOrFail()->permissions()->orderBy('key')->pluck('key')->all();
}

test('the role form shows localized permission groups, labels and the access summary', function (): void {
    Livewire::test(CreateLtsRole::class)
        ->assertSee('Klub & Pemain')
        ->assertSee('Kelola kompetisi')
        ->assertSee('Dapat membuka dan melihat data.')
        ->assertSee('Ringkasan akses')
        ->assertSee('Belum ada akses')
        ->assertDontSee('Manage clubs');
});

test('the role key is generated from the name until it is edited by hand', function (): void {
    Livewire::test(CreateLtsRole::class)
        ->fillForm(['name' => 'Editor Konten Utama'])
        ->assertFormSet(['key' => 'editor-konten-utama'])
        ->fillForm(['key' => 'konten'])
        ->fillForm(['name' => 'Nama Lain'])
        ->assertFormSet(['key' => 'konten']);
});

test('copying an existing role fills its permissions and the new role is saved with them', function (): void {
    $source = LtsRole::query()->where('key', 'content-admin')->firstOrFail();

    Livewire::test(CreateLtsRole::class)
        ->fillForm(['name' => 'Editor Salinan', 'copy_from_role_id' => $source->getKey()])
        ->assertSee('6 ')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(selectedPermissionKeys('editor-salinan'))
        ->toBe(selectedPermissionKeys('content-admin'));
});

test('the view only preset selects every view permission and none that change data', function (): void {
    Livewire::test(CreateLtsRole::class)
        ->fillForm(['name' => 'Pengamat'])
        ->callAction(TestAction::make('selectViewOnly')->schemaComponent('permissions'))
        ->call('create')
        ->assertHasNoFormErrors();

    $keys = selectedPermissionKeys('pengamat');

    expect($keys)->not->toBeEmpty()
        ->and(collect($keys)->every(fn (string $key): bool => str_ends_with($key, '.view')))->toBeTrue();
});

test('the clear preset removes a copied selection', function (): void {
    $source = LtsRole::query()->where('key', 'content-admin')->firstOrFail();

    Livewire::test(CreateLtsRole::class)
        ->fillForm(['name' => 'Kosong', 'copy_from_role_id' => $source->getKey()])
        ->callAction(TestAction::make('clearPermissions')->schemaComponent('permissions'))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(selectedPermissionKeys('kosong'))->toBe([]);
});

test('editing a custom role keeps its key locked and hides the copy selector', function (): void {
    $role = LtsRole::factory()->create(['key' => 'peran-kustom', 'is_system' => false]);

    Livewire::test(EditLtsRole::class, ['record' => $role->getKey()])
        ->assertFormFieldIsDisabled('key')
        ->assertFormFieldHidden('copy_from_role_id');
});

test('a custom role permissions can be changed from the table with the improved modal', function (): void {
    $role = LtsRole::factory()->create(['key' => 'peran-kustom', 'is_system' => false]);
    $view = LtsPermission::query()->where('key', 'cms.view')->firstOrFail();
    $manage = LtsPermission::query()->where('key', 'cms.news.manage')->firstOrFail();
    $role->permissions()->attach($view->getKey());

    $page = Livewire::test(ListLtsRoles::class)
        ->mountAction(TestAction::make('managePermissions')->table($role));
    $action = $page->instance()->getMountedAction();

    expect($action->getModalHeading())->toBe('Ubah izin: ' . $role->name)
        ->and($action->getModalSubmitAction())->not->toBeNull()
        ->and($action->isModalSlideOver())->toBeTrue();

    Livewire::test(ListLtsRoles::class)
        ->callAction(TestAction::make('managePermissions')->table($role), data: [
            'permission_groups' => ['cms' => [(string) $view->getKey(), (string) $manage->getKey()]],
        ])
        ->assertNotified('Izin peran diperbarui');

    expect($role->permissions()->orderBy('key')->pluck('key')->all())->toBe(['cms.news.manage', 'cms.view']);
});

test('a system role permissions are shown read only in the table and cannot be saved', function (): void {
    $role = LtsRole::query()->where('key', 'content-admin')->firstOrFail();
    $before = $role->permissions()->orderBy('key')->pluck('key')->all();

    $page = Livewire::test(ListLtsRoles::class)
        ->mountAction(TestAction::make('managePermissions')->table($role));
    $action = $page->instance()->getMountedAction();

    expect($action->getLabel())->toBe('Lihat izin')
        ->and($action->getModalHeading())->toBe('Izin: ' . $role->name)
        ->and($action->getModalDescription())->toContain('hanya bisa dilihat')
        ->and($action->getModalSubmitAction())->toBeNull();

    Livewire::test(ListLtsRoles::class)
        ->callAction(TestAction::make('managePermissions')->table($role), data: ['permission_groups' => []])
        ->assertForbidden();

    expect($role->permissions()->orderBy('key')->pluck('key')->all())->toBe($before);
});
