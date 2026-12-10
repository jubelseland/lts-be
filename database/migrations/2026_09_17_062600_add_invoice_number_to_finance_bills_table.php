<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->string('invoice_number', 30)->nullable()->after('id');
        });

        DB::table('finance_bills')
            ->select('id')
            ->orderBy('id')
            ->each(function (object $bill): void {
                $normalizedId = strtoupper(str_replace('-', '', (string) $bill->id));

                DB::table('finance_bills')
                    ->where('id', $bill->id)
                    ->update(['invoice_number' => 'INV-' . substr($normalizedId, 0, 8) . '-' . substr($normalizedId, -12)]);
            });

        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->unique('invoice_number', 'finance_bills_invoice_number_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_invoice_number_unique');
            $table->dropColumn('invoice_number');
        });
    }
};
