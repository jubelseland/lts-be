<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createTournamentsAndSchedule();
    }

    public function down(): void
    {
        foreach ([
            'calendar_events',
            'training_sessions',
            'training_schedule_templates',
            'tournament_matches',
            'tournament_rosters',
            'tournament_teams',
            'tournaments',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createTournamentsAndSchedule(): void
    {
        Schema::create('tournaments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 200);
            $table->foreignUuid('age_class_id')->nullable()->constrained('age_classes')->nullOnDelete();
            $table->string('location', 200)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'start_date']);
        });

        Schema::create('tournament_teams', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('tournament_id')->constrained('tournaments')->restrictOnDelete();
            $table->string('name', 150);
            $table->foreignUuid('squad_id')->nullable()->constrained('squads')->nullOnDelete();
            $this->timestamps($table);
            $table->index(['tenant_id', 'tournament_id']);
        });

        Schema::create('tournament_rosters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('tournament_team_id')->constrained('tournament_teams')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->string('jersey_number', 10)->nullable();
            $table->string('position', 50)->nullable();
            $table->foreignUuid('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at');
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['tournament_team_id', 'student_id']);
        });

        Schema::create('tournament_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('tournament_id')->constrained('tournaments')->restrictOnDelete();
            $table->foreignUuid('tournament_team_id')->constrained('tournament_teams')->restrictOnDelete();
            $table->string('opponent', 200);
            $table->timestamp('match_date');
            $table->string('location', 200)->nullable();
            $table->integer('score_for')->nullable();
            $table->integer('score_against')->nullable();
            $table->string('result', 10)->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'tournament_id', 'match_date']);
        });

        Schema::create('training_schedule_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_period_id')->nullable()->constrained('training_periods')->nullOnDelete();
            $table->foreignUuid('squad_id')->nullable()->constrained('squads')->restrictOnDelete();
            $table->foreignUuid('tournament_team_id')->nullable()->constrained('tournament_teams')->restrictOnDelete();
            $table->foreignUuid('coach_profile_id')->nullable()->constrained('coach_profiles')->nullOnDelete();
            $table->smallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('location', 150)->nullable();
            $table->string('training_focus', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'is_active', 'starts_on', 'ends_on'], 'training_schedule_templates_tenant_active_dates_index');
        });

        Schema::create('training_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('schedule_template_id')->nullable()->constrained('training_schedule_templates')->nullOnDelete();
            $table->foreignUuid('training_period_id')->nullable()->constrained('training_periods')->nullOnDelete();
            $table->foreignUuid('squad_id')->nullable()->constrained('squads')->restrictOnDelete();
            $table->foreignUuid('tournament_team_id')->nullable()->constrained('tournament_teams')->restrictOnDelete();
            $table->foreignUuid('coach_profile_id')->nullable()->constrained('coach_profiles')->nullOnDelete();
            $table->date('session_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('location', 150)->nullable();
            $table->string('training_focus', 150)->nullable();
            $table->string('status', 20);
            $table->timestamp('attendance_opened_at')->nullable();
            $table->foreignUuid('attendance_opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('attendance_closed_at')->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['schedule_template_id', 'session_date']);
            $table->index(['tenant_id', 'session_date', 'status']);
        });

        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('type', 50);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('affects_training')->default(false);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'start_date', 'end_date']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
