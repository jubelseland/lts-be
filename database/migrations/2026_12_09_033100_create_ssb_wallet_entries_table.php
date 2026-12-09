<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssb_wallet_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ssb_wallet_id')->constrained('ssb_wallets')->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('direction', 10);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('source_type', 60);
            $table->uuid('source_id');
            $table->string('description', 255);
            $table->json('meta')->nullable();
            $table->timestamp('created_at');
            $table->unique(['source_type', 'source_id', 'direction']);
            $table->index(['tenant_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ssb_wallet_entries ADD CONSTRAINT ssb_wallet_entries_direction_check CHECK (direction IN ('credit', 'debit'))");
            DB::statement('ALTER TABLE ssb_wallet_entries ADD CONSTRAINT ssb_wallet_entries_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ssb_wallet_entries');
    }
};
