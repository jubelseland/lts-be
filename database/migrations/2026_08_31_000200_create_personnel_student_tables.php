<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createPersonnelAndStudents();
    }

    public function down(): void
    {
        foreach ([
            'student_documents',
            'student_guardians',
            'students',
            'coach_profiles',
            'employees',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createPersonnelAndStudents(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('employee_number', 50)->nullable();
            $table->string('full_name', 150);
            $table->string('employee_type', 50)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->date('birth_date')->nullable();
            $table->date('join_date')->nullable();
            $table->string('employment_status', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });

        Schema::create('coach_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('employee_id')->unique()->constrained('employees')->restrictOnDelete();
            $table->string('specialization', 150)->nullable();
            $table->string('license_number', 100)->nullable();
            $table->text('coaching_notes')->nullable();
            $this->timestamps($table);
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('player_number', 50)->nullable();
            $table->string('nik', 32)->nullable();
            $table->string('nisn', 32)->nullable();
            $table->string('name', 150);
            $table->date('birth_date');
            $table->string('gender', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->date('join_date')->nullable();
            $table->string('registration_status', 30)->default('submitted');
            $table->timestamp('registration_submitted_at')->nullable();
            $table->timestamp('registration_reviewed_at')->nullable();
            $table->foreignUuid('registration_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('registration_notes')->nullable();
            $table->string('player_status', 20)->default('pending');
            $this->timestamps($table);
        });

        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relation', 50);
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->boolean('is_primary_contact')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->text('notes')->nullable();
            $this->timestamps($table);
        });

        Schema::create('student_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('document_type', 100);
            $table->string('file_path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $this->timestamps($table);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
