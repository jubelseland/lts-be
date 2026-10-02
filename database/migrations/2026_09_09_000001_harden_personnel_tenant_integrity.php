<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            // MySQL has no partial indexes; it already treats NULLs as distinct
            // in unique keys, so the plain unique index is equivalent.
            $predicate = DB::connection()->getDriverName() === 'sqlite' ? ' WHERE employee_number IS NOT NULL' : '';

            DB::statement("CREATE UNIQUE INDEX employees_tenant_employee_number_unique ON employees (tenant_id, employee_number){$predicate}");

            return;
        }

        // MySQL implicitly commits on DDL, so only PostgreSQL wraps this in a
        // transaction.
        DB::transaction(function (): void {
            DB::statement('CREATE UNIQUE INDEX students_tenant_id_unique ON students (tenant_id, id)');
            DB::statement('CREATE UNIQUE INDEX squads_tenant_id_unique ON squads (tenant_id, id)');
            DB::statement('CREATE UNIQUE INDEX coach_profiles_tenant_id_unique ON coach_profiles (tenant_id, id)');
            DB::statement('CREATE UNIQUE INDEX employees_tenant_employee_number_unique ON employees (tenant_id, employee_number) WHERE employee_number IS NOT NULL');

            DB::statement('ALTER TABLE student_squad_memberships DROP CONSTRAINT student_squad_memberships_student_id_foreign');
            DB::statement('ALTER TABLE student_squad_memberships DROP CONSTRAINT student_squad_memberships_squad_id_foreign');
            DB::statement('ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_student_tenant_foreign FOREIGN KEY (tenant_id, student_id) REFERENCES students (tenant_id, id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_squad_tenant_foreign FOREIGN KEY (tenant_id, squad_id) REFERENCES squads (tenant_id, id) ON DELETE RESTRICT');

            DB::statement('ALTER TABLE coach_squad_assignments DROP CONSTRAINT coach_squad_assignments_coach_profile_id_foreign');
            DB::statement('ALTER TABLE coach_squad_assignments DROP CONSTRAINT coach_squad_assignments_squad_id_foreign');
            DB::statement('ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_coach_tenant_foreign FOREIGN KEY (tenant_id, coach_profile_id) REFERENCES coach_profiles (tenant_id, id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_squad_tenant_foreign FOREIGN KEY (tenant_id, squad_id) REFERENCES squads (tenant_id, id) ON DELETE RESTRICT');
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            DB::statement('DROP INDEX employees_tenant_employee_number_unique ON employees');

            return;
        }

        DB::transaction(function (): void {
            DB::statement('ALTER TABLE student_squad_memberships DROP CONSTRAINT student_squad_memberships_student_tenant_foreign');
            DB::statement('ALTER TABLE student_squad_memberships DROP CONSTRAINT student_squad_memberships_squad_tenant_foreign');
            DB::statement('ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_student_id_foreign FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_squad_id_foreign FOREIGN KEY (squad_id) REFERENCES squads (id) ON DELETE RESTRICT');

            DB::statement('ALTER TABLE coach_squad_assignments DROP CONSTRAINT coach_squad_assignments_coach_tenant_foreign');
            DB::statement('ALTER TABLE coach_squad_assignments DROP CONSTRAINT coach_squad_assignments_squad_tenant_foreign');
            DB::statement('ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_coach_profile_id_foreign FOREIGN KEY (coach_profile_id) REFERENCES coach_profiles (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_squad_id_foreign FOREIGN KEY (squad_id) REFERENCES squads (id) ON DELETE RESTRICT');

            DB::statement('DROP INDEX employees_tenant_employee_number_unique');
            DB::statement('DROP INDEX coach_profiles_tenant_id_unique');
            DB::statement('DROP INDEX squads_tenant_id_unique');
            DB::statement('DROP INDEX students_tenant_id_unique');
        });
    }
};
