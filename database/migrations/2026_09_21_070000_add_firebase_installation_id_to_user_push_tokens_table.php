<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            // MySQL cannot index a TEXT/BLOB column without a prefix length, and
            // `token` already carries a unique key. Keep both as bounded strings.
            if (Schema::hasColumn('user_push_tokens', 'firebase_installation_id')) {
                $table->string('firebase_installation_id', 191)->nullable()->change();
            } else {
                $table->string('firebase_installation_id', 191)->nullable()->after('token');
            }

            $table->string('token', 255)->nullable()->change();
        });

        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->unique('firebase_installation_id', 'user_push_tokens_firebase_installation_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->dropUnique('user_push_tokens_firebase_installation_id_unique');
            $table->dropColumn('firebase_installation_id');
            $table->string('token', 255)->nullable(false)->change();
        });
    }
};
