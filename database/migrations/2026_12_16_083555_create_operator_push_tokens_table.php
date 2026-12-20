<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Browser push registrations of LTS and Platform operators, who have no tenant and so cannot use `user_push_tokens`.
     */
    public function up(): void
    {
        Schema::create('operator_push_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuidMorphs('owner');
            $table->string('firebase_installation_id');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->timestamps();
            $table->unique(['owner_type', 'firebase_installation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_push_tokens');
    }
};
