<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteUsersTable();

            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS users_tenant_username_unique');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_login_identifier_check');
        }

        if ($driver === 'mysql') {
            // Drop the unique key before the column: MySQL would otherwise shrink
            // UNIQUE (tenant_id, username) down to UNIQUE (tenant_id), which allows
            // only a single user per tenant. MySQL also enforced the CHECK, which
            // blocks dropping the username column.
            try {
                DB::statement('DROP INDEX users_tenant_username_unique ON users');
            } catch (Throwable) {
                // Index was never created.
            }

            try {
                DB::statement('ALTER TABLE users DROP CHECK users_login_identifier_check');
            } catch (Throwable) {
                // Constraint was never created.
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['name', 'username', 'avatar_path']);
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('name', 150)->nullable();
                $table->string('username', 150)->nullable();
                $table->string('avatar_path', 255)->nullable();
            });

            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('name', 150)->nullable();
            $table->string('username', 150)->nullable();
            $table->string('avatar_path', 255)->nullable();
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX users_tenant_username_unique ON users (tenant_id, username) WHERE username IS NOT NULL');
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_login_identifier_check CHECK (username IS NOT NULL OR email IS NOT NULL)');
        }
    }

    private function rebuildSqliteUsersTable(): void
    {
        Schema::create('users_new', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('email', 150)->nullable();
            $table->string('password', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('updated_at');
        });

        DB::statement('INSERT INTO users_new (id, tenant_id, email, password, is_active, last_login_at, created_at, updated_at) SELECT id, tenant_id, email, password, is_active, last_login_at, created_at, updated_at FROM users');

        Schema::disableForeignKeyConstraints();
        Schema::drop('users');
        Schema::rename('users_new', 'users');
        Schema::enableForeignKeyConstraints();

        DB::statement('CREATE UNIQUE INDEX users_tenant_email_unique ON users (tenant_id, email) WHERE email IS NOT NULL');
    }
};
