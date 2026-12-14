<?php

use App\Enums\PlatformQrisUsage;
use App\Filament\Platform\Resources\PlatformQris\Pages\ManagePlatformQris;
use App\Models\PlatformPaymentMethod;
use App\Models\PlatformQris;
use App\Models\PlatformUser;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('keeps one active QRIS per usage', function (): void {
    $both = PlatformQris::factory()->create(['usages' => ['student_bill', 'subscription']]);
    $billing = PlatformQris::factory()->create(['usages' => ['subscription']]);

    expect(PlatformQris::activeFor(PlatformQrisUsage::Subscription)?->is($billing))->toBeTrue()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::StudentBill)?->is($both))->toBeTrue()
        ->and($both->refresh()->usages)->toBe(['student_bill'])
        ->and($both->is_active)->toBeTrue();
});

it('keeps a QRIS without a usage as an unused spare', function (): void {
    $spare = PlatformQris::factory()->create(['usages' => []]);

    expect($spare->is_active)->toBeFalse()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::StudentBill))->toBeNull()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::Subscription))->toBeNull();
});

it('keeps the subscription QRIS available when the QRIS method is switched off for SSBs', function (): void {
    PlatformQris::factory()->create(['usages' => ['student_bill', 'subscription']]);
    PlatformPaymentMethod::query()->where('code', 'qris')->firstOrFail()->update(['is_active' => false]);

    expect(PlatformQris::activeFor(PlatformQrisUsage::StudentBill))->toBeNull()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::Subscription))->not->toBeNull();
});

it('lets a platform admin add a second QRIS for subscriptions', function (): void {
    Storage::fake('s3');
    PlatformQris::factory()->create();
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')
        ->test(ManagePlatformQris::class)
        ->callAction(CreateAction::class, [
            'name' => 'QRIS Langganan',
            'photo_qris' => UploadedFile::fake()->image('qris.png', 300, 300),
            'usages' => ['subscription'],
        ])
        ->assertHasNoFormErrors();

    expect(PlatformQris::query()->count())->toBe(2)
        ->and(PlatformQris::activeFor(PlatformQrisUsage::Subscription)?->name)->toBe('QRIS Langganan');
});
