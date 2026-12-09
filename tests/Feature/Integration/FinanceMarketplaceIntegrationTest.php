<?php

use App\Actions\Finance\CreateFinanceBill;
use App\Actions\Finance\SettleFinancePayment;
use App\Actions\Marketplace\CompleteMarketplaceOrder;
use App\Jobs\DispatchNotificationPushes;
use App\Jobs\SendNotificationPush;
use App\Models\AgeClass;
use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\StudentScholarship;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('finance billing precedence and historical snapshots are preserved', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'default_amount' => 100, 'billing_cycle' => 'one_time']);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'PHASE05-A']);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    BillingRule::factory()->create(['tenant_id' => $this->tenant->id, 'bill_type_id' => $billType->id, 'squad_id' => $squad->id, 'amount' => 300]);
    BillingRule::factory()->create(['tenant_id' => $this->tenant->id, 'bill_type_id' => $billType->id, 'age_class_id' => $ageClass->id, 'amount' => 200]);

    $overrideStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::query()->create(['tenant_id' => $this->tenant->id, 'student_id' => $overrideStudent->student->id, 'squad_id' => $squad->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $override = StudentFeeOverride::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $overrideStudent->student->id, 'bill_type_id' => $billType->id, 'amount' => 400]);
    $overrideBill = app(CreateFinanceBill::class)($admin, ['student_id' => $overrideStudent->student->id, 'bill_type_id' => $billType->id, 'title' => 'Override']);

    $squadStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::query()->create(['tenant_id' => $this->tenant->id, 'student_id' => $squadStudent->student->id, 'squad_id' => $squad->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $squadBill = app(CreateFinanceBill::class)($admin, ['student_id' => $squadStudent->student->id, 'bill_type_id' => $billType->id, 'title' => 'Squad']);

    $ageOnlySquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $ageStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::query()->create(['tenant_id' => $this->tenant->id, 'student_id' => $ageStudent->student->id, 'squad_id' => $ageOnlySquad->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $ageBill = app(CreateFinanceBill::class)($admin, ['student_id' => $ageStudent->student->id, 'bill_type_id' => $billType->id, 'title' => 'Age']);

    $defaultStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $defaultBill = app(CreateFinanceBill::class)($admin, ['student_id' => $defaultStudent->student->id, 'bill_type_id' => $billType->id, 'title' => 'Default']);

    $scholarshipStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 10]);
    StudentScholarship::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $scholarshipStudent->student->id, 'scholarship_id' => $scholarship->id]);
    $scholarshipBill = app(CreateFinanceBill::class)($admin, ['student_id' => $scholarshipStudent->student->id, 'bill_type_id' => $billType->id, 'title' => 'Scholarship']);

    expect((float) $overrideBill->original_amount)->toBe(400.0)
        ->and((float) $squadBill->original_amount)->toBe(300.0)
        ->and((float) $ageBill->original_amount)->toBe(200.0)
        ->and((float) $defaultBill->original_amount)->toBe(100.0)
        ->and((float) $scholarshipBill->discount_amount)->toBe(10.0)
        ->and((float) $scholarshipBill->amount_due)->toBe(90.0);

    $override->update(['amount' => 999]);
    expect((float) $overrideBill->refresh()->original_amount)->toBe(400.0)
        ->and((float) $overrideBill->amount_due)->toBe(400.0);
});

test('finance bills can be issued to all students, an age group, or a class', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'default_amount' => 100, 'billing_cycle' => 'one_time']);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'PHASE05-B', 'age' => 12]);
    $otherAgeClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'PHASE05-C', 'age' => 13]);
    $class = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $otherClass = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $otherAgeClass->id]);
    $allStudents = User::factory()->count(3)->asStudent()->create(['tenant_id' => $this->tenant->id]);

    $allBills = app(CreateFinanceBill::class)->createMany($admin, [
        'recipient_type' => CreateFinanceBill::TARGET_ALL,
        'bill_type_id' => $billType->id,
        'title' => 'Iuran semua siswa',
    ]);

    expect($allBills)->toHaveCount(Student::query()->where('tenant_id', $this->tenant->id)->count())
        ->and(FinanceBill::query()->where('title->id', 'Iuran semua siswa')->count())->toBe($allBills->count());

    StudentSquadMembership::query()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $allStudents[0]->student->id,
        'squad_id' => $class->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    StudentSquadMembership::query()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $allStudents[1]->student->id,
        'squad_id' => $otherClass->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $ageBills = app(CreateFinanceBill::class)->createMany($admin, [
        'recipient_type' => CreateFinanceBill::TARGET_AGE_CLASS,
        'age_class_id' => $ageClass->id,
        'bill_type_id' => $billType->id,
        'title' => 'Iuran kelompok usia',
    ]);
    $classBills = app(CreateFinanceBill::class)->createMany($admin, [
        'recipient_type' => CreateFinanceBill::TARGET_SQUAD,
        'squad_id' => $class->id,
        'bill_type_id' => $billType->id,
        'title' => 'Iuran kelas',
    ]);

    expect($ageBills)->toHaveCount(1)
        ->and($ageBills->first()->student_id)->toBe($allStudents[0]->student->id)
        ->and($classBills)->toHaveCount(1)
        ->and($classBills->first()->student_id)->toBe($allStudents[0]->student->id);
});

test('finance payment attempts settle in parts and reject duplicate pending submissions', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'original_amount' => 500, 'amount_due' => 500]);
    $studentToken = $student->createToken('phase-12-finance')->plainTextToken;

    $transferMethodId = (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id');
    $cashMethodId = (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'cash')->value('id');
    $first = $this->withToken($studentToken)->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 300, 'payment_method_id' => $transferMethodId])->assertCreated()->json('data');
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 300, 'payment_method_id' => $transferMethodId])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'PAYMENT_ALREADY_SUBMITTED')
        ->assertJsonPath('message', 'Anda sudah mengirim pembayaran untuk tagihan ini. Silakan menunggu verifikasi admin.');

    app(SettleFinancePayment::class)($admin, $first['id']);
    app(SettleFinancePayment::class)($admin, $first['id']);
    $this->app['auth']->forgetGuards();
    $second = $this->withToken($studentToken)->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 200, 'payment_method_id' => $cashMethodId])->assertCreated()->json('data');
    app(SettleFinancePayment::class)($admin, $second['id']);

    expect(FinancePayment::query()->where('finance_bill_id', $bill->id)->count())->toBe(2)
        ->and((float) $bill->refresh()->payments()->sum('amount_paid'))->toBe(500.0)
        ->and($bill->status)->toBe('paid');
});

test('marketplace order, stock rollback, cancellation and completion are atomic', function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $adminRegistration = UserPushToken::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $admin->id,
        'is_active' => true,
    ]);
    $buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $otherBuyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id, 'marketplace_category_id' => $category->id, 'stock_quantity' => 1]);
    $buyerToken = $buyer->createToken('phase-12-marketplace')->plainTextToken;
    $otherToken = $otherBuyer->createToken('phase-12-marketplace')->plainTextToken;
    $adminToken = $admin->createToken('phase-12-marketplace')->plainTextToken;

    $order = $this->withToken($buyerToken)->postJson('/api/v1/pwa/marketplace/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated()->json('data');
    $adminNotification = Notification::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('user_id', $admin->id)
        ->where('type', 'marketplace_order_created')
        ->where('source_id', $order['id'])
        ->firstOrFail();

    expect($adminNotification->title_id)->toContain('Pesanan baru')
        ->and($adminNotification->data)->toMatchArray([
            'order_id' => $order['id'],
            'order_number' => $order['order_number'],
            'status' => 'pending',
        ]);

    Queue::assertPushed(
        DispatchNotificationPushes::class,
        fn (DispatchNotificationPushes $job): bool => $job->notificationId === $adminNotification->id,
    );

    (new DispatchNotificationPushes($adminNotification->id))->handle();

    Queue::assertPushed(
        SendNotificationPush::class,
        fn (SendNotificationPush $job): bool => $job->notificationId === $adminNotification->id
            && $job->registrationId === $adminRegistration->id,
    );

    $this->app['auth']->forgetGuards();
    $this->withToken($otherToken)->postJson('/api/v1/pwa/marketplace/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertStatus(422);
    expect($product->refresh()->stock_quantity)->toBe(0)->and(MarketplaceOrder::query()->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    $this->withToken($adminToken)->postJson('/api/v1/pwa/marketplace/orders/' . $order['id'] . '/cancel')->assertStatus(403);
    app(CompleteMarketplaceOrder::class)($admin, $order['id'], ['payment_method' => 'cash']);
    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)->postJson('/api/v1/pwa/marketplace/orders/' . $order['id'] . '/cancel')->assertStatus(422);

    $secondProduct = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id, 'marketplace_category_id' => $category->id, 'stock_quantity' => 2]);
    $this->app['auth']->forgetGuards();
    $secondOrder = $this->withToken($buyerToken)->postJson('/api/v1/pwa/marketplace/orders', ['items' => [['product_id' => $secondProduct->id, 'quantity' => 1]]])->assertCreated()->json('data');
    $this->app['auth']->forgetGuards();
    $this->withToken($otherToken)->postJson('/api/v1/pwa/marketplace/orders/' . $secondOrder['id'] . '/cancel')->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)->postJson('/api/v1/pwa/marketplace/orders/' . $secondOrder['id'] . '/cancel')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)->postJson('/api/v1/pwa/marketplace/orders/' . $secondOrder['id'] . '/cancel')->assertStatus(422);

    expect($secondProduct->refresh()->stock_quantity)->toBe(2);
});

test('marketplace variants have named sizes with their own price and stock', function (): void {
    $buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 99,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Home Jersey',
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'L',
        'price' => 275000,
        'stock_quantity' => 1,
    ]);
    $token = $buyer->createToken('marketplace-variant')->plainTextToken;

    $order = $this->withToken($token)
        ->postJson('/api/v1/pwa/marketplace/orders', ['items' => [[
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'variant_size_id' => $size->id,
            'quantity' => 1,
        ]]])
        ->assertCreated()
        ->json('data');

    expect($size->refresh()->stock_quantity)->toBe(0)
        ->and($product->refresh()->stock_quantity)->toBe(99)
        ->and($order['order_items'][0]['marketplace_product_variant_id'])->toBe($variant->id)
        ->and((float) $order['order_items'][0]['unit_price_snapshot'])->toBe(275000.0)
        ->and($order['order_items'][0]['variant_name_snapshot'])->toBe('Home Jersey')
        ->and($order['order_items'][0]['size_snapshot'])->toBe('L');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pwa/marketplace/orders/' . $order['id'] . '/cancel')->assertOk();

    expect($size->refresh()->stock_quantity)->toBe(1);
});
