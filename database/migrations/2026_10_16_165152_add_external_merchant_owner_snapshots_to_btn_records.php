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
        DB::statement('DROP INDEX IF EXISTS btn_va_lifecycle_operations_one_unresolved_per_va');

        Schema::table('deployment_mode_changes', function (Blueprint $table): void {
            $table->string('credential_owner_type', 32)->change();
            $table->string('credential_owner_key', 64)->nullable();
        });

        Schema::table('btn_va_lifecycle_accounts', function (Blueprint $table): void {
            $table->string('merchant_owner_type', 32)->change();
            $table->string('merchant_owner_key', 64)->nullable();
        });

        Schema::table('btn_va_lifecycle_operations', function (Blueprint $table): void {
            $table->string('merchant_owner_type', 32)->change();
            $table->string('merchant_owner_key', 64)->nullable();
        });

        DB::statement("CREATE UNIQUE INDEX btn_va_lifecycle_operations_one_unresolved_per_va ON btn_va_lifecycle_operations (btn_va_lifecycle_account_id) WHERE btn_va_lifecycle_account_id IS NOT NULL AND operation <> 'inquiry' AND status IN ('prepared', 'sending', 'unknown')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deployment_mode_changes', function (Blueprint $table): void {
            $table->dropColumn('credential_owner_key');
        });

        Schema::table('btn_va_lifecycle_accounts', function (Blueprint $table): void {
            $table->dropColumn('merchant_owner_key');
        });

        Schema::table('btn_va_lifecycle_operations', function (Blueprint $table): void {
            $table->dropColumn('merchant_owner_key');
        });
    }
};
