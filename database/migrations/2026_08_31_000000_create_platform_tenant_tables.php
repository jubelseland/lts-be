<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createPlatformAndTenant();
    }

    public function down(): void
    {
        foreach ([
            'home_banners',
            'attendance_settings',
            'tenant_settings',
            'tenants',
            'platform_users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createPlatformAndTenant(): void
    {
        Schema::create('platform_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('email', 150)->unique();
            $table->string('password', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $this->timestamps($table);
        });

        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('status', 20)->default('active');
            $this->timestamps($table);
        });

        Schema::create('tenant_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('timezone', 64)->default('Asia/Makassar');
            $this->timestamps($table);
        });

        Schema::create('attendance_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 11, 7);
            $table->integer('radius_meters');
            $table->boolean('require_selfie')->default(true);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });

        Schema::create('home_banners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('image_path', 255);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
