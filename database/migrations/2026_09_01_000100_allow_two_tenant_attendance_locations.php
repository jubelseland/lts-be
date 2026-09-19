<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_locations', function (Blueprint $table): void {
            $table->string('name', 100)->nullable()->after('tenant_id');
            $table->unsignedTinyInteger('slot')->default(1)->after('name');
            $table->unique(['tenant_id', 'slot']);
            $table->dropForeign(['tenant_id']);
            $table->dropUnique(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        DB::table('tenant_locations')->update(['name' => 'Lokasi 1']);
    }

    public function down(): void
    {
        Schema::table('tenant_locations', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->dropUnique(['tenant_id', 'slot']);
            $table->dropColumn(['name', 'slot']);
            $table->unique('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }
};
