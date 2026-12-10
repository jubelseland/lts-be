<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('academy_code', 30)->nullable()->after('slug');
            $table->string('owner_name', 150)->nullable()->after('academy_code');
            $table->date('founded_at')->nullable()->after('owner_name');
            $table->string('short_name', 80)->nullable()->after('founded_at');
            $table->string('official_nickname', 100)->nullable()->after('short_name');
            $table->text('description')->nullable()->after('official_nickname');
            $table->boolean('is_verified')->default(false)->after('description');
            $table->string('homebase_name', 150)->nullable()->after('is_verified');
            $table->text('homebase_address')->nullable()->after('homebase_name');
            $table->text('homebase_description')->nullable()->after('homebase_address');
            $table->string('homebase_quality', 150)->nullable()->after('homebase_description');
            $table->text('homebase_map_url')->nullable()->after('homebase_quality');
            $table->json('admin_contacts')->nullable()->after('homebase_map_url');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'academy_code',
                'owner_name',
                'founded_at',
                'short_name',
                'official_nickname',
                'description',
                'is_verified',
                'homebase_name',
                'homebase_address',
                'homebase_description',
                'homebase_quality',
                'homebase_map_url',
                'admin_contacts',
            ]);
        });
    }
};
