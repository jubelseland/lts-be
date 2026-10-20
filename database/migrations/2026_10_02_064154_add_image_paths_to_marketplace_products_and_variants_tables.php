<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->json('image_paths')->nullable()->after('image_path');
        });

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->json('image_paths')->nullable()->after('image_path');
        });

        DB::table('marketplace_products')
            ->whereNotNull('image_path')
            ->get(['id', 'image_path'])
            ->each(function (object $product): void {
                DB::table('marketplace_products')
                    ->where('id', $product->id)
                    ->update(['image_paths' => json_encode([$product->image_path], JSON_THROW_ON_ERROR)]);
            });

        DB::table('marketplace_product_variants')
            ->whereNotNull('image_path')
            ->get(['id', 'image_path'])
            ->each(function (object $variant): void {
                DB::table('marketplace_product_variants')
                    ->where('id', $variant->id)
                    ->update(['image_paths' => json_encode([$variant->image_path], JSON_THROW_ON_ERROR)]);
            });
    }

    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->dropColumn('image_paths');
        });

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->dropColumn('image_paths');
        });
    }
};
