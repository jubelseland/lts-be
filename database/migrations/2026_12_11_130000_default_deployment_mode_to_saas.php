<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SaaS is the normal mode of an installation. A mode that was chosen on purpose stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_settings')
            ->where('id', 1)
            ->whereNull('deployment_mode')
            ->update([
                'deployment_mode' => 'saas_multi_tenant',
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Left empty: rolling back cannot tell this default apart from a mode picked in the dashboard.
    }
};
