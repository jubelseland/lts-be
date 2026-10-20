<?php

namespace App\Console\Commands;

use App\Services\PhoneBackfillPlanner;
use App\Services\PhoneBackfillSourceReader;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use PDOException;

final class PreviewPhoneBackfill extends Command
{
    protected $signature = 'phones:preview-backfill {--details : Tampilkan klasifikasi dan lokasi sumber tanpa membuka nomor telepon}';

    protected $description = 'Rencanakan backfill nomor telepon secara read-only dengan nilai nomor tersamarkan';

    public function handle(PhoneBackfillSourceReader $sourceReader, PhoneBackfillPlanner $planner): int
    {
        try {
            $plan = $planner->plan($sourceReader->read());
        } catch (QueryException | PDOException) {
            $this->error('Preview tidak dapat membaca tabel atau koneksi sumber. Tidak ada data yang diubah.');

            return self::FAILURE;
        }

        $this->info('Preview backfill telepon (read-only; nomor tidak ditampilkan penuh)');

        $labels = [
            'total_records_examined' => 'Total record diperiksa',
            'records_with_phone' => 'Record berisi telepon',
            'valid_e164_values' => 'Nomor valid E.164',
            'invalid_numbers' => 'Nomor tidak valid',
            'ambiguous_region_numbers' => 'Nomor ambigu karena region',
            'candidate_canonical_identities' => 'Kandidat canonical identity',
            'proven_mirrored_profile_groups' => 'Grup profil mirror terverifikasi',
            'duplicate_ownership_conflict_groups' => 'Grup konflik kepemilikan',
            'contacts_requiring_manual_classification' => 'Record perlu klasifikasi manual',
            'records_ready_for_backfill' => 'Record siap backfill',
            'records_blocked_from_backfill' => 'Record diblokir dari backfill',
        ];

        foreach ($labels as $key => $label) {
            $this->line($label . ': ' . $plan['summary'][$key]);
        }

        foreach ($plan['classification_counts'] as $classification => $count) {
            $this->line($classification . ': ' . $count);
        }

        if ($this->option('details')) {
            foreach ($plan['records'] as $record) {
                $this->line(sprintf(
                    '%s %s#%s field=%s phone=%s reason=%s coach_profiles=%s',
                    $record['classification'],
                    $record['source_table'],
                    $record['source_id'],
                    $record['field'],
                    $record['masked_phone'] ?? '(none)',
                    $record['reason'],
                    $record['related_coach_profile_ids'] === [] ? '(none)' : implode(',', $record['related_coach_profile_ids']),
                ));
            }
        }

        $this->comment('Tidak ada canonical identity, phone claim, relasi, atau record database yang dibuat.');

        return self::SUCCESS;
    }
}
