<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createFinance();
    }

    public function down(): void
    {
        foreach ([
            'finance_payments',
            'finance_payment_attempts',
            'student_scholarships',
            'scholarship_bill_types',
            'scholarships',
            'finance_bills',
            'student_fee_overrides',
            'billing_rules',
            'bill_types',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createFinance(): void
    {
        Schema::create('bill_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 100);
            $table->decimal('default_amount', 14, 2);
            $table->string('billing_cycle', 20);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('billing_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('bill_type_id')->constrained('bill_types')->restrictOnDelete();
            $table->foreignUuid('age_class_id')->nullable()->constrained('age_classes')->restrictOnDelete();
            $table->foreignUuid('squad_id')->nullable()->constrained('squads')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'bill_type_id', 'is_active']);
        });

        Schema::create('student_fee_overrides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('bill_type_id')->constrained('bill_types')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'student_id', 'bill_type_id', 'is_active'], 'student_fee_overrides_tenant_student_bill_active_index');
        });

        Schema::create('finance_bills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('bill_type_id')->constrained('bill_types')->restrictOnDelete();
            $table->string('period_key', 50)->nullable();
            $table->string('title', 200);
            $table->decimal('original_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('amount_due', 14, 2);
            $table->timestamp('issued_at')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'due_date']);
            $table->index(['tenant_id', 'period_key']);
        });

        Schema::create('scholarships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('discount_type', 20);
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });

        Schema::create('scholarship_bill_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('scholarship_id')->constrained('scholarships')->restrictOnDelete();
            $table->foreignUuid('bill_type_id')->constrained('bill_types')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['scholarship_id', 'bill_type_id']);
        });

        Schema::create('student_scholarships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('scholarship_id')->constrained('scholarships')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });

        Schema::create('finance_payment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->constrained('finance_bills')->restrictOnDelete();
            $table->string('provider', 50);
            $table->string('channel', 50)->nullable();
            $table->string('external_reference', 150)->nullable();
            $table->string('idempotency_key', 120);
            $table->decimal('amount', 14, 2);
            $table->string('status', 20);
            $table->timestamp('expires_at')->nullable();
            $table->jsonb('callback_payload')->nullable();
            $this->timestamps($table);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'finance_bill_id', 'status']);
        });

        Schema::create('finance_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->constrained('finance_bills')->restrictOnDelete();
            $table->foreignUuid('payment_attempt_id')->unique()->constrained('finance_payment_attempts')->restrictOnDelete();
            $table->decimal('amount_paid', 14, 2);
            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->timestamp('paid_at');
            $table->timestamp('settled_at')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'finance_bill_id', 'paid_at']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
