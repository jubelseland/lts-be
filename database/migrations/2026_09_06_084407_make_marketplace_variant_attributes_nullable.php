<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_product_variants', 'sku')) {
            Schema::table('marketplace_product_variants', function (Blueprint $table): void {
                $table->string('sku', 100)->nullable()->after('marketplace_product_id');
            });
        }

        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->string('color', 80)->nullable()->change();
            $table->string('size', 40)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->string('color', 80)->nullable(false)->change();
            $table->string('size', 40)->nullable(false)->change();
        });

        if (Schema::hasColumn('marketplace_product_variants', 'sku')) {
            Schema::table('marketplace_product_variants', function (Blueprint $table): void {
                $table->dropColumn('sku');
            });
        }
    }
};
