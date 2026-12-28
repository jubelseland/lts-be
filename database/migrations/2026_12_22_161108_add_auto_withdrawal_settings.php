<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> Constraint name => table and condition. */
    private const array CHECKS = [
        'platform_settings_auto_withdrawal_interval_check' => ['platform_settings', 'auto_withdrawal_interval_days BETWEEN 1 AND 365'],
        'tenants_auto_withdrawal_interval_check' => ['tenants', 'auto_withdrawal_interval_days BETWEEN 1 AND 365'],
        'ssb_withdrawals_source_check' => ['ssb_withdrawals', "source IN ('manual', 'auto')"],
    ];

    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->boolean('auto_withdrawal_enabled')->default(false);
            $table->unsignedSmallInteger('auto_withdrawal_interval_days')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->boolean('auto_withdrawal_enabled')->nullable();
            $table->unsignedSmallInteger('auto_withdrawal_interval_days')->nullable();
        });

        Schema::table('ssb_withdrawals', function (Blueprint $table): void {
            $table->string('source', 20)->default('manual');
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as $name => [$table, $condition]) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as $name => [$table]) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            }
        }

        Schema::table('ssb_withdrawals', function (Blueprint $table): void {
            $table->dropColumn('source');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['auto_withdrawal_enabled', 'auto_withdrawal_interval_days']);
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['auto_withdrawal_enabled', 'auto_withdrawal_interval_days']);
        });
    }
};
