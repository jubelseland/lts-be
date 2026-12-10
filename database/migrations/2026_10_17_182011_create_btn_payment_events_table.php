<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('btn_payment_events')) {
            throw new RuntimeException('btn_payment_events already exists; inspect its schema before applying this migration.');
        }

        Schema::create('btn_payment_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 16)->default('btn');
            $table->string('merchant_owner_type', 24);
            $table->string('merchant_owner_key', 80);
            $table->string('deployment_mode', 32)->nullable();
            $table->unsignedInteger('deployment_mode_version')->nullable();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('btn_va_lifecycle_account_id')->nullable()->constrained('btn_va_lifecycle_accounts')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->nullable()->constrained('finance_bills')->restrictOnDelete();
            $table->foreignUuid('finance_payment_attempt_id')->nullable()->constrained('finance_payment_attempts')->restrictOnDelete();
            $table->foreignUuid('finance_payment_id')->nullable()->unique()->constrained('finance_payments')->restrictOnDelete();
            $table->string('partner_service_id', 8);
            $table->string('customer_no', 32);
            $table->string('virtual_account_no', 64);
            $table->string('trx_id', 64)->nullable();
            $table->string('payment_request_id', 64);
            $table->string('reference_no', 64)->nullable();
            $table->string('journal_num', 64)->nullable();
            $table->decimal('paid_amount', 14, 2)->nullable();
            $table->string('paid_amount_value', 64)->nullable();
            $table->string('paid_currency', 8)->nullable();
            $table->decimal('total_amount', 14, 2)->nullable();
            $table->string('total_amount_value', 64)->nullable();
            $table->string('total_currency', 8)->nullable();
            $table->timestampTz('event_occurred_at')->nullable();
            $table->string('event_time_value', 64)->nullable();
            $table->string('event_key', 64)->unique();
            $table->string('notification_fingerprint', 64);
            $table->string('verification_status', 24)->default('verified');
            $table->string('processing_status', 32)->default('received');
            $table->string('reconciliation_status', 40)->nullable();
            $table->uuid('correlation_id')->unique();
            $table->jsonb('safe_callback_metadata')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->timestampsTz();

            $table->index(['merchant_owner_type', 'merchant_owner_key', 'partner_service_id', 'virtual_account_no'], 'btn_payment_events_match_idx');
            $table->index(['tenant_id', 'finance_bill_id', 'processing_status'], 'btn_payment_events_finance_idx');
            $table->index(['processing_status', 'reconciliation_status'], 'btn_payment_events_reconcile_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE btn_payment_events ADD CONSTRAINT btn_payment_events_verification_status_check CHECK (verification_status = 'verified')");
            DB::statement("ALTER TABLE btn_payment_events ADD CONSTRAINT btn_payment_events_processing_status_check CHECK (processing_status IN ('received', 'processed', 'reconciliation_required', 'conflicting_duplicate'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('btn_payment_events');
    }
};
