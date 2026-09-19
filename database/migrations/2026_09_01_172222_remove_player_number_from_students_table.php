<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('students', 'player_number')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS students_tenant_player_number_unique');
        } else {
            try {
                Schema::table('students', function (Blueprint $table): void {
                    $table->dropUnique('students_tenant_player_number_unique');
                });
            } catch (Throwable) {
            }
        }

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('player_number');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('students', 'player_number')) {
            return;
        }

        Schema::table('students', function (Blueprint $table): void {
            $table->string('player_number', 50)->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX students_tenant_player_number_unique ON students (tenant_id, player_number) WHERE player_number IS NOT NULL');
        } else {
            DB::statement('CREATE UNIQUE INDEX students_tenant_player_number_unique ON students (tenant_id, player_number)');
        }
    }
};
