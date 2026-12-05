<?php

use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\Employee;
use App\Models\FinanceBill;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\Squad;
use App\Services\EmployeeNumberService;
use App\Services\MarketplaceOrderService;
use App\Services\NameCodeGenerator;
use App\Services\StudentCodeGenerator;
use App\Support\UsernameGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->backfillStudentCodes();
        $this->backfillStudentUsernames();
        $this->backfillEmployeeNumbers();
        $this->backfillNameCodes('squads', Squad::class, 'name', 50);
        $this->backfillNameCodes('age_classes', AgeClass::class, 'name', 20);
        $this->backfillNameCodes('bill_types', BillType::class, 'name', 100);
        $this->backfillProductSkus();
        $this->backfillVariantSkus();
        $this->backfillMarketplaceOrderNumbers();
        $this->backfillFinanceInvoiceNumbers();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Generated identifiers are retained after migration rollback.
    }

    private function backfillStudentUsernames(): void
    {
        $students = DB::table('students')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->where(fn (Builder $query) => $query->whereNull('users.username')->orWhere('users.username', ''))
            ->select([
                'students.user_id as student_user_id',
                'students.tenant_id',
                'students.name',
            ])
            ->orderBy('students.user_id');

        $students->chunkById(200, function (Collection $students): void {
            foreach ($students as $student) {
                $username = app(UsernameGenerator::class)->generate(
                    (string) $student->tenant_id,
                    (string) $student->name,
                );

                DB::table('users')
                    ->where('id', $student->student_user_id)
                    ->where(fn (Builder $query) => $query->whereNull('username')->orWhere('username', ''))
                    ->update(['username' => $username]);
            }
        }, 'students.user_id', 'student_user_id');
    }

    private function backfillStudentCodes(): void
    {
        DB::table('students')
            ->where(fn (Builder $query) => $query->whereNull('student_code')->orWhere('student_code', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $students): void {
                $tenantNames = DB::table('tenants')
                    ->whereIn('id', $students->pluck('tenant_id')->unique())
                    ->pluck('name', 'id');

                foreach ($students as $student) {
                    $studentCode = app(StudentCodeGenerator::class)->generate(
                        (string) $student->tenant_id,
                        $tenantNames->get($student->tenant_id),
                    );

                    DB::table('students')
                        ->where('id', $student->id)
                        ->where(fn (Builder $query) => $query->whereNull('student_code')->orWhere('student_code', ''))
                        ->update(['student_code' => $studentCode]);
                }
            });
    }

    private function backfillEmployeeNumbers(): void
    {
        Employee::query()
            ->with('user.roles')
            ->where(fn ($query) => $query->whereNull('employee_number')->orWhere('employee_number', ''))
            ->chunkById(200, function (Collection $employees): void {
                foreach ($employees as $employee) {
                    $roleCode = $employee->user?->roles
                        ->first(fn ($role): bool => $role->code !== 'siswa')
                        ?->code;
                    $employeeNumber = app(EmployeeNumberService::class)->nextNumber(
                        (string) $employee->tenant_id,
                        $roleCode,
                    );

                    DB::table('employees')
                        ->where('id', $employee->id)
                        ->where(fn (Builder $query) => $query->whereNull('employee_number')->orWhere('employee_number', ''))
                        ->update(['employee_number' => $employeeNumber]);
                }
            });
    }

    /** @param class-string<Model> $modelClass */
    private function backfillNameCodes(string $table, string $modelClass, string $nameColumn, int $maxLength): void
    {
        DB::table($table)
            ->where(fn (Builder $query) => $query->whereNull('code')->orWhere('code', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $records) use ($table, $modelClass, $nameColumn, $maxLength): void {
                foreach ($records as $record) {
                    $code = app(NameCodeGenerator::class)->generate(
                        $modelClass,
                        $record->{$nameColumn},
                        (string) $record->tenant_id,
                        'code',
                        $maxLength,
                    );

                    DB::table($table)
                        ->where('id', $record->id)
                        ->where(fn (Builder $query) => $query->whereNull('code')->orWhere('code', ''))
                        ->update(['code' => $code]);
                }
            });
    }

    private function backfillProductSkus(): void
    {
        DB::table('marketplace_products')
            ->where(fn (Builder $query) => $query->whereNull('sku')->orWhere('sku', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $products): void {
                $models = MarketplaceProduct::query()
                    ->whereIn('id', $products->pluck('id'))
                    ->get()
                    ->keyBy('id');

                foreach ($products as $product) {
                    $model = $models->get($product->id);
                    $sku = MarketplaceProduct::generateUniqueSku(
                        $model?->name_id,
                        (string) $product->tenant_id,
                    );

                    DB::table('marketplace_products')
                        ->where('id', $product->id)
                        ->where(fn (Builder $query) => $query->whereNull('sku')->orWhere('sku', ''))
                        ->update(['sku' => $sku]);
                }
            });
    }

    private function backfillVariantSkus(): void
    {
        DB::table('marketplace_product_variants')
            ->where(fn (Builder $query) => $query->whereNull('sku')->orWhere('sku', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $variants): void {
                $products = MarketplaceProduct::query()
                    ->whereIn('id', $variants->pluck('marketplace_product_id')->unique())
                    ->get()
                    ->keyBy('id');

                foreach ($variants as $variant) {
                    $product = $products->get($variant->marketplace_product_id);
                    $sku = MarketplaceProductVariant::generateUniqueSku(
                        $product?->name_id,
                        (string) $variant->tenant_id,
                    );

                    DB::table('marketplace_product_variants')
                        ->where('id', $variant->id)
                        ->where(fn (Builder $query) => $query->whereNull('sku')->orWhere('sku', ''))
                        ->update(['sku' => $sku]);
                }
            });
    }

    private function backfillMarketplaceOrderNumbers(): void
    {
        DB::table('marketplace_orders')
            ->where(fn (Builder $query) => $query->whereNull('order_number')->orWhere('order_number', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $orders): void {
                foreach ($orders as $order) {
                    $orderedAt = $order->created_at ?? null;
                    $number = app(MarketplaceOrderService::class)->nextNumber(
                        (string) $order->tenant_id,
                        is_string($orderedAt) ? $orderedAt : null,
                    );

                    DB::table('marketplace_orders')
                        ->where('id', $order->id)
                        ->where(fn (Builder $query) => $query->whereNull('order_number')->orWhere('order_number', ''))
                        ->update(['order_number' => $number]);
                }
            });
    }

    private function backfillFinanceInvoiceNumbers(): void
    {
        DB::table('finance_bills')
            ->where(fn (Builder $query) => $query->whereNull('invoice_number')->orWhere('invoice_number', ''))
            ->orderBy('id')
            ->chunkById(200, function (Collection $bills): void {
                foreach ($bills as $bill) {
                    $issuedAt = $bill->issued_at ?? $bill->created_at ?? null;

                    DB::table('finance_bills')
                        ->where('id', $bill->id)
                        ->where(fn (Builder $query) => $query->whereNull('invoice_number')->orWhere('invoice_number', ''))
                        ->update([
                            'invoice_number' => FinanceBill::generateInvoiceNumber(
                                $bill->tenant_id !== null ? (string) $bill->tenant_id : null,
                                is_string($issuedAt) ? $issuedAt : null,
                            ),
                        ]);
                }
            });
    }
};
