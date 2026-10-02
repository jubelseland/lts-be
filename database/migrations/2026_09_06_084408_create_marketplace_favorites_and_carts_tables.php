<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_favorites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('marketplace_product_id')->constrained('marketplace_products')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'marketplace_product_id'], 'marketplace_favorites_tenant_user_product_unique');
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('marketplace_carts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'status']);
            $table->index(['tenant_id', 'user_id', 'status']);
        });

        Schema::create('marketplace_cart_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('marketplace_cart_id')->constrained('marketplace_carts')->cascadeOnDelete();
            $table->foreignUuid('marketplace_product_id')->constrained('marketplace_products')->cascadeOnDelete();
            $table->foreignUuid('marketplace_product_variant_id')->nullable()->constrained('marketplace_product_variants')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['marketplace_cart_id', 'marketplace_product_id', 'marketplace_product_variant_id'], 'marketplace_cart_items_product_variant_unique');
            $table->index(['marketplace_cart_id', 'marketplace_product_id'], 'marketplace_cart_items_cart_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_cart_items');
        Schema::dropIfExists('marketplace_carts');
        Schema::dropIfExists('marketplace_favorites');
    }
};
