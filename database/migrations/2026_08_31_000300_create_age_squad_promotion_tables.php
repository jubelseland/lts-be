<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createSquadsAndPromotion();
    }

    public function down(): void
    {
        foreach ([
            'promotion_runs',
            'training_periods',
            'squad_progression_rules',
            'coach_squad_assignments',
            'student_squad_memberships',
            'squads',
            'age_classes',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createSquadsAndPromotion(): void
    {
        Schema::create('age_classes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->smallInteger('age');
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->unique(['tenant_id', 'age']);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('squads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('age_class_id')->constrained('age_classes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'age_class_id']);
        });

        Schema::create('student_squad_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('squad_id')->constrained('squads')->restrictOnDelete();
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->string('status', 20);
            $table->string('source', 20);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'student_id', 'status']);
            $table->index(['tenant_id', 'squad_id', 'status']);
        });

        Schema::create('coach_squad_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('coach_profile_id')->constrained('coach_profiles')->restrictOnDelete();
            $table->foreignUuid('squad_id')->constrained('squads')->restrictOnDelete();
            $table->string('assignment_type', 20);
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'squad_id', 'is_active']);
            $table->index(['tenant_id', 'coach_profile_id', 'is_active'], 'coach_assignments_tenant_coach_active_index');
        });

        Schema::create('squad_progression_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('from_squad_id')->constrained('squads')->restrictOnDelete();
            $table->foreignUuid('to_squad_id')->constrained('squads')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'from_squad_id', 'is_active']);
        });

        Schema::create('training_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->smallInteger('reference_year');
            $table->boolean('is_active')->default(false);
            $this->timestamps($table);
            $table->index(['tenant_id', 'start_date', 'end_date']);
        });

        Schema::create('promotion_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_period_id')->constrained('training_periods')->restrictOnDelete();
            $table->smallInteger('from_reference_year');
            $table->smallInteger('to_reference_year');
            $table->date('effective_date');
            $table->string('idempotency_key', 120);
            $table->foreignUuid('executed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('executed_at');
            $table->integer('promoted_count')->default(0);
            $table->jsonb('summary')->nullable();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'idempotency_key']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
