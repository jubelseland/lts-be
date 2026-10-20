<?php

namespace App\Console\Commands;

use App\Exceptions\PhoneNumberValidationException;
use App\Services\PhoneConflictAudit;
use App\Services\PhoneConflictAuditSourceReader;
use App\Services\PhoneNumberNormalizer;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use PDOException;

final class AuditGlobalPhoneConflicts extends Command
{
    protected $signature = 'phones:audit-global {--region= : Region ISO-3166-1 alpha-2 yang dipilih eksplisit untuk nomor lokal}';

    protected $description = 'Audit read-only konflik nomor telepon global dengan keluaran nomor tersamarkan';

    public function handle(PhoneConflictAuditSourceReader $sourceReader, PhoneConflictAudit $audit): int
    {
        $region = $this->option('region');

        if ($region !== null && trim((string) $region) !== '') {
            $region = (string) $region;

            try {
                $region = app(PhoneNumberNormalizer::class)->normalizeRegion($region);
            } catch (PhoneNumberValidationException $exception) {
                if ($exception->reason === 'invalid_region') {
                    $this->error('Region tidak valid atau tidak didukung. Gunakan kode wilayah ISO dua huruf.');

                    return self::FAILURE;
                }
            }
        } else {
            $region = null;
        }

        try {
            $report = $audit->audit($sourceReader->read(), $region);
        } catch (QueryException | PDOException) {
            $this->error('Audit tidak dapat dijalankan karena koneksi database atau tabel sumber tidak tersedia. Tidak ada hasil yang dibuat.');

            return self::FAILURE;
        }

        $this->info('Audit nomor telepon global (read-only; nilai nomor selalu tersamarkan)');
        $this->line('Region eksplisit: ' . ($region ?? 'tidak diberikan; nomor non-internasional tanpa konteks dihitung ambigu'));
        $this->line('Nonempty: ' . $report['nonempty']);
        $this->line('Berhasil dinormalisasi: ' . $report['normalized']);
        $this->line('Tidak valid: ' . $report['invalid']);
        $this->line('Ambigu karena region tidak diketahui: ' . $report['ambiguous_region']);
        $this->line('Grup format ekuivalen: ' . $report['equivalent_format_groups']);
        $this->line('Kemungkinan konflik lintas tabel: ' . $report['possible_cross_table_collisions']);
        $this->line('Kemungkinan konflik lintas tenant: ' . $report['possible_cross_tenant_collisions']);
        $this->line('Grup mirror identitas terkonfirmasi: ' . $report['confirmed_identity_mirror_groups']);
        $this->line('Grup ownership NEEDS_REVIEW: ' . $report['needs_review_ownership_groups']);

        foreach (['invalid_sources' => 'Sumber nomor tidak valid', 'ambiguous_region_sources' => 'Sumber region ambigu'] as $key => $label) {
            foreach ($report[$key] as $source) {
                $this->line(sprintf(
                    '%s: %s#%s field=%s tenant=%s reason=%s',
                    $label,
                    $source['source_table'],
                    $source['source_id'],
                    $source['field'],
                    $source['tenant_id'] ?? 'none',
                    $source['reason'],
                ));
            }
        }

        foreach ($report['confirmed_identity_mirror_details'] as $group) {
            $this->newLine();
            $this->line('CONFIRMED_IDENTITY_MIRROR ' . $group['phone']);

            foreach ($group['sources'] as $source) {
                $this->line(sprintf(
                    '  %s#%s field=%s tenant=%s',
                    $source['source_table'],
                    $source['source_id'],
                    $source['field'],
                    $source['tenant_id'] ?? 'none',
                ));
            }
        }

        foreach ($report['collision_groups'] as $group) {
            $this->newLine();
            $this->line($group['classification'] . ' ' . $group['phone']);

            foreach ($group['sources'] as $source) {
                $this->line(sprintf(
                    '  %s#%s field=%s tenant=%s',
                    $source['source_table'],
                    $source['source_id'],
                    $source['field'],
                    $source['tenant_id'] ?? 'none',
                ));
            }
        }

        return self::SUCCESS;
    }
}
