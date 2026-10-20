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
        Schema::create('marketplace_product_sizes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('marketplace_product_id')->constrained('marketplace_products')->cascadeOnDelete();
            $table->string('size', 40);
            $table->decimal('price', 14, 2)->nullable();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['marketplace_product_id', 'size'], 'mp_product_size_unique');
            $table->index(['tenant_id', 'is_active']);
        });

        foreach (DB::table('marketplace_products')->get() as $product) {
            DB::table('marketplace_product_sizes')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $product->tenant_id,
                'marketplace_product_id' => $product->id,
                'size' => 'ALL_SIZE',
                'price' => null,
                'stock_quantity' => $product->stock_quantity,
                'is_active' => $product->is_active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marketplace_product_sizes');
    }
};
