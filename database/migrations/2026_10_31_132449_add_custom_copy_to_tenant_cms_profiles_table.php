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
        Schema::table('tenant_cms_profiles', function (Blueprint $table): void {
            $table->string('registration_cta_title')->nullable();
            $table->text('registration_cta_description')->nullable();
            $table->string('registration_fee_title')->nullable();
            $table->text('registration_fee_description')->nullable();
            $table->string('monthly_tuition_title')->nullable();
            $table->text('monthly_tuition_description')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_cms_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'registration_cta_title',
                'registration_cta_description',
                'registration_fee_title',
                'registration_fee_description',
                'monthly_tuition_title',
                'monthly_tuition_description',
            ]);
        });
    }
};
