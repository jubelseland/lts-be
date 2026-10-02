<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement("WITH ranked_assignments AS (
                    SELECT id,
                        ROW_NUMBER() OVER (
                            PARTITION BY tenant_id, squad_id
                            ORDER BY CASE WHEN assignment_type = 'head' THEN 0 ELSE 1 END,
                                starts_at ASC, created_at ASC, id ASC
                        ) AS assignment_rank
                    FROM coach_squad_assignments
                    WHERE is_active = true
                )
                UPDATE coach_squad_assignments
                SET is_active = false,
                    ends_at = COALESCE(ends_at, starts_at),
                    updated_at = CURRENT_TIMESTAMP
                WHERE id IN (
                    SELECT id
                    FROM ranked_assignments
                    WHERE assignment_rank > 1
                )");

                DB::statement('DROP INDEX IF EXISTS coach_assignments_one_active_head_unique');
                DB::statement('DROP INDEX IF EXISTS coach_assignments_one_active_pair_unique');
                DB::statement('CREATE UNIQUE INDEX coach_assignments_one_active_squad_unique
                    ON coach_squad_assignments (tenant_id, squad_id)
                    WHERE is_active = true');

                return;
            }

            if (! Schema::hasTable('coach_squad_assignments')) {
                return;
            }

            // MySQL has no partial indexes, so the uniqueness rule is enforced by the
            // application. Only the data cleanup is portable.
            DB::statement("UPDATE coach_squad_assignments
                SET is_active = false,
                    ends_at = COALESCE(ends_at, starts_at),
                    updated_at = CURRENT_TIMESTAMP
                WHERE is_active = true
                AND id IN (
                    SELECT id FROM (
                        SELECT id,
                            ROW_NUMBER() OVER (
                                PARTITION BY tenant_id, squad_id
                                ORDER BY CASE WHEN assignment_type = 'head' THEN 0 ELSE 1 END,
                                    starts_at ASC, created_at ASC, id ASC
                            ) AS assignment_rank
                        FROM coach_squad_assignments
                        WHERE is_active = true
                    ) ranked
                    WHERE assignment_rank > 1
                )");
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS coach_assignments_one_active_squad_unique');
        DB::statement("CREATE UNIQUE INDEX coach_assignments_one_active_head_unique
            ON coach_squad_assignments (tenant_id, squad_id)
            WHERE is_active = true AND assignment_type = 'head'");
        DB::statement('CREATE UNIQUE INDEX coach_assignments_one_active_pair_unique
            ON coach_squad_assignments (tenant_id, coach_profile_id, squad_id)
            WHERE is_active = true');
    }
};
