<?php

use App\Exports\FinancePaymentExport;
use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Filament\App\Resources\FinancePayments\Pages\ManageFinancePayments;
use App\Filament\App\Widgets\FinancePaymentSummaryStats;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('payment history provides a date range sidebar filter and summary cards', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Pembayaran']);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'title' => 'Iuran September',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'idempotency_key' => 'payment-history-test',
    ]);
    $inside = FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'amount_paid' => 450000,
        'fee_amount' => 5000,
        'paid_at' => '2026-09-10 10:00:00',
        'settled_at' => '2026-09-10 10:05:00',
    ]);

    $query = FinancePaymentResource::getEloquentQuery();
    FinancePaymentResource::applyDateRangeFilter($query, [
        'date_from' => '2026-09-01',
        'date_until' => '2026-09-30',
    ]);
    $dateRangeFields = FinancePaymentResource::dateRangeFilter()->getFormSchema();

    $component = Livewire::actingAs($this->admin)
        ->test(ManageFinancePayments::class)
        ->assertTableFilterExists('date_range')
        ->assertCanSeeTableRecords([$inside]);

    $this->get('/app/finance-payments')
        ->assertOk()
        ->assertSee('Total transaksi')
        ->assertSee('Export Excel');

    expect($query->pluck('id')->all())
        ->toBe([$inside->id])
        ->and($dateRangeFields[0]->isNative())
        ->toBeTrue()
        ->and($dateRangeFields[1]->isNative())
        ->toBeTrue()
        ->and($component->instance()->getTable()->getFiltersFormWidth())
        ->toBe(Width::Medium)
        ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
        ->toBe(2);
});

test('payment history summary follows the selected date range', function (): void {
    $createPayment = function (string $idempotencyKey, string $paidAt, int $amountPaid, int $feeAmount, ?string $settledAt): FinancePayment {
        $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
        $bill = FinanceBill::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
        ]);
        $attempt = FinancePaymentAttempt::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $bill->id,
            'idempotency_key' => $idempotencyKey,
        ]);

        return FinancePayment::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $bill->id,
            'payment_attempt_id' => $attempt->id,
            'amount_paid' => $amountPaid,
            'fee_amount' => $feeAmount,
            'paid_at' => $paidAt,
            'settled_at' => $settledAt,
        ]);
    };

    $createPayment('summary-inside', '2026-09-10 10:00:00', 450000, 5000, '2026-09-10 10:05:00');
    $createPayment('summary-outside', '2026-10-10 10:00:00', 900000, 10000, null);

    $widget = new FinancePaymentSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2026-09-01',
            'date_until' => '2026-09-30',
        ],
    ];
    $summary = (new ReflectionMethod(FinancePaymentSummaryStats::class, 'getViewData'))->invoke($widget);
    $cards = collect($summary['cards'])->keyBy('label');

    expect($cards['Total transaksi']['value'])->toBe('1')
        ->and($cards['Total dibayar']['value'])->toBe('Rp450.000')
        ->and($cards['Biaya admin']['value'])->toBe('Rp5.000')
        ->and($cards['Sudah diselesaikan']['value'])->toBe('1');
});

test('payment history export applies the selected date range', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Export Pembayaran']);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'idempotency_key' => 'export-payment-history-test',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'paid_at' => '2026-09-10 10:00:00',
    ]);

    Excel::fake();

    $this->get(route('finance-payments.export', [
        'filters' => [
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('riwayat-pembayaran.xlsx', function (FinancePaymentExport $export): bool {
        $rows = $export->collection();

        return $rows instanceof Collection
            && $rows->count() === 1
            && $rows->first()[0] === 'Siswa Export Pembayaran';
    });
});
