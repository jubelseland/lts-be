<?php

namespace App\Console\Commands;

use App\Services\SsbAutoWithdrawalService;
use Illuminate\Console\Command;

final class ProcessAutoSsbWithdrawals extends Command
{
    protected $signature = 'ssb-withdrawals:process-auto';

    protected $description = 'Ajukan penarikan otomatis untuk SSB yang saldo dan jadwalnya memenuhi syarat';

    public function handle(SsbAutoWithdrawalService $withdrawals): int
    {
        $result = $withdrawals->process();

        $this->line('scanned: ' . $result['scanned']);
        $this->line('created: ' . $result['created']);
        $this->line('errors: ' . $result['errors']);

        foreach ($result['skipped'] as $reason => $count) {
            $this->line('skipped ' . $reason . ': ' . $count);
        }

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
