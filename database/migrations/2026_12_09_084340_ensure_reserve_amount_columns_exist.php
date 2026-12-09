<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['platform_settings', 'tenants'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'reserve_amount')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedBigInteger('reserve_amount')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        //
    }
};
