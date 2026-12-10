<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_expenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_id')->constrained('competitions')->restrictOnDelete();
            $table->string('description', 180);
            $table->bigInteger('amount');
            $table->date('occurred_on');
            $table->string('payee', 180)->nullable();
            $table->string('reference', 180)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignUuid('voided_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['competition_id', 'occurred_on']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_expenses ADD CONSTRAINT competition_expenses_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_expenses');
    }
};
