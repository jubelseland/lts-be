<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payment_proofs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained('subscription_invoices')->cascadeOnDelete();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('platform_qris_id')->nullable()->constrained('platform_qris')->nullOnDelete();
            $table->string('proof_path');
            $table->string('proof_original_name');
            $table->string('proof_mime_type', 100);
            $table->unsignedBigInteger('proof_file_size');
            $table->string('status', 16);
            $table->text('rejection_reason')->nullable();
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        DB::statement("CREATE UNIQUE INDEX subscription_payment_proofs_one_pending ON subscription_payment_proofs (invoice_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payment_proofs');
    }
};
