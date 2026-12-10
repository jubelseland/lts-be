<?php

use App\Exports\MarketplaceOrderExport;
use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Filament\App\Resources\MarketplaceOrders\Pages\ManageMarketplaceOrders;
use App\Filament\App\Resources\MarketplaceOrders\Pages\ViewMarketplaceOrder;
use App\Filament\App\Resources\MarketplaceOrders\RelationManagers\MarketplaceOrderItemsRelationManager;
use App\Filament\App\Widgets\MarketplaceOrderSummaryStats;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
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

test('marketplace order navigation badge counts orders except completed in the current tenant', function (): void {
    createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');
    createMarketplaceOrderForHistory($this->tenant, '2026-09-11 10:00:00', 'cancelled');
    createMarketplaceOrderForHistory($this->tenant, '2026-09-12 10:00:00', 'completed');

    $otherTenant = Tenant::factory()->create();
    createMarketplaceOrderForHistory($otherTenant, '2026-09-13 10:00:00');

    expect(MarketplaceOrderResource::getNavigationBadge())
        ->toBe('2')
        ->and(MarketplaceOrderResource::getNavigationBadgeColor())
        ->toBe('warning');
});

test('marketplace order history provides a date range filter, summary cards, and export action', function (): void {
    $order = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');

    $query = MarketplaceOrderResource::getEloquentQuery();
    MarketplaceOrderResource::applyDateRangeFilter($query, [
        'date_from' => '2026-09-01',
        'date_until' => '2026-09-30',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceOrders::class)
        ->assertTableFilterExists('date_range')
        ->assertCanSeeTableRecords([$order]);

    $this->get('/app/marketplace-orders')
        ->assertOk()
        ->assertSee('Total pesanan')
        ->assertSee('Export Excel');

    expect($query->pluck('id')->all())
        ->toBe([$order->id])
        ->and($component->instance()->getTable()->getFiltersFormWidth())
        ->toBe(Width::Medium)
        ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
        ->toBe(2);
});

test('marketplace order history shows product names and opens the detail in a modal', function (): void {
    $order = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');
    $firstItem = MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $order->id,
        'product_name_snapshot' => ['id' => 'Jersey Utama'],
        'variant_name_snapshot' => 'Merah',
        'size_snapshot' => 'M',
        'unit_price_snapshot' => 125000,
        'quantity' => 2,
    ]);
    $secondItem = MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $order->id,
        'product_name_snapshot' => ['id' => 'Celana Training'],
        'variant_name_snapshot' => 'Hitam',
        'size_snapshot' => 'L',
        'unit_price_snapshot' => 85000,
        'quantity' => 1,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceOrders::class)
        ->assertCanSeeTableRecords([$order])
        ->assertSee('Jersey Utama')
        ->assertTableActionVisible('view', $order);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $order->id);
    $productSummaryColumn = $component->instance()->getTable()->getColumn('product_summary')->record($record);
    $totalQuantityColumn = $component->instance()->getTable()->getColumn('total_quantity')->record($record);

    expect($record->relationLoaded('orderItems'))->toBeTrue()
        ->and($record->orderItems)->toHaveCount(2);

    expect($productSummaryColumn->getState())
        ->toBe('Jersey Utama - Merah / M (2 unit), Celana Training - Hitam / L (1 unit)')
        ->and($productSummaryColumn->getCharacterLimit())->toBe(60)
        ->and($productSummaryColumn->getCharacterLimitEnd())->toBe('...')
        ->and($productSummaryColumn->getLineClamp())->toBe(1)
        ->and($totalQuantityColumn->getState())->toBe(3);

    expect($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('buyer.student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue();

    $component
        ->mountTableAction('view', $order)
        ->assertMountedActionModalSee([
            'Detail pesanan',
            'Informasi pesanan',
        ]);

    Livewire::actingAs($this->admin)
        ->test(MarketplaceOrderItemsRelationManager::class, [
            'ownerRecord' => $order,
            'pageClass' => ViewMarketplaceOrder::class,
        ])
        ->assertCanSeeTableRecords([$firstItem, $secondItem])
        ->assertSee('Jersey Utama')
        ->assertSee('Celana Training')
        ->assertSee('Merah / M');
});

test('marketplace order table and export show the student name and student code', function (): void {
    $order = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $order->buyer_user_id,
        'name' => 'Siswa Pesanan',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceOrders::class)
        ->assertCanSeeTableRecords([$order]);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $order->id);
    $table = $component->instance()->getTable();

    expect($table->getColumn('buyer.student.student_code')->isToggledHiddenByDefault())->toBeTrue()
        ->and($table->getColumn('buyer.student.name')->getLabel())->toBe('Siswa')
        ->and($table->getColumn('buyer.student.student_code')->record($record)->getState())->toBe($student->student_code)
        ->and($table->getColumn('buyer.student.name')->record($record)->getState())->toBe('Siswa Pesanan');

    $export = new MarketplaceOrderExport(MarketplaceOrderResource::getEloquentQuery()->whereKey($order->id), $this->admin);
    $row = $export->collection()->first();

    expect($export->headings())->toContain('Kode siswa', 'Siswa')
        ->and($row[2])->toBe($student->student_code)
        ->and($row[3])->toBe('Siswa Pesanan');
});

test('marketplace order summary follows the selected date range', function (): void {
    $inside = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00', 'completed');
    createMarketplaceOrderForHistory($this->tenant, '2026-10-10 10:00:00', 'completed');
    MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $inside->id,
        'marketplace_product_id' => MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'unit_price_snapshot' => 450000,
        'quantity' => 2,
    ]);

    $widget = new MarketplaceOrderSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2026-09-01',
            'date_until' => '2026-09-30',
        ],
    ];
    $summary = (new ReflectionMethod(MarketplaceOrderSummaryStats::class, 'getViewData'))->invoke($widget);
    $cards = collect($summary['cards'])->keyBy('label');

    expect($cards['Total pesanan']['value'])->toBe('1')
        ->and($cards['Menunggu pembayaran']['value'])->toBe('0')
        ->and($cards['Selesai']['value'])->toBe('1')
        ->and($cards['Total penjualan']['value'])->toBe('Rp900.000');
});

test('marketplace order export applies the selected date range', function (): void {
    createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');
    createMarketplaceOrderForHistory($this->tenant, '2026-10-10 10:00:00');

    Excel::fake();

    $this->get(route('marketplace-orders.export', [
        'filters' => [
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('riwayat-pesanan.xlsx', function (MarketplaceOrderExport $export): bool {
        $rows = $export->collection();

        return $rows instanceof Collection && $rows->count() === 1;
    });
});

test('marketplace order product filter narrows both the table and Excel export', function (): void {
    $orderedProduct = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id, 'name' => ['id' => 'Jersey Pilihan']]);
    $otherProduct = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id, 'name' => ['id' => 'Kaos Lain']]);
    $matchingOrder = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');
    $otherOrder = createMarketplaceOrderForHistory($this->tenant, '2026-09-11 10:00:00');

    MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $matchingOrder->id,
        'marketplace_product_id' => $orderedProduct->id,
    ]);
    MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $otherOrder->id,
        'marketplace_product_id' => $otherProduct->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceOrders::class)
        ->assertTableFilterExists('product')
        ->filterTable('product', $orderedProduct->id)
        ->assertCanSeeTableRecords([$matchingOrder])
        ->assertCanNotSeeTableRecords([$otherOrder]);

    Excel::fake();

    $this->get(route('marketplace-orders.export', [
        'filters' => ['product' => ['value' => $orderedProduct->id]],
    ]))->assertOk();

    Excel::assertDownloaded('riwayat-pesanan.xlsx', function (MarketplaceOrderExport $export) use ($matchingOrder): bool {
        $rows = $export->collection();

        return $rows instanceof Collection
            && $rows->count() === 1
            && $rows->first()[0] === $matchingOrder->order_number;
    });
});

test('marketplace order detail exposes the completion action with payment and sales note fields', function (): void {
    $order = createMarketplaceOrderForHistory($this->tenant, '2026-09-10 10:00:00');

    Livewire::actingAs($this->admin)
        ->test(ViewMarketplaceOrder::class, ['record' => $order->id])
        ->assertActionVisible('complete')
        ->mountAction('complete')
        ->fillForm([
            'payment_method' => 'transfer',
            'sale_note' => 'Dibayar melalui transfer bank.',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Pesanan berhasil di-ACC');

    expect($order->refresh()->status)
        ->toBe('completed')
        ->and($order->payment_method)->toBe('transfer')
        ->and($order->sale_note)->toBe('Dibayar melalui transfer bank.')
        ->and($order->completed_by)->toBe($this->admin->id);
});

function createMarketplaceOrderForHistory(Tenant $tenant, string $createdAt, string $status = 'pending'): MarketplaceOrder
{
    $buyer = User::factory()->create(['tenant_id' => $tenant->id]);

    return MarketplaceOrder::factory()->create([
        'tenant_id' => $tenant->id,
        'buyer_user_id' => $buyer->id,
        'status' => $status,
        'payment_method' => $status === 'completed' ? 'cash' : null,
        'completed_at' => $status === 'completed' ? $createdAt : null,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
}
