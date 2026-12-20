<?php

use App\Livewire\SsbDatabaseNotifications;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->tenant->settings()->updateOrCreate([], ['timezone' => 'Asia/Jakarta']);
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($this->user);
});

function panelNotification(User $user, string $title, Carbon $createdAt, string $type = 'finance_payment_attempt_created'): Notification
{
    return Notification::factory()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        'type' => $type,
        'title' => ['id' => $title, 'en' => $title],
        'message' => ['id' => 'Isi', 'en' => 'Body'],
        'data' => [],
        'read_at' => null,
        'created_at' => $createdAt,
    ]);
}

afterEach(function (): void {
    Carbon::setTestNow();
});

test('notifications are grouped by the tenant day and labelled by category', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-10 18:00:00', 'UTC'));
    panelNotification($this->user, 'Lewat tengah malam WIB', Carbon::parse('2026-09-10 17:30:00', 'UTC'));
    panelNotification($this->user, 'Sebelum tengah malam WIB', Carbon::parse('2026-09-10 16:30:00', 'UTC'), 'announcement');
    panelNotification($this->user, 'Lama', Carbon::parse('2026-09-01 10:00:00', 'UTC'), 'student_leave_submitted');

    $feed = app(SsbDatabaseNotifications::class)->getNotificationFeed();

    expect(array_column($feed['data'], 'group'))->toBe(['Hari ini', 'Kemarin', 'Sebelumnya'])
        ->and(array_column($feed['data'], 'category'))->toBe(['Pembayaran', 'Pengumuman', 'Izin'])
        ->and($feed['data'][0]['timestamp'])->toBeGreaterThan($feed['data'][1]['timestamp']);
});

test('the panel receives server data without rebuilding its own state', function (): void {
    panelNotification($this->user, 'Bukti pembayaran baru', now());

    Livewire::test(SsbDatabaseNotifications::class)
        ->assertSeeHtml('wire:key="ssb-notification-snapshot-')
        ->assertSeeHtml('x-init="sync(')
        ->assertSee('Bukti pembayaran baru')
        ->assertSee('Tandai dibaca')
        ->assertSee('Hapus notifikasi');
});

test('loading a page of the feed does not re-render the panel', function (): void {
    panelNotification($this->user, 'Bukti pembayaran baru', now());

    $component = Livewire::test(SsbDatabaseNotifications::class)
        ->call('getNotificationFeed', 1, 'unread');

    expect($component->effects)->not->toHaveKey('html');
});
