<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropIndex('finance_bills_tenant_id_period_key_index');
            $table->dropColumn('period_key');
        });
    }

    public function down(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->string('period_key', 50)->nullable();
            $table->index(['tenant_id', 'period_key']);
        });
    }
};
