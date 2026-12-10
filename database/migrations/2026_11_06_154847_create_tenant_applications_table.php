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
        Schema::create('tenant_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('academy_name', 150);
            $table->string('contact_name', 150);
            $table->string('email', 150);
            $table->string('phone', 30);
            $table->string('province', 100);
            $table->string('city', 100);
            $table->text('address')->nullable();
            $table->string('website', 255)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('privacy_consent_at');
            $table->string('status', 20)->default('pending');
            $table->text('review_note')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['email', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_applications');
    }
};
