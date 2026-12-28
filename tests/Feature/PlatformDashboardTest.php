<?php

use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionType;
use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\Platform\Pages\Dashboard;
use App\Filament\Platform\Widgets\PlatformActionQueue;
use App\Filament\Platform\Widgets\PlatformKeyStats;
use App\Filament\Platform\Widgets\PlatformRevenueChart;
use App\Filament\Platform\Widgets\PlatformRevenueHero;
use App\Filament\Platform\Widgets\PlatformSsbGrowthChart;
use App\Filament\Platform\Widgets\PlatformSubscriptionChart;
use App\Filament\Platform\Widgets\PlatformTransactionChart;
use App\Filament\Platform\Widgets\PlatformWatchlists;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SsbWallet;
use App\Models\SsbWithdrawal;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Queries\PlatformDashboardQuery;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    enableSubscriptionBilling();
});

function dashboardInvoice(Tenant $tenant, array $attributes = []): SubscriptionInvoice
{
    return SubscriptionInvoice::factory()->create([
        'subscription_id' => TenantSubscription::query()->where('tenant_id', $tenant->id)->value('id')
            ?? TenantSubscription::factory()->create(['tenant_id' => $tenant->id])->id,
        'status' => SubscriptionInvoiceStatus::Paid,
        'total_amount' => 100_000,
        'price_amount' => 100_000,
        'mdr_basis_points' => 70,
        'paid_at' => '2026-12-10 03:00:00',
        ...$attributes,
    ]);
}

function dashboardStudentPayment(Tenant $tenant, array $attributes = []): FinancePaymentAttempt
{
    return FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'provider' => FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS,
        'status' => 'paid',
        'amount' => 500_000,
        'payer_fee_amount' => 5_000,
        'mdr_amount' => 3_000,
        'platform_fee_amount' => 2_000,
        'receiver_net_amount' => 500_000,
        'reviewed_at' => '2026-12-11 03:00:00',
        ...$attributes,
    ]);
}

function dashboardCompetitionPayment(array $attributes = []): CompetitionPayment
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create();
    $entry = CompetitionEntry::factory()->for($category, 'category')->create();

    return CompetitionPayment::factory()->create([
        'competition_invoice_id' => CompetitionInvoice::factory()->create(['competition_entry_id' => $entry->id])->id,
        'amount' => 1_000_000,
        'payer_fee_amount' => 8_000,
        'mdr_amount' => 7_000,
        'platform_fee_amount' => 10_000,
        'method' => CompetitionPaymentMethod::Qris,
        'status' => CompetitionPaymentStatus::Verified,
        'reviewed_at' => '2026-12-12 03:00:00',
        ...$attributes,
    ]);
}

function dashboardData(): PlatformDashboardQuery
{
    return app(PlatformDashboardQuery::class);
}

it('adds up the three revenue sources and what was processed to earn them', function (): void {
    $tenant = Tenant::factory()->create();
    dashboardInvoice($tenant);
    dashboardStudentPayment($tenant);
    dashboardCompetitionPayment();

    $revenue = dashboardData()->revenue('6');

    expect($revenue['sources']['subscription'])->toBe(['revenue' => 99_300, 'volume' => 100_000, 'count' => 1])
        ->and($revenue['sources']['student_bill'])->toBe(['revenue' => 2_000, 'volume' => 505_000, 'count' => 1])
        ->and($revenue['sources']['competition'])->toBe(['revenue' => 10_000, 'volume' => 1_008_000, 'count' => 1])
        ->and($revenue['total'])->toBe(111_300)
        ->and($revenue['volume'])->toBe(1_613_000)
        ->and($revenue['count'])->toBe(3)
        ->and($revenue['mdr'])->toBe(10_700);
});

it('counts only money that was actually approved', function (): void {
    $tenant = Tenant::factory()->create();
    dashboardInvoice($tenant, ['status' => SubscriptionInvoiceStatus::Open, 'paid_at' => null]);
    dashboardStudentPayment($tenant, ['status' => 'pending', 'reviewed_at' => null]);
    dashboardStudentPayment($tenant, ['provider' => 'offline']);
    dashboardCompetitionPayment(['status' => CompetitionPaymentStatus::Rejected]);
    dashboardCompetitionPayment(['voided_at' => '2026-12-13 03:00:00']);

    expect(dashboardData()->revenue('6')['total'])->toBe(0);
});

it('compares the period with the same stretch right before it', function (): void {
    $tenant = Tenant::factory()->create();
    dashboardStudentPayment($tenant, ['platform_fee_amount' => 3_000, 'reviewed_at' => '2026-12-10 03:00:00']);
    dashboardStudentPayment($tenant, ['platform_fee_amount' => 2_000, 'reviewed_at' => '2026-11-12 03:00:00']);

    $revenue = dashboardData()->revenue('30d');

    expect($revenue['total'])->toBe(3_000)
        ->and($revenue['previous'])->toBe(2_000)
        ->and($revenue['change'])->toBe(50.0);
});

it('has no percentage to show when nothing came in before', function (): void {
    dashboardStudentPayment(Tenant::factory()->create());

    expect(dashboardData()->revenue('6')['change'])->toBeNull();
});

it('groups the trend by Jakarta month, or by day for the last 30 days', function (): void {
    $tenant = Tenant::factory()->create();
    // 30 November 20:00 UTC is already 1 December in Jakarta.
    dashboardStudentPayment($tenant, ['reviewed_at' => '2026-11-30 20:00:00']);

    $monthly = dashboardData()->trend('3');
    $daily = dashboardData()->trend('30d');

    expect($monthly['labels'])->toHaveCount(3)
        ->and($monthly['revenue']['student_bill'])->toBe([0, 0, 2_000])
        ->and($monthly['volume']['student_bill'])->toBe([0, 0, 505_000])
        ->and($daily['labels'])->toHaveCount(30)
        ->and(array_sum($daily['revenue']['student_bill']))->toBe(2_000);
});

it('ranks the SSBs that bring in the most', function (): void {
    $small = Tenant::factory()->create(['name' => 'SSB Kecil']);
    $big = Tenant::factory()->create(['name' => 'SSB Besar']);
    dashboardStudentPayment($small);
    dashboardInvoice($big);

    expect(dashboardData()->topTenants('6'))->toBe([
        ['name' => 'SSB Besar', 'revenue' => 99_300, 'volume' => 100_000],
        ['name' => 'SSB Kecil', 'revenue' => 2_000, 'volume' => 505_000],
    ]);
});

it('lists what is waiting for Platform', function (): void {
    SubscriptionPaymentProof::factory()->create();
    dashboardStudentPayment(Tenant::factory()->create(), ['status' => 'pending', 'reviewed_at' => null]);
    SsbWithdrawal::factory()->create(['amount' => 250_000]);

    $queue = dashboardData()->actionQueue();

    expect($queue['subscription_proofs'])->toBe(1)
        ->and($queue['student_proofs'])->toBe(1)
        ->and($queue['withdrawals'])->toBe(1)
        ->and($queue['withdrawal_amount'])->toBe(250_000);
});

it('shows subscription health and the monthly value of paying SSBs', function (): void {
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Uji Medium', 'cycles' => cycles([12 => 1_200_000])]);
    TenantSubscription::factory()->create(['plan_id' => $plan->id, 'month_count' => 12, 'active_until' => '2027-06-01']);
    TenantSubscription::factory()->create(['plan_id' => $plan->id, 'month_count' => 12, 'active_until' => '2026-12-18', 'trial_ends_on' => '2026-12-18']);
    TenantSubscription::factory()->create(['plan_id' => $plan->id, 'month_count' => 12, 'active_until' => '2026-01-01']);
    Tenant::factory()->create();

    $saas = dashboardData()->saas();

    expect($saas)->toMatchArray(['tenants' => 4, 'active' => 1, 'trial' => 1, 'ending' => 1, 'locked' => 1, 'unsubscribed' => 1, 'mrr' => 100_000])
        ->and($saas['plans'])->toBe([['name' => 'Paket Uji Medium', 'count' => 3]]);
});

it('lists subscriptions ending soon, nearest first', function (): void {
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Uji Basic']);
    $later = Tenant::factory()->create(['name' => 'SSB Nanti']);
    $sooner = Tenant::factory()->create(['name' => 'SSB Segera']);
    TenantSubscription::factory()->create(['tenant_id' => $later->id, 'plan_id' => $plan->id, 'active_until' => '2026-12-28']);
    TenantSubscription::factory()->create(['tenant_id' => $sooner->id, 'plan_id' => $plan->id, 'active_until' => '2026-12-18']);
    TenantSubscription::factory()->create(['plan_id' => $plan->id, 'active_until' => '2027-03-01']);

    $ending = dashboardData()->endingSoon();

    expect(array_column($ending, 'name'))->toBe(['SSB Segera', 'SSB Nanti'])
        ->and($ending[0])->toMatchArray(['plan' => 'Paket Uji Basic', 'days' => 2]);
});

it('reports the money held for SSBs and new SSBs per month', function (): void {
    $tenant = Tenant::factory()->create(['created_at' => '2026-11-05 03:00:00']);
    SsbWallet::factory()->create(['tenant_id' => $tenant->id, 'balance_amount' => 750_000]);

    expect(dashboardData()->wallets('6')['balance'])->toBe(750_000)
        ->and(dashboardData()->newTenants('3')['values'])->toBe([0, 1, 0]);
});

it('stacks the three revenue sources in the revenue chart', function (): void {
    dashboardStudentPayment(Tenant::factory()->create());
    $chart = Livewire::test(PlatformRevenueChart::class, ['pageFilters' => ['period' => '3']])->instance();

    $data = (new ReflectionMethod($chart, 'getData'))->invoke($chart);

    expect(array_column($data['datasets'], 'label'))->toBe(['Langganan SSB', 'Biaya tagihan siswa', 'Biaya kompetisi'])
        ->and($data['datasets'][1]['data'])->toBe([0, 0, 2_000]);
});

it('renders the whole dashboard for an active platform user', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'SSB Uji Dashboard']);
    dashboardInvoice($tenant);
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    $this->get('/platform')
        ->assertOk()
        ->assertSeeLivewire(PlatformRevenueHero::class)
        ->assertSeeLivewire(PlatformActionQueue::class)
        ->assertSeeLivewire(PlatformKeyStats::class)
        ->assertSeeLivewire(PlatformWatchlists::class);

    Livewire::test(PlatformRevenueHero::class, ['pageFilters' => ['period' => '6']])
        ->assertSee('Pendapatan platform')
        ->assertSee('Rp99.300');
    Livewire::test(PlatformActionQueue::class)->assertSee('Penarikan menunggu transfer');
    Livewire::test(PlatformKeyStats::class, ['pageFilters' => ['period' => '6']])->assertSee('Pendapatan berulang bulanan');
    Livewire::test(PlatformWatchlists::class, ['pageFilters' => ['period' => '6']])->assertSee('SSB Uji Dashboard');
    Livewire::test(PlatformSubscriptionChart::class)->assertOk();
    Livewire::test(PlatformTransactionChart::class, ['pageFilters' => ['period' => '30d']])->assertOk();
    Livewire::test(PlatformSsbGrowthChart::class, ['pageFilters' => ['period' => '12']])->assertOk();
});

it('links to the public home page right below the dashboard menu', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');

    $this->get('/platform')
        ->assertOk()
        ->assertSeeInOrder(['Dashboard', 'href="' . route('home') . '"', 'Halaman Beranda', 'Kelola SSB'], false);
});

it('leaves subscriptions off the dashboard of a dedicated installation', function (): void {
    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => null]);
    dashboardInvoice(Tenant::factory()->create());

    expect(PlatformSubscriptionChart::canView())->toBeFalse()
        ->and(dashboardData()->revenue('6')['sources'])->toHaveKeys(['student_bill', 'competition'])
        ->not->toHaveKey('subscription');
});

it('closes the dashboard to inactive platform users', function (): void {
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform');

    $this->get('/platform')->assertForbidden();
});

it('offers four periods and defaults to six months', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(Dashboard::class)->assertSet('filters.period', '6');

    expect(PlatformDashboardQuery::normalizePeriod('999'))->toBe('6')
        ->and(PlatformDashboardQuery::normalizePeriod('30d'))->toBe('30d');
});
