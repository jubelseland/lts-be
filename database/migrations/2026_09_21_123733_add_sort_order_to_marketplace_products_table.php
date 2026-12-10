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
        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->integer('sort_order')->default(0)->after('marketplace_category_id');
            $table->index(['tenant_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->dropIndex('marketplace_products_tenant_id_sort_order_index');
            $table->dropColumn('sort_order');
        });
    }
};
