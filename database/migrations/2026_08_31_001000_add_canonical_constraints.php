<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->addChecksAndIndexes();
    }

    public function down(): void
    {
        foreach ([
            ['tenants', 'tenants_status_check'],
            ['users', 'users_login_identifier_check'],
            ['students', 'students_registration_status_check'],
            ['students', 'students_player_status_check'],
            ['age_classes', 'age_classes_age_check'],
            ['student_squad_memberships', 'student_squad_memberships_status_check'],
            ['student_squad_memberships', 'student_squad_memberships_source_check'],
            ['student_squad_memberships', 'student_squad_memberships_dates_check'],
            ['coach_squad_assignments', 'coach_squad_assignments_type_check'],
            ['coach_squad_assignments', 'coach_squad_assignments_dates_check'],
            ['training_periods', 'training_periods_dates_check'],
            ['training_schedule_templates', 'training_schedule_templates_owner_check'],
            ['training_schedule_templates', 'training_schedule_templates_day_check'],
            ['training_schedule_templates', 'training_schedule_templates_time_check'],
            ['training_schedule_templates', 'training_schedule_templates_dates_check'],
            ['training_sessions', 'training_sessions_owner_check'],
            ['training_sessions', 'training_sessions_time_check'],
            ['training_sessions', 'training_sessions_status_check'],
            ['student_attendance_entries', 'student_attendance_entries_status_check'],
            ['student_attendance_entries', 'student_attendance_entries_source_check'],
            ['coach_attendance_entries', 'coach_attendance_entries_status_check'],
            ['student_leave_requests', 'student_leave_requests_status_check'],
            ['student_leave_requests', 'student_leave_requests_approval_source_check'],
            ['employee_leave_requests', 'employee_leave_requests_status_check'],
            ['player_reports', 'player_reports_average_score_check'],
            ['tournaments', 'tournaments_dates_check'],
            ['tournaments', 'tournaments_status_check'],
            ['tournament_matches', 'tournament_matches_result_check'],
            ['injuries', 'injuries_severity_check'],
            ['injuries', 'injuries_status_check'],
            ['injury_referrals', 'injury_referrals_status_check'],
            ['billing_rules', 'billing_rules_scope_check'],
            ['billing_rules', 'billing_rules_dates_check'],
            ['student_fee_overrides', 'student_fee_overrides_dates_check'],
            ['finance_bills', 'finance_bills_status_check'],
            ['scholarships', 'scholarships_discount_type_check'],
            ['student_scholarships', 'student_scholarships_dates_check'],
            ['finance_payment_attempts', 'finance_payment_attempts_status_check'],
            ['finance_payments', 'finance_payments_amount_check'],
            ['announcements', 'announcements_status_check'],
            ['announcement_targets', 'announcement_targets_type_check'],
            ['announcement_targets', 'announcement_targets_all_check'],
            ['marketplace_products', 'marketplace_products_price_check'],
            ['marketplace_products', 'marketplace_products_stock_check'],
            ['marketplace_orders', 'marketplace_orders_status_check'],
            ['marketplace_orders', 'marketplace_orders_payment_method_check'],
            ['marketplace_order_items', 'marketplace_order_items_quantity_check'],
        ] as [$table, $constraint]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}");
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach ([
                'users_tenant_username_unique',
                'users_tenant_email_unique',
                'students_tenant_player_number_unique',
                'students_tenant_nik_unique',
                'students_tenant_nisn_unique',
                'student_memberships_one_active_unique',
                'coach_assignments_one_active_head_unique',
                'coach_assignments_one_active_pair_unique',
                'progression_rules_one_active_from_unique',
                'training_periods_one_active_unique',
            ] as $index) {
                DB::statement("DROP INDEX IF EXISTS {$index}");
            }
        } else {
            foreach ([
                ['users', 'users_tenant_username_unique'],
                ['users', 'users_tenant_email_unique'],
                ['students', 'students_tenant_player_number_unique'],
                ['students', 'students_tenant_nik_unique'],
                ['students', 'students_tenant_nisn_unique'],
            ] as [$tbl, $idx]) {
                try {
                    Schema::table($tbl, function (Blueprint $table) use ($idx): void {
                        $table->dropUnique($idx);
                    });
                } catch (Throwable) {
                }
            }
        }
    }

    private function addChecksAndIndexes(): void
    {
        $checks = [
            "ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended', 'inactive'))",
            'ALTER TABLE users ADD CONSTRAINT users_login_identifier_check CHECK (username IS NOT NULL OR email IS NOT NULL)',
            "ALTER TABLE students ADD CONSTRAINT students_registration_status_check CHECK (registration_status IN ('draft', 'submitted', 'under_review', 'accepted', 'rejected', 'waitlisted'))",
            "ALTER TABLE students ADD CONSTRAINT students_player_status_check CHECK (player_status IN ('pending', 'active', 'inactive', 'alumni'))",
            'ALTER TABLE age_classes ADD CONSTRAINT age_classes_age_check CHECK (age > 0)',
            "ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_status_check CHECK (status IN ('active', 'ended'))",
            "ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_source_check CHECK (source IN ('manual', 'promotion', 'transfer'))",
            'ALTER TABLE student_squad_memberships ADD CONSTRAINT student_squad_memberships_dates_check CHECK (ends_at IS NULL OR ends_at >= starts_at)',
            "ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_type_check CHECK (assignment_type IN ('head', 'assistant'))",
            'ALTER TABLE coach_squad_assignments ADD CONSTRAINT coach_squad_assignments_dates_check CHECK (ends_at IS NULL OR ends_at >= starts_at)',
            'ALTER TABLE training_periods ADD CONSTRAINT training_periods_dates_check CHECK (end_date >= start_date)',
            'ALTER TABLE training_schedule_templates ADD CONSTRAINT training_schedule_templates_owner_check CHECK ((squad_id IS NOT NULL AND tournament_team_id IS NULL) OR (squad_id IS NULL AND tournament_team_id IS NOT NULL))',
            'ALTER TABLE training_schedule_templates ADD CONSTRAINT training_schedule_templates_day_check CHECK (day_of_week BETWEEN 1 AND 7)',
            'ALTER TABLE training_schedule_templates ADD CONSTRAINT training_schedule_templates_time_check CHECK (end_time > start_time)',
            'ALTER TABLE training_schedule_templates ADD CONSTRAINT training_schedule_templates_dates_check CHECK (ends_on >= starts_on)',
            'ALTER TABLE training_sessions ADD CONSTRAINT training_sessions_owner_check CHECK ((squad_id IS NOT NULL AND tournament_team_id IS NULL) OR (squad_id IS NULL AND tournament_team_id IS NOT NULL))',
            'ALTER TABLE training_sessions ADD CONSTRAINT training_sessions_time_check CHECK (end_time > start_time)',
            "ALTER TABLE training_sessions ADD CONSTRAINT training_sessions_status_check CHECK (status IN ('scheduled', 'completed', 'cancelled'))",
            "ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_status_check CHECK (status IN ('hadir', 'terlambat', 'izin', 'sakit', 'alpa'))",
            "ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_source_check CHECK (source IN ('qr', 'manual'))",
            "ALTER TABLE coach_attendance_entries ADD CONSTRAINT coach_attendance_entries_status_check CHECK (status IN ('present', 'late', 'absent', 'excused'))",
            "ALTER TABLE student_leave_requests ADD CONSTRAINT student_leave_requests_status_check CHECK (status IN ('submitted', 'coach_approved', 'approved', 'rejected'))",
            "ALTER TABLE student_leave_requests ADD CONSTRAINT student_leave_requests_approval_source_check CHECK (approval_source IS NULL OR approval_source IN ('admin', 'auto'))",
            "ALTER TABLE employee_leave_requests ADD CONSTRAINT employee_leave_requests_status_check CHECK (status IN ('submitted', 'approved', 'rejected'))",
            'ALTER TABLE player_reports ADD CONSTRAINT player_reports_average_score_check CHECK (average_score BETWEEN 0 AND 100)',
            'ALTER TABLE tournaments ADD CONSTRAINT tournaments_dates_check CHECK (end_date >= start_date)',
            "ALTER TABLE tournaments ADD CONSTRAINT tournaments_status_check CHECK (status IN ('draft', 'upcoming', 'ongoing', 'completed', 'cancelled'))",
            "ALTER TABLE tournament_matches ADD CONSTRAINT tournament_matches_result_check CHECK (result IS NULL OR result IN ('win', 'draw', 'loss'))",
            "ALTER TABLE injuries ADD CONSTRAINT injuries_severity_check CHECK (severity IN ('minor', 'moderate', 'severe'))",
            "ALTER TABLE injuries ADD CONSTRAINT injuries_status_check CHECK (status IN ('reported', 'monitoring', 'referred', 'recovered', 'closed'))",
            "ALTER TABLE injury_referrals ADD CONSTRAINT injury_referrals_status_check CHECK (status IN ('referred', 'in_treatment', 'completed', 'cancelled'))",
            'ALTER TABLE billing_rules ADD CONSTRAINT billing_rules_scope_check CHECK (NOT (age_class_id IS NOT NULL AND squad_id IS NOT NULL))',
            'ALTER TABLE billing_rules ADD CONSTRAINT billing_rules_dates_check CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)',
            'ALTER TABLE student_fee_overrides ADD CONSTRAINT student_fee_overrides_dates_check CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)',
            "ALTER TABLE finance_bills ADD CONSTRAINT finance_bills_status_check CHECK (status IN ('draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled'))",
            "ALTER TABLE scholarships ADD CONSTRAINT scholarships_discount_type_check CHECK (discount_type IN ('full', 'percentage', 'fixed'))",
            'ALTER TABLE student_scholarships ADD CONSTRAINT student_scholarships_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)',
            "ALTER TABLE finance_payment_attempts ADD CONSTRAINT finance_payment_attempts_status_check CHECK (status IN ('pending', 'paid', 'failed', 'expired', 'cancelled'))",
            'ALTER TABLE finance_payments ADD CONSTRAINT finance_payments_amount_check CHECK (amount_paid > 0)',
            "ALTER TABLE announcements ADD CONSTRAINT announcements_status_check CHECK (status IN ('draft', 'published', 'archived'))",
            "ALTER TABLE announcement_targets ADD CONSTRAINT announcement_targets_type_check CHECK (target_type IN ('all', 'role', 'age_class', 'squad', 'student', 'employee'))",
            "ALTER TABLE announcement_targets ADD CONSTRAINT announcement_targets_all_check CHECK (target_type <> 'all' OR target_id IS NULL)",
            'ALTER TABLE marketplace_products ADD CONSTRAINT marketplace_products_price_check CHECK (price >= 0)',
            'ALTER TABLE marketplace_products ADD CONSTRAINT marketplace_products_stock_check CHECK (stock_quantity >= 0)',
            "ALTER TABLE marketplace_orders ADD CONSTRAINT marketplace_orders_status_check CHECK (status IN ('pending', 'completed', 'cancelled'))",
            "ALTER TABLE marketplace_orders ADD CONSTRAINT marketplace_orders_payment_method_check CHECK (payment_method IS NULL OR payment_method IN ('cash', 'transfer', 'qris'))",
            'ALTER TABLE marketplace_order_items ADD CONSTRAINT marketplace_order_items_quantity_check CHECK (quantity > 0)',
        ];

        foreach ($checks as $check) {
            // SQLite cannot ALTER TABLE ... ADD CONSTRAINT; the equivalent CHECK
            // constraints are declared inline by the create-table migrations.
            if (DB::connection()->getDriverName() === 'sqlite') {
                continue;
            }

            DB::statement($check);
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX users_tenant_username_unique ON users (tenant_id, username) WHERE username IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX users_tenant_email_unique ON users (tenant_id, email) WHERE email IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX students_tenant_player_number_unique ON students (tenant_id, player_number) WHERE player_number IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX students_tenant_nik_unique ON students (tenant_id, nik) WHERE nik IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX students_tenant_nisn_unique ON students (tenant_id, nisn) WHERE nisn IS NOT NULL');
            DB::statement("CREATE UNIQUE INDEX student_memberships_one_active_unique ON student_squad_memberships (tenant_id, student_id) WHERE status = 'active'");
            DB::statement("CREATE UNIQUE INDEX coach_assignments_one_active_head_unique ON coach_squad_assignments (tenant_id, squad_id) WHERE is_active = true AND assignment_type = 'head'");
            DB::statement('CREATE UNIQUE INDEX coach_assignments_one_active_pair_unique ON coach_squad_assignments (tenant_id, coach_profile_id, squad_id) WHERE is_active = true');
            DB::statement('CREATE UNIQUE INDEX progression_rules_one_active_from_unique ON squad_progression_rules (tenant_id, from_squad_id) WHERE is_active = true');
            DB::statement('CREATE UNIQUE INDEX training_periods_one_active_unique ON training_periods (tenant_id) WHERE is_active = true');
        } else {
            DB::statement('CREATE UNIQUE INDEX users_tenant_username_unique ON users (tenant_id, username)');
            DB::statement('CREATE UNIQUE INDEX users_tenant_email_unique ON users (tenant_id, email)');
            DB::statement('CREATE UNIQUE INDEX students_tenant_player_number_unique ON students (tenant_id, player_number)');
            DB::statement('CREATE UNIQUE INDEX students_tenant_nik_unique ON students (tenant_id, nik)');
            DB::statement('CREATE UNIQUE INDEX students_tenant_nisn_unique ON students (tenant_id, nisn)');
        }
    }
};
