<?php

use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Filament\Platform\Resources\TenantSubscriptions\Widgets\SubscriptionSummaryStats;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\TenantSubscription;
use App\Support\RupiahFormatter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Livewire;

/** @return array<string, string> The value of each card, by its label. */
function subscriptionSummary(): array
{
    return (fn (): array => collect($this->getStats())
        ->mapWithKeys(fn (Stat $stat): array => [$stat->getLabel() => $stat->getValue()])
        ->all())->call(new SubscriptionSummaryStats);
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    enableSubscriptionBilling();

    $active = TenantSubscription::factory()->create(['active_until' => '2027-01-10']);
    TenantSubscription::factory()->create(['active_until' => '2027-01-10', 'trial_ends_on' => '2027-01-10']);
    $locked = TenantSubscription::factory()->create(['active_until' => '2026-11-30']);

    SubscriptionInvoice::factory()->create([
        'subscription_id' => $active->id,
        'status' => SubscriptionInvoiceStatus::Paid,
        'total_amount' => 300_000,
        'paid_at' => '2026-12-01 05:00:00',
    ]);
    SubscriptionInvoice::factory()->create([
        'subscription_id' => $active->id,
        'status' => SubscriptionInvoiceStatus::Paid,
        'total_amount' => 900_000,
        'paid_at' => '2026-11-20 05:00:00',
    ]);
    SubscriptionInvoice::factory()->create([
        'subscription_id' => $locked->id,
        'status' => SubscriptionInvoiceStatus::Open,
        'total_amount' => 100_000,
    ]);
});

it('counts SSBs by state and adds up this month and what is still unpaid', function (): void {
    expect(subscriptionSummary())->toBe([
        'SSB aktif' => '1',
        'SSB trial' => '1',
        'SSB terkunci' => '1',
        'Pendapatan bulan ini' => RupiahFormatter::format(300_000),
        'Belum lunas' => RupiahFormatter::format(100_000),
    ]);
});

it('shows the summary above the SSB subscription list', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::actingAs(PlatformUser::factory()->create(), 'platform')
        ->test(ListTenantSubscriptions::class)
        ->assertSeeLivewire(SubscriptionSummaryStats::class);
});
