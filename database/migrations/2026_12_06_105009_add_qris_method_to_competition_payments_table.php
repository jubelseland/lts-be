<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_payments DROP CONSTRAINT IF EXISTS competition_payments_method_valid');
            DB::statement("ALTER TABLE competition_payments ADD CONSTRAINT competition_payments_method_valid CHECK (method IN ('cash', 'bank_transfer', 'qris', 'other'))");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_payments DROP CONSTRAINT IF EXISTS competition_payments_method_valid');
            DB::statement("ALTER TABLE competition_payments ADD CONSTRAINT competition_payments_method_valid CHECK (method IN ('cash', 'bank_transfer', 'other'))");
        }
    }
};
