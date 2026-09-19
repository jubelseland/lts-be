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
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('nik', 32)->nullable()->after('employee_number');
            $table->string('ktp_number', 32)->nullable()->after('nik');
            $table->string('kta_number', 32)->nullable()->after('ktp_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn(['nik', 'ktp_number', 'kta_number']);
        });
    }
};
