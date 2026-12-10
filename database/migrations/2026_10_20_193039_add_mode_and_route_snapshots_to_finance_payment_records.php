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
        foreach (['finance_payment_attempts', 'finance_payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('deployment_mode', 32)->nullable();
                $table->unsignedInteger('deployment_mode_version')->nullable();
                $table->string('merchant_owner_type', 16)->nullable();
                $table->uuid('merchant_owner_tenant_id')->nullable();
                $table->string('merchant_owner_key', 80)->nullable();
                $table->string('recipient_route', 24)->nullable();
                $table->unsignedInteger('destination_version')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['finance_payment_attempts', 'finance_payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn([
                    'deployment_mode',
                    'deployment_mode_version',
                    'merchant_owner_type',
                    'merchant_owner_tenant_id',
                    'merchant_owner_key',
                    'recipient_route',
                    'destination_version',
                ]);
            });
        }
    }
};
