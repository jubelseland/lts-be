<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createMarketplace();
    }

    public function down(): void
    {
        foreach ([
            'marketplace_order_items',
            'marketplace_orders',
            'marketplace_products',
            'marketplace_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createMarketplace(): void
    {
        Schema::create('marketplace_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name_indonesian', 150);
            $table->string('name_english', 150);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::create('marketplace_products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('marketplace_category_id')->constrained('marketplace_categories')->restrictOnDelete();
            $table->string('name_indonesian', 200);
            $table->string('name_english', 200);
            $table->text('description_indonesian')->nullable();
            $table->text('description_english')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->decimal('price', 14, 2);
            $table->integer('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('marketplace_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('order_number', 80);
            $table->foreignUuid('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20);
            $table->string('payment_method', 20)->nullable();
            $table->text('sale_note')->nullable();
            $table->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $this->timestamps($table);
            $table->unique(['tenant_id', 'order_number']);
            $table->index(['tenant_id', 'buyer_user_id', 'status']);
        });

        Schema::create('marketplace_order_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('marketplace_order_id')->constrained('marketplace_orders')->restrictOnDelete();
            $table->foreignUuid('marketplace_product_id')->constrained('marketplace_products')->restrictOnDelete();
            $table->string('product_name_indonesian_snapshot', 200);
            $table->string('product_name_english_snapshot', 200);
            $table->decimal('unit_price_snapshot', 14, 2);
            $table->integer('quantity');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'marketplace_order_id']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
