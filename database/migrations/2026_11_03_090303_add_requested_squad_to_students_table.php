<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->foreignUuid('requested_squad_id')
                ->nullable()
                ->after('user_id')
                ->constrained('squads')
                ->nullOnDelete();
            $table->index(['tenant_id', 'requested_squad_id']);
            $table->timestamp('registration_consent_at')->nullable();
            $table->string('registration_consent_version', 40)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'requested_squad_id']);
            $table->dropConstrainedForeignId('requested_squad_id');
            $table->dropColumn(['registration_consent_at', 'registration_consent_version']);
        });
    }
};
