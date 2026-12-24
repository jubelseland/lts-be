<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_bill_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('finance_bill_id')->unique()->constrained('finance_bills')->restrictOnDelete();
            $table->string('receipt_number', 32);
            $table->timestamp('issued_at');
            $table->string('file_path')->nullable();
            $table->char('file_sha256', 64)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_bill_receipts');
    }
};
