<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->string('proof_path')->nullable();
            $table->string('proof_original_name')->nullable();
            $table->string('proof_mime_type', 100)->nullable();
            $table->unsignedInteger('proof_file_size')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('reference', 180)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('payer_fee_amount')->default(0);
            $table->unsignedBigInteger('mdr_amount')->default(0);
            $table->unsignedBigInteger('platform_fee_amount')->default(0);
            $table->unsignedBigInteger('receiver_net_amount')->nullable();
            $table->unsignedInteger('mdr_basis_points')->nullable();
            $table->unsignedInteger('payer_share_basis_points')->nullable();
            $table->foreignUuid('payment_fee_policy_id')->nullable()->constrained('payment_fee_policies')->nullOnDelete();
            $table->unsignedInteger('payment_fee_policy_version')->nullable();
            $table->foreignUuid('reviewed_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_fee_policy_id');
            $table->dropConstrainedForeignId('reviewed_by_platform_user_id');
            $table->dropColumn([
                'proof_path', 'proof_original_name', 'proof_mime_type', 'proof_file_size', 'paid_at', 'reference', 'notes',
                'payer_fee_amount', 'mdr_amount', 'platform_fee_amount', 'receiver_net_amount',
                'mdr_basis_points', 'payer_share_basis_points', 'payment_fee_policy_version',
                'reviewed_at', 'rejection_reason',
            ]);
        });
    }
};
