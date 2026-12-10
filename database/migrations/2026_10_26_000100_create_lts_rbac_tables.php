<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lts_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 80)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('lts_permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 100)->unique();
            $table->string('label', 150);
            $table->string('permission_group', 80);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('lts_user_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lts_user_id')->constrained('lts_users')->restrictOnDelete();
            $table->foreignUuid('lts_role_id')->constrained('lts_roles')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['lts_user_id', 'lts_role_id']);
            $table->index('lts_role_id');
        });

        Schema::create('lts_role_permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lts_role_id')->constrained('lts_roles')->restrictOnDelete();
            $table->foreignUuid('lts_permission_id')->constrained('lts_permissions')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['lts_role_id', 'lts_permission_id']);
            $table->index('lts_permission_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lts_role_permissions');
        Schema::dropIfExists('lts_user_roles');
        Schema::dropIfExists('lts_permissions');
        Schema::dropIfExists('lts_roles');
    }
};
