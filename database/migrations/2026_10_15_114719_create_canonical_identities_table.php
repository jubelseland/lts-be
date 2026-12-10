<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('canonical_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->enum('identity_kind', ['person', 'organization']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('canonical_identities') && DB::table('canonical_identities')->exists()) {
            throw new RuntimeException('Phone registry rollback is blocked while canonical identities exist.');
        }

        Schema::dropIfExists('canonical_identities');
    }
};
