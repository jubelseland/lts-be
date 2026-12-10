<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssb_wallets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('balance_amount')->default(0);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ssb_wallets ADD CONSTRAINT ssb_wallets_balance_check CHECK (balance_amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ssb_wallets');
    }
};
