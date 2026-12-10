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
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->string('merchant_owner_type', 32)->nullable()->change();
        });

        Schema::table('btn_payment_events', function (Blueprint $table): void {
            $table->string('reconciliation_status', 80)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->string('merchant_owner_type', 16)->nullable()->change();
        });

        Schema::table('btn_payment_events', function (Blueprint $table): void {
            $table->string('reconciliation_status', 40)->nullable()->change();
        });
    }
};
