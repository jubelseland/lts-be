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
        Schema::table('marketplace_cart_items', function (Blueprint $table): void {
            $table->foreignUuid('marketplace_product_size_id')
                ->nullable()
                ->after('marketplace_product_variant_size_id')
                ->constrained('marketplace_product_sizes')
                ->nullOnDelete();
            $table->dropUnique('marketplace_cart_items_product_variant_size_unique');
            $table->unique([
                'marketplace_cart_id',
                'marketplace_product_id',
                'marketplace_product_variant_id',
                'marketplace_product_variant_size_id',
                'marketplace_product_size_id',
            ], 'marketplace_cart_items_product_size_unique');
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->foreignUuid('marketplace_product_size_id')
                ->nullable()
                ->after('marketplace_product_variant_size_id')
                ->constrained('marketplace_product_sizes')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketplace_cart_items', function (Blueprint $table) {
            $table->dropUnique('marketplace_cart_items_product_size_unique');
            $table->dropForeign(['marketplace_product_size_id']);
            $table->dropColumn('marketplace_product_size_id');
            $table->unique([
                'marketplace_cart_id',
                'marketplace_product_id',
                'marketplace_product_variant_id',
                'marketplace_product_variant_size_id',
            ], 'marketplace_cart_items_product_variant_size_unique');
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropForeign(['marketplace_product_size_id']);
            $table->dropColumn('marketplace_product_size_id');
        });
    }
};
