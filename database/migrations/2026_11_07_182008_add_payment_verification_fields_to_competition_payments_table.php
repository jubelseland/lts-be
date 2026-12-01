<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_payments', function (Blueprint $table): void {
            $table->string('status', 30)->default('verified')->after('method');
            $table->string('proof_path', 500)->nullable()->after('reference');
            $table->string('proof_original_name', 255)->nullable()->after('proof_path');
            $table->string('proof_mime_type', 100)->nullable()->after('proof_original_name');
            $table->unsignedInteger('proof_file_size')->nullable()->after('proof_mime_type');
            $table->foreignUuid('submitted_by_user_id')->nullable()->after('recorded_by_lts_user_id')->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by_lts_user_id')->nullable()->after('submitted_by_user_id')->constrained('lts_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by_lts_user_id');
            $table->text('rejection_reason')->nullable()->after('reviewed_at');
            $table->index(['competition_invoice_id', 'status']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE competition_payments ADD CONSTRAINT competition_payments_status_valid CHECK (status IN ('pending_verification', 'verified', 'rejected'))");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_payments DROP CONSTRAINT competition_payments_status_valid');
        }

        Schema::table('competition_payments', function (Blueprint $table): void {
            $table->dropIndex(['competition_invoice_id', 'status']);
            $table->dropConstrainedForeignId('submitted_by_user_id');
            $table->dropConstrainedForeignId('reviewed_by_lts_user_id');
            $table->dropColumn([
                'status', 'proof_path', 'proof_original_name', 'proof_mime_type', 'proof_file_size',
                'reviewed_at', 'rejection_reason',
            ]);
        });
    }
};
