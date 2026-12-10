<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('btn_va_inquiries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('merchant_owner_type', 24);
            $table->string('merchant_owner_key', 80);
            $table->string('deployment_mode', 32);
            $table->unsignedInteger('deployment_mode_version');
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('btn_va_lifecycle_account_id')->constrained('btn_va_lifecycle_accounts')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->constrained('finance_bills')->restrictOnDelete();
            $table->foreignUuid('finance_payment_attempt_id')->nullable()->constrained('finance_payment_attempts')->restrictOnDelete();
            $table->foreignUuid('btn_payment_event_id')->nullable()->unique()->constrained('btn_payment_events')->restrictOnDelete();
            $table->string('partner_service_id', 8);
            $table->string('customer_no', 32);
            $table->string('virtual_account_no', 64);
            $table->string('trx_id', 64)->nullable();
            $table->string('inquiry_request_id', 64);
            $table->string('payment_request_id', 64)->nullable();
            $table->string('request_fingerprint', 64);
            $table->timestampsTz();

            $table->unique(
                ['merchant_owner_type', 'merchant_owner_key', 'partner_service_id', 'inquiry_request_id'],
                'btn_va_inquiries_bank_request_unique',
            );
            $table->index(['btn_va_lifecycle_account_id', 'created_at'], 'btn_va_inquiries_account_created_idx');
            $table->index(['tenant_id', 'finance_bill_id', 'finance_payment_attempt_id'], 'btn_va_inquiries_finance_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('btn_va_inquiries');
    }
};
