<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\RecurringFinanceBillIssuer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('finance:bills:generate-recurring')]
#[Description('Terbitkan tagihan siswa untuk siklus tagihan yang sedang berjalan')]
class GenerateRecurringFinanceBills extends Command
{
    public function handle(RecurringFinanceBillIssuer $issuer): int
    {
        $created = 0;

        $tenants = Tenant::query()->where('status', 'active')->pluck('id');

        foreach ($tenants as $tenantId) {
            $created += $issuer->issueForTenant((string) $tenantId);
        }

        $this->info("{$created} tagihan siklus diterbitkan.");

        return self::SUCCESS;
    }
}
