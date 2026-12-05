<?php

use App\Actions\Finance\CreateFinanceBill;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\Employee;
use App\Models\FinanceBill;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('backfills missing generated identifiers and keeps them after later runs', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Bina Banua']);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'old_username',
    ]);
    $student = Student::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'name' => 'Budi Santoso',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_number' => null,
    ]);
    $ageClass = AgeClass::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Usia 12',
        'age' => 12,
        'is_active' => true,
    ]);
    $squad = Squad::query()->create([
        'tenant_id' => $tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim Utama',
        'is_active' => true,
    ]);
    $billType = BillType::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Iuran Bulanan',
        'default_amount' => 100000,
        'billing_cycle' => 'four_monthly',
        'is_active' => true,
    ]);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_category_id' => $category->id,
        'name' => 'Training Jersey',
        'sku' => null,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_product_id' => $product->id,
        'sku' => null,
    ]);
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $tenant->id,
        'buyer_user_id' => $user->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'bill_type_id' => $billType->id,
    ]);

    DB::table('students')->where('id', $student->id)->update(['student_code' => '']);
    DB::table('users')->where('id', $user->id)->update(['username' => '']);
    DB::table('employees')->where('id', $employee->id)->update(['employee_number' => '']);
    DB::table('age_classes')->where('id', $ageClass->id)->update(['code' => '']);
    DB::table('squads')->where('id', $squad->id)->update(['code' => '']);
    DB::table('bill_types')->where('id', $billType->id)->update(['code' => '']);
    DB::table('marketplace_products')->where('id', $product->id)->update(['sku' => null]);
    DB::table('marketplace_product_variants')->where('id', $variant->id)->update(['sku' => null]);
    DB::table('marketplace_orders')->where('id', $order->id)->update(['order_number' => '']);
    DB::table('finance_bills')->where('id', $bill->id)->update(['invoice_number' => '']);

    $migration = require database_path('migrations/2026_10_08_114541_backfill_missing_generated_identifier_codes.php');
    $migration->up();

    $student->refresh();
    $user->refresh();
    $employee->refresh();
    $ageClass->refresh();
    $squad->refresh();
    $billType->refresh();
    $product->refresh();
    $variant->refresh();
    $order->refresh();
    $bill->refresh();

    expect($student->student_code)->toMatch('/^66\d{4}$/')
        ->and($user->username)->toMatch('/^budi_santoso66\d{3}$/')
        ->and($employee->employee_number)->toMatch('/^official_66\d{4}$/')
        ->and($ageClass->code)->toMatch('/^usia_12_66\d{4}$/')
        ->and($squad->code)->toMatch('/^tim_utama_66\d{4}$/')
        ->and($billType->code)->toMatch('/^iuran_bulanan_66\d{4}$/')
        ->and($product->sku)->toMatch('/^SKU-TRAINING-JERSEY-66\d{6}$/')
        ->and($variant->sku)->toMatch('/^SKU-TRAINING-JERSEY-66\d{6}$/')
        ->and($order->order_number)->toMatch('/^TRXID\d{6}[A-Z0-9]{5}$/')
        ->and($bill->invoice_number)->toMatch('/^INV\/\d{4}\/\d{2}\/\d{3,}$/');

    $generatedValues = [
        $student->student_code,
        $user->username,
        $employee->employee_number,
        $ageClass->code,
        $squad->code,
        $billType->code,
        $product->sku,
        $variant->sku,
        $order->order_number,
        $bill->invoice_number,
    ];

    $migration->up();

    expect([
        $student->refresh()->student_code,
        $user->refresh()->username,
        $employee->refresh()->employee_number,
        $ageClass->refresh()->code,
        $squad->refresh()->code,
        $billType->refresh()->code,
        $product->refresh()->sku,
        $variant->refresh()->sku,
        $order->refresh()->order_number,
        $bill->refresh()->invoice_number,
    ])->toBe($generatedValues);
});

test('invoice generation uses INV/YYYY/MM/NNN sequence per tenant and month', function (): void {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $novFirst = FinanceBill::factory()->create([
        'tenant_id' => $tenantA->id,
        'issued_at' => '2026-11-05 10:00:00',
    ]);
    $novSecond = FinanceBill::factory()->create([
        'tenant_id' => $tenantA->id,
        'issued_at' => '2026-11-20 10:00:00',
    ]);
    $decFirst = FinanceBill::factory()->create([
        'tenant_id' => $tenantA->id,
        'issued_at' => '2026-12-01 10:00:00',
    ]);
    $tenantBNovFirst = FinanceBill::factory()->create([
        'tenant_id' => $tenantB->id,
        'issued_at' => '2026-11-10 10:00:00',
    ]);

    expect($novFirst->invoice_number)->toBe('INV/2026/11/001')
        ->and($novSecond->invoice_number)->toBe('INV/2026/11/002')
        ->and($decFirst->invoice_number)->toBe('INV/2026/12/001')
        ->and($tenantBNovFirst->invoice_number)->toBe('INV/2026/11/001');
});

test('invoice generation continues sequentially past 999 and skips legacy or custom numbers', function (): void {
    $tenant = Tenant::factory()->create();

    FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'invoice_number' => 'INV-LEGACY-001',
        'issued_at' => '2026-11-01 10:00:00',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'invoice_number' => 'INV/2026/11/CUSTOM',
        'issued_at' => '2026-11-01 10:00:00',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'invoice_number' => 'INV/2026/11/999',
        'issued_at' => '2026-11-01 10:00:00',
    ]);

    $thousandth = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'issued_at' => '2026-11-02 10:00:00',
    ]);
    $next = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'issued_at' => '2026-11-03 10:00:00',
    ]);

    expect($thousandth->invoice_number)->toBe('INV/2026/11/1000')
        ->and($next->invoice_number)->toBe('INV/2026/11/1001');
});

test('invoice generation resolves year and month in the tenant timezone and increments across bulk issuance', function (): void {
    $this->travelTo(Carbon::parse('2026-11-30 18:00:00', 'UTC'));

    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Admin',
        'is_system' => true,
    ]);
    $admin->roles()->attach($role->id);

    $billType = BillType::factory()->create([
        'tenant_id' => $tenant->id,
        'billing_cycle' => 'one_time',
        'default_amount' => 150000,
    ]);
    Student::factory()->count(3)->create(['tenant_id' => $tenant->id]);

    $bills = app(CreateFinanceBill::class)->createMany($admin, [
        'recipient_type' => CreateFinanceBill::TARGET_ALL,
        'bill_type_id' => $billType->id,
        'title_id' => 'Tagihan Desember',
    ]);

    expect($bills->pluck('invoice_number')->all())->toBe([
        'INV/2026/12/001',
        'INV/2026/12/002',
        'INV/2026/12/003',
    ]);
});
test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
