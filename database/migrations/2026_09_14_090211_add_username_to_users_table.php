<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('username', 150)->nullable()->after('tenant_id');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'username'], 'users_tenant_username_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_tenant_username_unique');
            $table->dropColumn('username');
        });
    }
};
