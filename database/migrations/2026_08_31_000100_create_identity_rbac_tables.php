<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createIdentity();
    }

    public function down(): void
    {
        foreach ([
            'role_permissions',
            'user_roles',
            'users',
            'permissions',
            'roles',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createIdentity(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 100);
            $table->string('name', 150);
            $table->boolean('is_system')->default(false);
            $this->timestamps($table);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 150)->unique();
            $table->string('module', 100);
            $table->string('action', 100);
            $table->string('description', 255)->nullable();
            $this->timestamps($table);
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('username', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('password', 255);
            $table->string('avatar_path', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $this->timestamps($table);
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'role_id']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignUuid('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['role_id', 'permission_id']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
