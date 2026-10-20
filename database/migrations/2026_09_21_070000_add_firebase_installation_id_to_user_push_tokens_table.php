<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->text('firebase_installation_id')->nullable()->unique()->after('token');
            $table->text('token')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->dropUnique(['firebase_installation_id']);
            $table->dropColumn('firebase_installation_id');
            $table->text('token')->nullable(false)->change();
        });
    }
};
