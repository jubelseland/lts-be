<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropIndex(['subdomain', 'status']);
        });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->renameColumn('subdomain', 'slug');
        });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->index(['slug', 'status']);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['subdomain']);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('subdomain');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable()->after('slug');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->unique('subdomain');
        });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropIndex(['slug', 'status']);
        });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->renameColumn('slug', 'subdomain');
        });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->index(['subdomain', 'status']);
        });
    }
};
