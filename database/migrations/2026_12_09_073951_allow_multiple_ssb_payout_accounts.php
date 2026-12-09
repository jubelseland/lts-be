<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ssb_payout_accounts', function (Blueprint $table): void {
            $table->boolean('is_default')->default(false)->after('account_holder_name');
            $table->index(['tenant_id', 'is_default']);
        });

        Schema::table('ssb_payout_accounts', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id']);
        });

        DB::table('ssb_payout_accounts')->update(['is_default' => true]);
    }

    public function down(): void
    {
        Schema::table('ssb_payout_accounts', function (Blueprint $table): void {
            $table->unique('tenant_id');
        });

        Schema::table('ssb_payout_accounts', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'is_default']);
            $table->dropColumn('is_default');
        });
    }
};
