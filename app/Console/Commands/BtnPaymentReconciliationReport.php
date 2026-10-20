<?php

namespace App\Console\Commands;

use App\Services\BtnPaymentReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('btn:payments-reconciliation-report')]
#[Description('Laporan read-only rekonsiliasi BTN, VA, event, dan Finance')]
class BtnPaymentReconciliationReport extends Command
{
    public function handle(BtnPaymentReconciliationService $reconciliation): int
    {
        $this->info('Laporan rekonsiliasi BTN (read-only; tidak memanggil BTN dan tidak mengubah Finance).');
        foreach ($reconciliation->scan() as $case => $count) {
            $this->line($case . ': ' . $count);
        }

        return self::SUCCESS;
    }
}
