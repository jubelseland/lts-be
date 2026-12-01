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
        Schema::create('tenant_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->smallInteger('rating');
            $table->text('comment');
            $table->char('ip_fingerprint', 64);
            $table->unique(['tenant_id', 'ip_fingerprint'], 'tenant_reviews_tenant_ip_unique');
            $table->index(['tenant_id', 'created_at'], 'tenant_reviews_tenant_created_at_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_reviews');
    }
};
