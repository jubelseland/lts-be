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
        Schema::table('btn_va_lifecycle_accounts', function (Blueprint $table) {
            $table->dropUnique(['virtual_account_no']);
            $table->index('virtual_account_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('btn_va_lifecycle_accounts', function (Blueprint $table) {
            $table->dropIndex(['virtual_account_no']);
            $table->unique('virtual_account_no');
        });
    }
};
