<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table): void {
            $table->foreignUuid('age_class_id')
                ->nullable()
                ->after('squad_id')
                ->constrained('age_classes')
                ->restrictOnDelete();
        });

        $squadAgeClasses = DB::table('squads')
            ->pluck('age_class_id', 'id');

        DB::table('tournament_teams')
            ->whereNotNull('squad_id')
            ->whereNull('age_class_id')
            ->get(['id', 'squad_id'])
            ->each(function (object $team) use ($squadAgeClasses): void {
                $ageClassId = $squadAgeClasses[$team->squad_id] ?? null;

                if ($ageClassId !== null) {
                    DB::table('tournament_teams')
                        ->where('id', $team->id)
                        ->update(['age_class_id' => $ageClassId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('age_class_id');
        });
    }
};
