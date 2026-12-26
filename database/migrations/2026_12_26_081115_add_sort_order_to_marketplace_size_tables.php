<?php

use App\Enums\MarketplaceSizeScheme;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['marketplace_product_sizes', 'marketplace_product_variant_sizes'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedSmallInteger('sort_order')->default(0)->after('size');
            });
        }

        DB::table('marketplace_product_sizes')
            ->join('marketplace_products', 'marketplace_products.id', '=', 'marketplace_product_sizes.marketplace_product_id')
            ->leftJoin('marketplace_categories', 'marketplace_categories.id', '=', 'marketplace_products.marketplace_category_id')
            ->select(['marketplace_product_sizes.id', 'marketplace_product_sizes.size', 'marketplace_categories.code'])
            ->orderBy('marketplace_product_sizes.id')
            ->chunk(500, function ($sizes): void {
                foreach ($sizes as $size) {
                    DB::table('marketplace_product_sizes')
                        ->where('id', $size->id)
                        ->update(['sort_order' => MarketplaceSizeScheme::forCategoryCode($size->code)->sortOrder((string) $size->size)]);
                }
            });

        DB::table('marketplace_product_variant_sizes')
            ->join('marketplace_product_variants', 'marketplace_product_variants.id', '=', 'marketplace_product_variant_sizes.marketplace_product_variant_id')
            ->join('marketplace_products', 'marketplace_products.id', '=', 'marketplace_product_variants.marketplace_product_id')
            ->leftJoin('marketplace_categories', 'marketplace_categories.id', '=', 'marketplace_products.marketplace_category_id')
            ->select(['marketplace_product_variant_sizes.id', 'marketplace_product_variant_sizes.size', 'marketplace_categories.code'])
            ->orderBy('marketplace_product_variant_sizes.id')
            ->chunk(500, function ($sizes): void {
                foreach ($sizes as $size) {
                    DB::table('marketplace_product_variant_sizes')
                        ->where('id', $size->id)
                        ->update(['sort_order' => MarketplaceSizeScheme::forCategoryCode($size->code)->sortOrder((string) $size->size)]);
                }
            });
    }

    public function down(): void
    {
        foreach (['marketplace_product_sizes', 'marketplace_product_variant_sizes'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('sort_order');
            });
        }
    }
};
