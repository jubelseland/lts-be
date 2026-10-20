<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\AutomaticSquadPromotionService;
use App\Support\TenantTimezone;
use Illuminate\Console\Command;

class RunAutomaticSquadPromotion extends Command
{
    protected $signature = 'squads:promote-automatically {--tenant= : UUID tenant tertentu} {--year= : Tahun promotion, default tahun berjalan} {--timezone= : Batasi tenant menurut timezone}';

    protected $description = 'Pindahkan siswa ke Tim tujuan berdasarkan jalur kenaikan aktif setiap awal tahun';

    public function handle(AutomaticSquadPromotionService $promotionService): int
    {
        $tenantId = $this->option('tenant');
        $yearOption = $this->option('year');
        $timezoneOption = $this->option('timezone');

        $tenants = $tenantId
            ? Tenant::query()->whereKey($tenantId)->get()
            : Tenant::query()->where('status', 'active')->get();

        if ($timezoneOption !== null) {
            $tenants = $tenants
                ->filter(fn (Tenant $tenant): bool => TenantTimezone::forTenant($tenant) === $timezoneOption)
                ->values();
        }

        if ($yearOption === null) {
            $tenants = $tenants->filter(function (Tenant $tenant): bool {
                $today = TenantTimezone::todayForTenant($tenant);

                return $today->month === 1 && $today->day === 1;
            })->values();

            if ($tenants->isEmpty()) {
                $this->info('Promotion tahunan hanya dijalankan pada 1 Januari. Gunakan --year untuk menjalankan tahun tertentu.');

                return self::SUCCESS;
            }
        }

        $total = 0;

        foreach ($tenants as $tenant) {
            $year = $yearOption === null
                ? TenantTimezone::todayForTenant($tenant)->year
                : (int) $yearOption;
            $run = $promotionService->runForYear($tenant, $year);

            if ($run === null) {
                $this->warn("Tenant {$tenant->slug}: tidak ada akun aktif untuk mencatat kenaikan otomatis.");

                continue;
            }

            $total += $run->promoted_count;
            $this->info("Tenant {$tenant->slug}, tahun {$year}: {$run->promoted_count} siswa dipindahkan.");
        }

        $this->info("Total {$total} siswa dipindahkan otomatis.");

        return self::SUCCESS;
    }
}
