<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $invalidPayerCount = DB::table('btn_payer_identities')
            ->whereRaw("customer_no !~ '^[0-9]{12}$'")
            ->count();
        $invalidAccountCount = DB::table('btn_va_lifecycle_accounts')
            ->whereRaw("customer_no !~ '^[0-9]{12}$'")
            ->count();

        if ($invalidPayerCount > 0 || $invalidAccountCount > 0) {
            throw new RuntimeException('Existing BTN customerNo values require explicit reconciliation before applying the 12-digit phone mapping.');
        }

        DB::statement('ALTER TABLE btn_payer_identities DROP CONSTRAINT IF EXISTS btn_payer_identities_customer_no_check');
        DB::statement("ALTER TABLE btn_payer_identities ADD CONSTRAINT btn_payer_identities_customer_no_check CHECK (customer_no ~ '^[0-9]{12}$')");
        DB::statement('ALTER TABLE btn_va_lifecycle_accounts DROP CONSTRAINT IF EXISTS btn_va_lifecycle_accounts_customer_no_check');
        DB::statement("ALTER TABLE btn_va_lifecycle_accounts ADD CONSTRAINT btn_va_lifecycle_accounts_customer_no_check CHECK (customer_no ~ '^[0-9]{12}$')");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE btn_payer_identities DROP CONSTRAINT IF EXISTS btn_payer_identities_customer_no_check');
        DB::statement("ALTER TABLE btn_payer_identities ADD CONSTRAINT btn_payer_identities_customer_no_check CHECK (customer_no ~ '^[0-9]{14}$')");
        DB::statement('ALTER TABLE btn_va_lifecycle_accounts DROP CONSTRAINT IF EXISTS btn_va_lifecycle_accounts_customer_no_check');
        DB::statement("ALTER TABLE btn_va_lifecycle_accounts ADD CONSTRAINT btn_va_lifecycle_accounts_customer_no_check CHECK (customer_no ~ '^[0-9]{14}$')");
    }
};
