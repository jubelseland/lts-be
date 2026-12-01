<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_entry_id')->unique()->constrained('competition_entries')->restrictOnDelete();
            $table->string('invoice_number', 32)->unique();
            $table->bigInteger('amount');
            $table->timestamp('issued_at');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['issued_at', 'due_at']);
        });

        self::addCheckConstraint('competition_invoices', 'competition_invoices_amount_positive', 'amount > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_invoices');
    }

    private static function addCheckConstraint(string $table, string $name, string $expression): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }
};
