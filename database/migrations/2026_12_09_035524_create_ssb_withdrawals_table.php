<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssb_withdrawals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('ssb_wallet_id')->constrained('ssb_wallets')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('status', 20);
            $table->string('bank_name', 100);
            $table->string('account_number', 40);
            $table->string('account_holder_name', 150);
            $table->foreignUuid('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('transfer_reference', 180)->nullable();
            $table->string('transfer_proof_path')->nullable();
            $table->string('transfer_proof_original_name')->nullable();
            $table->string('transfer_proof_mime_type', 100)->nullable();
            $table->unsignedInteger('transfer_proof_file_size')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ssb_withdrawals ADD CONSTRAINT ssb_withdrawals_status_check CHECK (status IN ('requested', 'paid', 'rejected', 'cancelled'))");
            DB::statement('ALTER TABLE ssb_withdrawals ADD CONSTRAINT ssb_withdrawals_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ssb_withdrawals');
    }
};
