<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createReportsAchievementsAndHealth();
    }

    public function down(): void
    {
        foreach ([
            'injury_referrals',
            'health_partners',
            'injuries',
            'player_achievements',
            'achievement_types',
            'player_reports',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createReportsAchievementsAndHealth(): void
    {
        Schema::create('player_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('training_period_id')->constrained('training_periods')->restrictOnDelete();
            $table->decimal('average_score', 5, 2);
            $table->string('file_path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignUuid('uploaded_by')->constrained('users')->restrictOnDelete();
            $this->timestamps($table);
            $table->unique(['tenant_id', 'student_id', 'training_period_id']);
        });

        Schema::create('achievement_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('player_achievements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('achievement_type_id')->constrained('achievement_types')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('level', 100)->nullable();
            $table->string('organizer', 150)->nullable();
            $table->date('achievement_date');
            $table->string('rank', 50)->nullable();
            $table->string('certificate_path', 255)->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'student_id', 'achievement_date']);
        });

        Schema::create('health_partners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 200);
            $table->string('facility_type', 50);
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('operating_hours', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'facility_type', 'is_active']);
        });

        Schema::create('injuries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('training_session_id')->nullable()->constrained('training_sessions')->nullOnDelete();
            $table->foreignUuid('reported_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');
            $table->string('location', 200)->nullable();
            $table->string('injury_type', 100);
            $table->string('severity', 20);
            $table->text('initial_treatment')->nullable();
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'student_id', 'status']);
        });

        Schema::create('injury_referrals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('injury_id')->constrained('injuries')->restrictOnDelete();
            $table->foreignUuid('health_partner_id')->constrained('health_partners')->restrictOnDelete();
            $table->date('referral_date');
            $table->string('status', 30);
            $table->foreignUuid('referred_by')->constrained('users')->restrictOnDelete();
            $table->string('document_path', 255)->nullable();
            $table->text('follow_up_notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'referral_date']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
