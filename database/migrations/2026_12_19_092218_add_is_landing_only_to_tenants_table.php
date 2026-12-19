<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->boolean('is_landing_only')->default(false)->after('external_url');
        });

        $showcaseIds = DB::table('tenants')->where('slug', 'bina-banua')->whereNotNull('external_url')->pluck('id');

        if ($showcaseIds->isEmpty()) {
            return;
        }

        DB::table('tenants')->whereIn('id', $showcaseIds)->update(['is_landing_only' => true]);

        if (Schema::hasTable('payment_methods')) {
            DB::table('payment_methods')->whereIn('tenant_id', $showcaseIds)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('is_landing_only');
        });
    }
};
