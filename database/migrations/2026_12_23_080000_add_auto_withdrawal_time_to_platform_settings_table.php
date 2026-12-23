<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string CHECK = 'platform_settings_auto_withdrawal_time_check';

    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->string('auto_withdrawal_time', 5)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE platform_settings ADD CONSTRAINT ' . self::CHECK . " CHECK (auto_withdrawal_time ~ '^([01][0-9]|2[0-3]):(00|15|30|45)$')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE platform_settings DROP CONSTRAINT IF EXISTS ' . self::CHECK);
        }

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('auto_withdrawal_time');
        });
    }
};
