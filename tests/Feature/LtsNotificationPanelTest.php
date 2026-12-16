<?php

use App\Livewire\LtsDatabaseNotifications;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->user = LtsUser::factory()->create(['is_active' => true]);
    $this->user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $this->actingAs($this->user, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
});

function ltsPanelNotification(LtsUser $user, string $title, string $url, ?string $category = null): void
{
    $notification = Notification::make()
        ->title($title)
        ->body('Liga Pelajar · U-12')
        ->status('warning')
        ->actions([Action::make('open')->url($url)]);

    if ($category !== null) {
        $notification->viewData(['category' => $category]);
    }

    $notification->sendToDatabase($user);
}

test('the LTS panel uses the shared notification design', function (): void {
    ltsPanelNotification($this->user, 'Pendaftaran baru', 'http://example.test/lts/competition-entries/1/edit', 'entry');

    Livewire::test(LtsDatabaseNotifications::class)
        ->assertSee('Pendaftaran baru')
        ->assertSee('Belum dibaca')
        ->assertSeeHtml('wire:key="ssb-notification-snapshot-')
        ->assertSee('yang perlu ditindaklanjuti')
        ->assertSeeHtml('openNotification(item.id)')
        ->assertDontSeeHtml('open(item.id)');

    $this->followingRedirects()->get('/lts')->assertOk()->assertSeeLivewire(LtsDatabaseNotifications::class);
});

test('LTS notifications are categorised, including ones stored without a category', function (): void {
    ltsPanelNotification($this->user, 'Tagihan lunas', 'http://example.test/lts/competition-entries/1/edit', 'payment');
    $this->travel(1)->seconds();
    ltsPanelNotification($this->user, 'Hasil belum diisi', 'http://example.test/lts/competition-matches/2/operations');

    $data = Livewire::test(LtsDatabaseNotifications::class)->instance()->getNotificationFeed()['data'];

    expect(array_column($data, 'category'))->toBe(['Pertandingan', 'Pembayaran'])
        ->and(array_column($data, 'group'))->toBe(['Hari ini', 'Hari ini'])
        ->and($data[0]['url'])->toContain('competition-matches/2/operations')
        ->and($data[0]['status'])->toBe('warning');
});

test('LTS notifications can be read and removed one by one', function (): void {
    ltsPanelNotification($this->user, 'Pertama', 'http://example.test/lts/tenant-applications');
    ltsPanelNotification($this->user, 'Kedua', 'http://example.test/lts/tenant-applications');
    [$first, $second] = $this->user->notifications()->get()->all();
    $other = LtsUser::factory()->create(['is_active' => true]);
    ltsPanelNotification($other, 'Milik orang lain', 'http://example.test/lts');
    $foreign = $other->notifications()->sole();

    Livewire::test(LtsDatabaseNotifications::class)
        ->call('markNotificationAsRead', $first->id)
        ->call('removeNotification', $second->id)
        ->call('removeNotification', $foreign->id)
        ->call('markNotificationAsRead', $foreign->id);

    expect($first->fresh()->read_at)->not->toBeNull()
        ->and($second->fresh())->toBeNull()
        ->and($foreign->fresh())->not->toBeNull()
        ->and($foreign->fresh()->read_at)->toBeNull();
});
