<?php

namespace App\Console\Commands;

use App\Services\LocalTenantDomainRegistrar;
use Illuminate\Console\Command;

class SyncTenantLocalDomains extends Command
{
    protected $signature = 'tenancy:sync-local-domains
                            {--hosts : Tampilkan entri hosts 127.0.0.1 untuk subdomain aktif yang belum resolve}
                            {--dry-run : Periksa status resolusi DNS lokal tanpa menjalankan herd link}';

    protected $description = 'Periksa dan sinkronkan subdomain SSB aktif ke Herd / DNS lokal.';

    public function handle(LocalTenantDomainRegistrar $registrar): int
    {
        if ($this->option('hosts')) {
            $missing = $registrar->missingLocalHosts();

            if ($missing === []) {
                $this->info('Semua subdomain SSB aktif sudah resolve ke 127.0.0.1.');

                return self::SUCCESS;
            }

            $this->line('# Tambahkan entri berikut ke hosts atau gunakan wildcard DNS (*.' . config('tenancy.base_domain') . '):');

            foreach ($missing as $host) {
                $this->line("127.0.0.1 {$host}");
            }

            return self::SUCCESS;
        }

        $results = $registrar->syncAllActive(attemptHerdLink: ! (bool) $this->option('dry-run'));

        if ($results === []) {
            $this->info('Belum ada SSB aktif dengan subdomain.');

            return self::SUCCESS;
        }

        $this->table(
            ['SSB', 'Host Portal', 'Terdaftar', 'Status'],
            array_map(fn (array $row): array => [
                $row['tenant'],
                $row['host'],
                $row['registered'] ? 'Ya' : 'Belum',
                $row['status'],
            ], $results),
        );

        $missingCount = count(array_filter($results, fn (array $row): bool => ! $row['registered']));

        if ($missingCount > 0) {
            $this->warn("Terdapat {$missingCount} subdomain yang belum resolve ke 127.0.0.1 di DNS lokal.");
            $this->line('Jalankan `php artisan tenancy:sync-local-domains --hosts` atau jalankan terminal sebagai Administrator untuk memetakan domain `.test` lokal.');
        } else {
            $this->info('Semua subdomain SSB aktif siap diakses.');
        }

        return self::SUCCESS;
    }
}
