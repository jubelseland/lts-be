<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_product_variants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('marketplace_product_id')->constrained('marketplace_products')->cascadeOnDelete();
            $table->string('sku', 100)->nullable();
            $table->string('color', 80)->nullable();
            $table->string('size', 40)->nullable();
            $table->decimal('price', 14, 2);
            $table->integer('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['marketplace_product_id', 'color', 'size'], 'mp_product_variants_prod_color_size_unique');
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->foreignUuid('marketplace_product_variant_id')->nullable()->constrained('marketplace_product_variants')->nullOnDelete();
            $table->string('color_snapshot', 80)->nullable();
            $table->string('size_snapshot', 40)->nullable();
            $table->index(['tenant_id', 'marketplace_product_variant_id'], 'mp_order_items_tenant_variant_idx');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropForeign(['marketplace_product_variant_id']);
            $table->dropIndex('mp_order_items_tenant_variant_idx');
            $table->dropColumn(['marketplace_product_variant_id', 'color_snapshot', 'size_snapshot']);
        });

        Schema::dropIfExists('marketplace_product_variants');
    }
};
