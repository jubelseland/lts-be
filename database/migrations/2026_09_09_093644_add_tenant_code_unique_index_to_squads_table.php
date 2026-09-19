<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('squads', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'code'], 'squads_tenant_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('squads', function (Blueprint $table): void {
            $table->dropUnique('squads_tenant_code_unique');
        });
    }
};
