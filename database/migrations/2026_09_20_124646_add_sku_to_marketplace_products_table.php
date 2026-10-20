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
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->string('sku', 100)->nullable()->after('name');
        });

        foreach (DB::table('marketplace_products')->get() as $product) {
            $translations = json_decode((string) $product->name, true);
            $name = is_array($translations) ? ($translations['id'] ?? $translations['en'] ?? 'PRODUCT') : $product->name;
            $prefix = Str::upper(Str::slug((string) $name));
            $prefix = Str::limit($prefix !== '' ? $prefix : 'PRODUCT', 80, '');

            do {
                $sku = 'SKU-' . $prefix . '-' . Str::upper(Str::random(12));
            } while (DB::table('marketplace_products')->where('tenant_id', $product->tenant_id)->where('sku', $sku)->exists());

            DB::table('marketplace_products')->where('id', $product->id)->update(['sku' => $sku]);
        }

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'sku'], 'marketplace_products_tenant_sku_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->dropUnique('marketplace_products_tenant_sku_unique');
            $table->dropColumn('sku');
        });
    }
};
