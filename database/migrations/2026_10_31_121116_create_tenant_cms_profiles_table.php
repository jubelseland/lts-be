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
        Schema::create('tenant_cms_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->text('vision')->nullable();
            $table->json('missions')->nullable();
            $table->string('curriculum')->nullable();
            $table->text('curriculum_description')->nullable();
            $table->json('facilities')->nullable();
            $table->boolean('registration_open')->default(false);
            $table->string('registration_label')->nullable();
            $table->unsignedInteger('registration_quota')->nullable();
            $table->date('registration_deadline')->nullable();
            $table->string('registration_age_groups')->nullable();
            $table->text('registration_note')->nullable();
            $table->unsignedBigInteger('registration_fee')->nullable();
            $table->string('registration_fee_period')->nullable();
            $table->json('registration_includes')->nullable();
            $table->unsignedBigInteger('monthly_tuition')->nullable();
            $table->string('tuition_period')->nullable();
            $table->json('tuition_includes')->nullable();
            $table->json('payment_methods')->nullable();
            $table->json('documents')->nullable();
            $table->string('homebase_image_path')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_cms_profiles');
    }
};
