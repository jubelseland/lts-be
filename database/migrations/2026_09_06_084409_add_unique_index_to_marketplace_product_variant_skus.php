<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->unique('sku');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_product_variants', function (Blueprint $table): void {
            $table->dropUnique(['sku']);
        });
    }
};
