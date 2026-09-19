<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\TrainingSessionGenerator;
use Illuminate\Console\Command;

class GenerateTrainingSessions extends Command
{
    protected $signature = 'training-sessions:generate {--tenant= : UUID tenant tertentu}';

    protected $description = 'Generate seluruh sesi latihan dari rentang template mingguan';

    public function handle(TrainingSessionGenerator $generator): int
    {
        $tenantId = $this->option('tenant');

        $tenants = $tenantId
            ? Tenant::query()->whereKey($tenantId)->get()
            : Tenant::query()->where('status', 'active')->get();

        $total = 0;

        foreach ($tenants as $tenant) {
            $created = $generator->generateForTenant((string) $tenant->id);
            $total += $created;
            $this->info("Tenant {$tenant->slug}: {$created} sesi baru");
        }

        $this->info("Total {$total} sesi latihan dibuat.");

        return self::SUCCESS;
    }
}
