<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('birth_place', 150)->nullable()->after('birth_date');
            $table->string('religion', 50)->nullable()->after('birth_place');
            $table->string('phone', 30)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn(['birth_place', 'religion', 'phone']);
        });
    }
};
