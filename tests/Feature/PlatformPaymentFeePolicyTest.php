<?php

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Filament\Platform\Pages\PaymentFeeConfiguration;
use App\Models\PaymentFeePolicy;
use App\Models\PaymentFeePolicyHistory;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\PaymentFeeCalculator;
use App\Services\PaymentFeePolicyResolver;
use App\Services\PaymentFeePolicyService;
use App\Services\PaymentFeeSimulator;
use App\Support\RupiahFormatter;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function globalPolicy(PaymentFeePurpose $purpose): PaymentFeePolicy
{
    return PaymentFeePolicy::query()->where('purpose', $purpose->value)->whereNull('tenant_id')->firstOrFail();
}

function actingAsPlatformUser(): PlatformUser
{
    $user = PlatformUser::factory()->create();

    test()->actingAs($user, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return $user;
}

it('seeds one global policy per purpose with no platform fee, the platform bearing subscription MDR', function (): void {
    expect(PaymentFeePolicy::query()->count())->toBe(3);

    foreach (PaymentFeePurpose::cases() as $purpose) {
        $policy = globalPolicy($purpose);

        expect($policy->platform_fee_mode)->toBe(PlatformFeeMode::Fixed)
            ->and($policy->platform_fee_fixed_amount)->toBe(0)
            ->and($policy->estimated_mdr_basis_points)->toBe(70)
            ->and($policy->payer_share_basis_points)->toBe($purpose === PaymentFeePurpose::Subscription ? 0 : 10_000)
            ->and($policy->version)->toBe(1);
    }
});

it('refuses a second global policy for the same purpose', function (): void {
    expect(fn () => PaymentFeePolicy::query()->create(['purpose' => PaymentFeePurpose::StudentBill]))
        ->toThrow(QueryException::class);
});

it('resolves the SSB override for student bills and falls back to the global policy', function (): void {
    $actor = PlatformUser::factory()->create();
    $withOverride = Tenant::factory()->create();
    $withoutOverride = Tenant::factory()->create();
    $override = app(PaymentFeePolicyService::class)->createTenantOverride((string) $withOverride->getKey(), ['payer_share_basis_points' => 5_000], $actor);
    $resolver = app(PaymentFeePolicyResolver::class);

    expect($resolver->resolve(PaymentFeePurpose::StudentBill, (string) $withOverride->getKey())->is($override))->toBeTrue()
        ->and($resolver->resolve(PaymentFeePurpose::StudentBill, (string) $withoutOverride->getKey())->is(globalPolicy(PaymentFeePurpose::StudentBill)))->toBeTrue()
        ->and($resolver->resolve(PaymentFeePurpose::StudentBill)->is(globalPolicy(PaymentFeePurpose::StudentBill)))->toBeTrue()
        ->and($resolver->resolve(PaymentFeePurpose::Competition, (string) $withOverride->getKey())->is(globalPolicy(PaymentFeePurpose::Competition)))->toBeTrue();
});

it('falls back to built-in defaults when no policy row exists', function (): void {
    PaymentFeePolicy::query()->delete();

    $policy = app(PaymentFeePolicyResolver::class)->resolve(PaymentFeePurpose::Competition);

    expect($policy->exists)->toBeFalse()
        ->and($policy->payer_share_basis_points)->toBe(10_000)
        ->and($policy->platform_fee_fixed_amount)->toBe(0);
});

it('updates a policy, bumps the version and records before and after in history', function (): void {
    $actor = PlatformUser::factory()->create();
    $policy = globalPolicy(PaymentFeePurpose::StudentBill);

    $updated = app(PaymentFeePolicyService::class)->update($policy, [
        'platform_fee_mode' => 'percentage',
        'platform_fee_basis_points' => 150,
        'payer_share_basis_points' => 6_000,
    ], $actor);

    expect($updated->version)->toBe(2)
        ->and($updated->platform_fee_mode)->toBe(PlatformFeeMode::Percentage)
        ->and($updated->platform_fee_basis_points)->toBe(150)
        ->and($updated->payer_share_basis_points)->toBe(6_000)
        ->and($updated->updated_by_platform_user_id)->toBe($actor->getKey());

    $history = PaymentFeePolicyHistory::query()->where('payment_fee_policy_id', $policy->getKey())->sole();

    expect($history->action)->toBe('updated')
        ->and($history->version)->toBe(2)
        ->and($history->platform_user_id)->toBe($actor->getKey())
        ->and($history->before)->toMatchArray(['platform_fee_mode' => 'fixed', 'payer_share_basis_points' => 10_000])
        ->and($history->after)->toMatchArray(['platform_fee_mode' => 'percentage', 'payer_share_basis_points' => 6_000]);
});

it('does not bump the version or write history when nothing changed', function (): void {
    $actor = PlatformUser::factory()->create();
    $policy = globalPolicy(PaymentFeePurpose::Competition);

    $unchanged = app(PaymentFeePolicyService::class)->update($policy, ['payer_share_basis_points' => 10_000], $actor);

    expect($unchanged->version)->toBe(1)
        ->and(PaymentFeePolicyHistory::query()->count())->toBe(0);
});

it('rejects out-of-range configuration', function (array $data, string $errorKey): void {
    $actor = PlatformUser::factory()->create();
    $policy = globalPolicy(PaymentFeePurpose::StudentBill);

    try {
        app(PaymentFeePolicyService::class)->update($policy, $data, $actor);
        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($errorKey);
    }

    expect($policy->refresh()->version)->toBe(1);
})->with([
    'payer share above 100%' => [['payer_share_basis_points' => 10_001], 'payer_share_basis_points'],
    'negative payer share' => [['payer_share_basis_points' => -1], 'payer_share_basis_points'],
    'MDR of 100%' => [['estimated_mdr_basis_points' => 10_000], 'estimated_mdr_basis_points'],
    'fee percentage above 100%' => [['platform_fee_mode' => 'percentage', 'platform_fee_basis_points' => 10_001], 'platform_fee_basis_points'],
    'negative fixed fee' => [['platform_fee_fixed_amount' => -1], 'platform_fee_fixed_amount'],
    'unknown mode' => [['platform_fee_mode' => 'weekly'], 'platform_fee_mode'],
]);

it('creates an SSB override that starts from the global values, only once per SSB', function (): void {
    $actor = PlatformUser::factory()->create();
    $tenant = Tenant::factory()->create();
    $service = app(PaymentFeePolicyService::class);
    $service->update(globalPolicy(PaymentFeePurpose::StudentBill), ['platform_fee_fixed_amount' => 2_000], $actor);

    $override = $service->createTenantOverride((string) $tenant->getKey(), ['payer_share_basis_points' => 4_000], $actor);

    expect($override->purpose)->toBe(PaymentFeePurpose::StudentBill)
        ->and($override->tenant_id)->toBe($tenant->getKey())
        ->and($override->platform_fee_fixed_amount)->toBe(2_000)
        ->and($override->payer_share_basis_points)->toBe(4_000)
        ->and($override->histories()->sole()->action)->toBe('created');

    expect(fn () => $service->createTenantOverride((string) $tenant->getKey(), [], $actor))
        ->toThrow(ValidationException::class);
});

it('never deletes a global policy', function (): void {
    expect(fn () => app(PaymentFeePolicyService::class)->deleteTenantOverride(globalPolicy(PaymentFeePurpose::Competition)))
        ->toThrow(ValidationException::class);

    expect(PaymentFeePolicy::query()->count())->toBe(3);
});

it('keeps the platform policy page behind platform login', function (): void {
    $this->get('/platform/payment-fee-policies')->assertRedirect();

    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->get('/platform/payment-fee-policies')
        ->assertOk()
        ->assertSee('Konfigurasi Biaya Pembayaran dan Penarikan')
        ->assertSee('Simpan Konfigurasi Global')
        ->assertSee('Pengaturan per SSB');
});

it('shows stored global policies as percentages when the page opens', function (): void {
    actingAsPlatformUser();

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertFormSet([
            'student_bill.platform_fee_mode' => PlatformFeeMode::Fixed,
            'student_bill.mdr_percent' => 0.7,
            'student_bill.payer_mode' => 'payer',
            'student_bill.payer_percent' => 100.0,
            'competition.payer_mode' => 'payer',
            'sim_student_bill' => 150_000,
            'sim_competition' => 1_500_000,
        ]);
});

it('saves both global policies from the single form converting percents to basis points', function (): void {
    actingAsPlatformUser();

    Livewire::test(PaymentFeeConfiguration::class)
        ->fillForm([
            'student_bill.platform_fee_mode' => 'fixed',
            'student_bill.platform_fee_fixed_amount' => 2_500,
            'student_bill.mdr_percent' => 0.6,
            'student_bill.payer_mode' => 'custom',
            'student_bill.payer_percent' => 40,
            'competition.platform_fee_mode' => 'percentage',
            'competition.platform_fee_percent' => 1.5,
            'competition.payer_mode' => 'split',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Konfigurasi global disimpan');

    $studentBill = globalPolicy(PaymentFeePurpose::StudentBill);
    $competition = globalPolicy(PaymentFeePurpose::Competition);

    expect($studentBill->platform_fee_fixed_amount)->toBe(2_500)
        ->and($studentBill->estimated_mdr_basis_points)->toBe(60)
        ->and($studentBill->payer_share_basis_points)->toBe(4_000)
        ->and($studentBill->version)->toBe(2)
        ->and($competition->platform_fee_mode)->toBe(PlatformFeeMode::Percentage)
        ->and($competition->platform_fee_basis_points)->toBe(150)
        ->and($competition->payer_share_basis_points)->toBe(5_000);
});

it('applies the preset payer share when a preset button is chosen', function (): void {
    actingAsPlatformUser();

    Livewire::test(PaymentFeeConfiguration::class)
        ->fillForm(['student_bill.payer_mode' => 'receiver'])
        ->assertFormSet(['student_bill.payer_percent' => 0])
        ->fillForm(['student_bill.payer_mode' => 'split'])
        ->assertFormSet(['student_bill.payer_percent' => 50])
        ->call('save')
        ->assertNotified('Konfigurasi global disimpan');

    expect(globalPolicy(PaymentFeePurpose::StudentBill)->payer_share_basis_points)->toBe(5_000);
});

it('rejects a payer share above 100% in the global form and keeps stored values', function (): void {
    actingAsPlatformUser();

    Livewire::test(PaymentFeeConfiguration::class)
        ->fillForm(['competition.payer_mode' => 'custom', 'competition.payer_percent' => 120])
        ->call('save')
        ->assertHasFormErrors(['competition.payer_percent']);

    expect(globalPolicy(PaymentFeePurpose::Competition)->payer_share_basis_points)->toBe(10_000);
});

it('shows burden summary cards for active SSBs using overrides and the global policy', function (): void {
    $actor = actingAsPlatformUser();
    $service = app(PaymentFeePolicyService::class);
    $shared = Tenant::factory()->create();
    $schoolPays = Tenant::factory()->create();
    Tenant::factory()->create();
    Tenant::factory()->create(['status' => 'inactive']);
    $service->createTenantOverride((string) $shared->getKey(), ['payer_share_basis_points' => 5_000], $actor);
    $service->createTenantOverride((string) $schoolPays->getKey(), ['payer_share_basis_points' => 0], $actor);

    expect($service->studentBillBurdenDistribution())->toBe(['payer' => 1, 'receiver' => 1, 'shared' => 1, 'total' => 3]);

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertSee('Ditanggung Siswa')
        ->assertSee('dari 3 SSB aktif');
});

it('lists active SSBs with effective values and global or custom source', function (): void {
    $actor = actingAsPlatformUser();
    $custom = Tenant::factory()->create(['name' => 'SSB Garuda Muda']);
    $plain = Tenant::factory()->create(['name' => 'SSB Merpati']);
    $inactive = Tenant::factory()->create(['name' => 'SSB Nonaktif', 'status' => 'inactive']);
    app(PaymentFeePolicyService::class)->createTenantOverride((string) $custom->getKey(), ['payer_share_basis_points' => 4_000], $actor);

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertCanSeeTableRecords([$custom, $plain])
        ->assertCanNotSeeTableRecords([$inactive])
        ->assertSee('Siswa 40% · SSB 60%')
        ->assertTableActionVisible('resetToGlobal', $custom)
        ->assertTableActionHidden('resetToGlobal', $plain)
        ->filterTable('source', 'custom')
        ->assertCanSeeTableRecords([$custom])
        ->assertCanNotSeeTableRecords([$plain])
        ->filterTable('source', 'global')
        ->assertCanSeeTableRecords([$plain])
        ->assertCanNotSeeTableRecords([$custom])
        ->resetTableFilters()
        ->searchTable('Merpati')
        ->assertCanSeeTableRecords([$plain])
        ->assertCanNotSeeTableRecords([$custom]);
});

it('prefills the SSB override form from the effective global policy', function (): void {
    actingAsPlatformUser();
    $tenant = Tenant::factory()->create();

    Livewire::test(PaymentFeeConfiguration::class)
        ->mountTableAction('customize', $tenant)
        ->assertTableActionDataSet([
            'mdr_percent' => 0.7,
            'payer_mode' => 'payer',
            'payer_percent' => 100.0,
            'simulation_amount' => 150_000,
        ]);
});

it('creates and then updates an SSB override with a free percentage split', function (): void {
    actingAsPlatformUser();
    $tenant = Tenant::factory()->create();

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('customize')->table($tenant), [
            'custom_fee' => true,
            'platform_fee_mode' => 'percentage',
            'platform_fee_percent' => 1.5,
            'mdr_percent' => 0.7,
            'payer_mode' => 'custom',
            'payer_percent' => 70,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $override = PaymentFeePolicy::query()->where('tenant_id', $tenant->getKey())->sole();

    expect($override->platform_fee_mode)->toBe(PlatformFeeMode::Percentage)
        ->and($override->platform_fee_basis_points)->toBe(150)
        ->and($override->estimated_mdr_basis_points)->toBe(70)
        ->and($override->payer_share_basis_points)->toBe(7_000);

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('customize')->table($tenant), [
            'custom_fee' => true,
            'platform_fee_mode' => 'percentage',
            'platform_fee_percent' => 1.5,
            'mdr_percent' => 0.7,
            'payer_mode' => 'receiver',
            'payer_percent' => 0,
        ])
        ->assertNotified();

    expect(PaymentFeePolicy::query()->where('tenant_id', $tenant->getKey())->count())->toBe(1)
        ->and($override->refresh()->payer_share_basis_points)->toBe(0)
        ->and($override->version)->toBe(2);
});

it('rejects an SSB override payer share above 100%', function (): void {
    actingAsPlatformUser();
    $tenant = Tenant::factory()->create();

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('customize')->table($tenant), [
            'custom_fee' => true,
            'platform_fee_mode' => 'fixed',
            'platform_fee_fixed_amount' => 0,
            'mdr_percent' => 0.7,
            'payer_mode' => 'custom',
            'payer_percent' => 120,
        ])
        ->assertHasFormErrors(['payer_percent']);

    expect(PaymentFeePolicy::query()->whereNotNull('tenant_id')->count())->toBe(0);
});

it('resets an SSB override back to the global policy but keeps the global policies', function (): void {
    $actor = actingAsPlatformUser();
    $tenant = Tenant::factory()->create();
    $override = app(PaymentFeePolicyService::class)->createTenantOverride((string) $tenant->getKey(), [], $actor);

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('resetToGlobal')->table($tenant))
        ->assertNotified();

    expect(PaymentFeePolicy::query()->whereKey($override->getKey())->exists())->toBeFalse()
        ->and(PaymentFeePolicy::query()->count())->toBe(3);
});

it('simulates a split from form values given in percent', function (): void {
    $html = app(PaymentFeeSimulator::class)->simulate(PaymentFeePurpose::StudentBill, [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => 2000,
        'mdr_percent' => 0.7,
        'payer_percent' => 60,
    ], 150000)->toHtml();

    expect($html)->toContain('Rp151.838')
        ->and($html)->toContain('Rp148.775')
        ->and($html)->toContain('Biaya ditanggung Siswa (60%)')
        ->and($html)->toContain('Biaya ditanggung SSB (40%)')
        ->and($html)->toContain('MDR QRIS (0,7% dari total dibayar)')
        ->and($html)->toContain('Pendapatan platform');
});

it('simulates a percentage platform fee for competitions using the sample amount by default', function (): void {
    $html = app(PaymentFeeSimulator::class)->simulate(PaymentFeePurpose::Competition, [
        'platform_fee_mode' => 'percentage',
        'platform_fee_percent' => 0.01,
        'mdr_percent' => 0.7,
        'payer_percent' => 100,
    ], null)->toHtml();

    expect($html)->toContain('Rp1.500.000')
        ->and($html)->toContain('Diterima bersih LTS')
        ->and($html)->toContain('Total yang dibayar SSB');
});

it('explains in the simulation when the receiver cannot cover the fees', function (): void {
    $html = app(PaymentFeeSimulator::class)->simulate(PaymentFeePurpose::StudentBill, [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => 5000,
        'mdr_percent' => 0.7,
        'payer_percent' => 0,
    ], 1000)->toHtml();

    expect($html)->toContain('Nominal pembayaran tidak mencukupi')
        ->and($html)->not->toContain('Total yang dibayar');
});

it('formats Rupiah inputs with a dot as thousands separator and saves plain integers', function (): void {
    actingAsPlatformUser();

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertSee('$money', false)
        ->fillForm(['student_bill.platform_fee_fixed_amount' => '12.500'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(globalPolicy(PaymentFeePurpose::StudentBill)->platform_fee_fixed_amount)->toBe(12_500);
});

it('reads dotted Rupiah live state as whole Rupiah in the simulation', function (): void {
    $html = app(PaymentFeeSimulator::class)->simulate(PaymentFeePurpose::StudentBill, [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => '2.000',
        'mdr_percent' => 0.7,
        'payer_percent' => 100,
    ], '150.000')->toHtml();

    $expected = app(PaymentFeeCalculator::class)->calculate(150_000, PlatformFeeMode::Fixed, 2_000, 70, 10_000);

    expect($html)->toContain('Rp150.000')
        ->and($html)->toContain('Rp2.000')
        ->and($html)->toContain(RupiahFormatter::format($expected->grossAmount))
        ->and($expected->platformFeeAmount)->toBe(2_000);
});
