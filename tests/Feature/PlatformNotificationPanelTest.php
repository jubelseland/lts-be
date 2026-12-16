<?php

use App\Livewire\PlatformDatabaseNotifications;
use App\Models\PlatformUser;
use App\Services\PlatformWorkflowNotificationService;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->user = PlatformUser::factory()->create();
    $this->actingAs($this->user, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
});

test('the Platform panel shows the shared notification design', function (): void {
    $application = makeTenantApplication(['academy_name' => 'SSB Bintang Timur']);
    app(PlatformWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());

    Livewire::test(PlatformDatabaseNotifications::class)
        ->assertSee('Pendaftaran SSB baru menunggu peninjauan')
        ->assertSee('SSB Bintang Timur')
        ->assertSee('penarikan dana');

    $this->get('/platform')->assertOk()->assertSeeLivewire(PlatformDatabaseNotifications::class);
});

test('only active Platform admins are notified, with a relative link and a category', function (): void {
    $inactive = PlatformUser::factory()->create(['is_active' => false]);
    $application = makeTenantApplication();

    app(PlatformWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());

    $item = Livewire::test(PlatformDatabaseNotifications::class)->instance()->getNotificationFeed()['data'][0];

    expect($inactive->notifications()->count())->toBe(0)
        ->and($item['url'])->toBe('/platform/tenant-applications')
        ->and($item['category'])->toBe('Pendaftaran SSB')
        ->and($item['status'])->toBe('warning');
});

test('a Platform admin can read and remove only their own notifications', function (): void {
    $other = PlatformUser::factory()->create();
    app(PlatformWorkflowNotificationService::class)->tenantApplicationSubmitted((string) makeTenantApplication()->getKey());
    $own = $this->user->notifications()->sole();
    $foreign = $other->notifications()->sole();

    Livewire::test(PlatformDatabaseNotifications::class)
        ->call('removeNotification', $foreign->id)
        ->call('markNotificationAsRead', $own->id);

    expect($own->fresh()->read_at)->not->toBeNull()
        ->and($foreign->fresh())->not->toBeNull();

    Livewire::test(PlatformDatabaseNotifications::class)->call('removeNotification', $own->id);

    expect($own->fresh())->toBeNull();
});
