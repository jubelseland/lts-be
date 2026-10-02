<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('marketplace_product_variant_sizes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('marketplace_product_variant_id');
            $table->foreign('marketplace_product_variant_id', 'mpvs_variant_fk')
                ->references('id')->on('marketplace_product_variants')->cascadeOnDelete();
            $table->string('size', 40);
            $table->decimal('price', 14, 2)->nullable();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['marketplace_product_variant_id', 'size'], 'mp_variant_size_unique');
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->string('name', 100)->nullable()->after('marketplace_product_id');
        });

        foreach (DB::table('marketplace_product_variants')->get() as $variant) {
            DB::table('marketplace_product_variants')
                ->where('id', $variant->id)
                ->update(['name' => filled($variant->color) ? $variant->color : 'Varian']);

            DB::table('marketplace_product_variant_sizes')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $variant->tenant_id,
                'marketplace_product_variant_id' => $variant->id,
                'size' => filled($variant->size) ? $variant->size : 'ALL_SIZE',
                'price' => $variant->price,
                'stock_quantity' => $variant->stock_quantity,
                'is_active' => $variant->is_active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('marketplace_products')->whereNull('price')->get() as $product) {
            $basePrice = DB::table('marketplace_product_variants')
                ->where('marketplace_product_id', $product->id)
                ->whereNotNull('price')
                ->min('price');

            DB::table('marketplace_products')->where('id', $product->id)->update([
                'price' => $basePrice ?? 0,
            ]);
        }

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            // MySQL uses the composite unique as the supporting index for the
            // marketplace_product_id foreign key, so index it before dropping.
            $table->index('marketplace_product_id', 'mpv_product_index');
            $table->dropUnique('marketplace_variants_product_color_size_unique');
            $table->dropColumn(['color', 'size', 'price', 'stock_quantity']);
        });

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->string('name', 100)->nullable(false)->change();
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->uuid('marketplace_product_variant_size_id')->nullable()->after('marketplace_product_variant_id');
            $table->foreign('marketplace_product_variant_size_id', 'moi_variant_size_fk')
                ->references('id')->on('marketplace_product_variant_sizes')->nullOnDelete();
            $table->string('variant_name_snapshot', 100)->nullable()->after('product_name_snapshot');
        });

        foreach (DB::table('marketplace_order_items')->whereNotNull('marketplace_product_variant_id')->get() as $item) {
            $sizeId = DB::table('marketplace_product_variant_sizes')
                ->where('marketplace_product_variant_id', $item->marketplace_product_variant_id)
                ->where('size', $item->size_snapshot ?? 'ALL_SIZE')
                ->value('id');

            if ($sizeId !== null) {
                DB::table('marketplace_order_items')->where('id', $item->id)->update([
                    'marketplace_product_variant_size_id' => $sizeId,
                ]);
            }
        }

        DB::table('marketplace_order_items')->whereNotNull('color_snapshot')->update([
            'variant_name_snapshot' => DB::raw('color_snapshot'),
        ]);

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropColumn('color_snapshot');
        });

        Schema::table('marketplace_cart_items', function (Blueprint $table): void {
            $table->uuid('marketplace_product_variant_size_id')->nullable()->after('marketplace_product_variant_id');
            $table->foreign('marketplace_product_variant_size_id', 'mci_variant_size_fk')
                ->references('id')->on('marketplace_product_variant_sizes')->nullOnDelete();
            $table->dropUnique('marketplace_cart_items_product_variant_unique');
            $table->unique([
                'marketplace_cart_id',
                'marketplace_product_id',
                'marketplace_product_variant_id',
                'marketplace_product_variant_size_id',
            ], 'marketplace_cart_items_product_variant_size_unique');
        });

        foreach (DB::table('marketplace_cart_items')->whereNotNull('marketplace_product_variant_id')->get() as $item) {
            $sizeId = DB::table('marketplace_product_variant_sizes')
                ->where('marketplace_product_variant_id', $item->marketplace_product_variant_id)
                ->value('id');

            if ($sizeId !== null) {
                DB::table('marketplace_cart_items')->where('id', $item->id)->update([
                    'marketplace_product_variant_size_id' => $sizeId,
                ]);
            }
        }

        Schema::dropIfExists('marketplace_colors');

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->decimal('price', 14, 2)->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->decimal('price', 14, 2)->nullable()->change();
        });

        Schema::table('marketplace_cart_items', function (Blueprint $table): void {
            $table->dropUnique('marketplace_cart_items_product_variant_size_unique');
            $table->dropForeign(['marketplace_product_variant_size_id']);
            $table->dropColumn('marketplace_product_variant_size_id');
            $table->unique([
                'marketplace_cart_id',
                'marketplace_product_id',
                'marketplace_product_variant_id',
            ], 'marketplace_cart_items_product_variant_unique');
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropForeign(['marketplace_product_variant_size_id']);
            $table->dropColumn(['marketplace_product_variant_size_id', 'variant_name_snapshot']);
            $table->string('color_snapshot', 80)->nullable();
        });

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->string('color', 80)->nullable();
            $table->string('size', 40)->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unique(['marketplace_product_id', 'color', 'size'], 'marketplace_variant_sizes_product_color_size_unique');
            $table->dropColumn('name');
        });

        Schema::dropIfExists('marketplace_product_variant_sizes');
    }
};
