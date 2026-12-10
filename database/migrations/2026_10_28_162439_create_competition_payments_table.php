<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_invoice_id')->constrained('competition_invoices')->restrictOnDelete();
            $table->bigInteger('amount');
            $table->string('method', 30);
            $table->string('reference', 180)->nullable();
            $table->timestamp('paid_at');
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignUuid('voided_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['competition_invoice_id', 'paid_at']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_payments ADD CONSTRAINT competition_payments_amount_positive CHECK (amount > 0)');
            DB::statement("ALTER TABLE competition_payments ADD CONSTRAINT competition_payments_method_valid CHECK (method IN ('cash', 'bank_transfer', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_payments');
    }
};
