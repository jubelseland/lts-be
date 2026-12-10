<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('btn_credential_ownership_confirmations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('deployment_mode', 32);
            $table->char('credential_fingerprint', 64);
            $table->foreignUuid('confirmed_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestampTz('confirmed_at');
            $table->unique(['deployment_mode', 'credential_fingerprint'], 'btn_cred_confirm_mode_fingerprint_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('btn_credential_ownership_confirmations');
    }
};
