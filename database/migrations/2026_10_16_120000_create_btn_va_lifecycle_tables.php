<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('btn_payer_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('canonical_identity_id')->unique()->constrained('canonical_identities')->restrictOnDelete();
            $table->string('payer_type', 20);
            $table->uuid('payer_id');
            $table->string('customer_no', 14)->unique();
            $table->timestampsTz();
            $table->unique(['payer_type', 'payer_id']);
        });

        Schema::create('btn_va_lifecycle_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('btn_payer_identity_id')->constrained('btn_payer_identities')->restrictOnDelete();
            $table->unsignedInteger('generation');
            $table->string('phone_e164', 16);
            $table->string('virtual_account_no', 17)->unique();
            $table->string('wire_virtual_account_no', 19);
            $table->string('partner_service_id', 8);
            $table->string('customer_no', 14);
            $table->string('trx_id', 19)->unique();
            $table->string('virtual_account_name', 30);
            $table->decimal('total_amount', 14, 2);
            $table->string('currency', 3)->default('IDR');
            $table->string('virtual_account_trx_type', 1)->default('F');
            $table->string('expired_date', 25)->nullable();
            $table->foreignUuid('finance_bill_id')->nullable()->constrained('finance_bills')->restrictOnDelete();
            $table->foreignUuid('finance_payment_attempt_id')->nullable()->constrained('finance_payment_attempts')->restrictOnDelete();
            $table->string('deployment_mode', 32);
            $table->unsignedInteger('deployment_mode_version');
            $table->string('merchant_owner_type', 16);
            $table->foreignUuid('merchant_owner_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('recipient_route', 24);
            $table->text('current_account_no_encrypted');
            $table->unsignedInteger('destination_version')->nullable();
            $table->string('status', 20)->default('prepared');
            $table->timestampTz('provider_created_at')->nullable();
            $table->text('provider_response_encrypted')->nullable();
            $table->timestampsTz();
            $table->unique(['btn_payer_identity_id', 'generation']);
            $table->index(['tenant_id', 'finance_bill_id', 'status']);
        });

        Schema::create('btn_va_lifecycle_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('btn_payer_identity_id')->constrained('btn_payer_identities')->restrictOnDelete();
            $table->foreignUuid('btn_va_lifecycle_account_id')->nullable()->constrained('btn_va_lifecycle_accounts')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->nullable()->constrained('finance_bills')->restrictOnDelete();
            $table->foreignUuid('finance_payment_attempt_id')->nullable()->constrained('finance_payment_attempts')->restrictOnDelete();
            $table->string('operation', 16);
            $table->string('idempotency_key', 120);
            $table->string('external_id', 32)->unique();
            $table->string('trx_id', 19);
            $table->string('status', 16)->default('prepared');
            $table->string('response_code', 7)->nullable();
            $table->string('response_message', 120)->nullable();
            $table->jsonb('provider_request_ids')->nullable();
            $table->string('deployment_mode', 32);
            $table->unsignedInteger('deployment_mode_version');
            $table->string('merchant_owner_type', 16);
            $table->foreignUuid('merchant_owner_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('recipient_route', 24);
            $table->text('current_account_no_encrypted');
            $table->unsignedInteger('destination_version')->nullable();
            $table->text('request_payload_encrypted');
            $table->text('response_payload_encrypted')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['btn_va_lifecycle_account_id', 'status']);
            $table->index(['tenant_id', 'finance_bill_id', 'operation']);
        });

        DB::statement("CREATE UNIQUE INDEX btn_va_lifecycle_operations_one_unresolved_per_va ON btn_va_lifecycle_operations (btn_va_lifecycle_account_id) WHERE btn_va_lifecycle_account_id IS NOT NULL AND operation <> 'inquiry' AND status IN ('prepared', 'sending', 'unknown')");

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE btn_va_lifecycle_accounts ADD CONSTRAINT btn_va_lifecycle_accounts_numeric_va_check CHECK (virtual_account_no ~ '^[0-9]{17}$')");
            DB::statement("ALTER TABLE btn_va_lifecycle_accounts ADD CONSTRAINT btn_va_lifecycle_accounts_wire_va_check CHECK (wire_virtual_account_no ~ '^ {0,2}[0-9]{17}$')");
            DB::statement("ALTER TABLE btn_va_lifecycle_accounts ADD CONSTRAINT btn_va_lifecycle_accounts_customer_no_check CHECK (customer_no ~ '^[0-9]{14}$')");
            DB::statement("ALTER TABLE btn_va_lifecycle_operations ADD CONSTRAINT btn_va_lifecycle_operations_status_check CHECK (status IN ('prepared', 'sending', 'succeeded', 'rejected', 'unknown', 'reconciled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('btn_va_lifecycle_operations');
        Schema::dropIfExists('btn_va_lifecycle_accounts');
        Schema::dropIfExists('btn_payer_identities');
    }
};
