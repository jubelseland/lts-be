<?php

namespace App\Jobs;

use App\Models\FinanceBill;
use App\Services\FinanceBillReceiptPdfService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Renders the receipt PDF right after payment, so it shows the academy exactly as it was when the bill was paid. */
final class IssueFinanceBillReceipt implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $financeBillId,
    ) {}

    public function handle(FinanceBillReceiptPdfService $receipts): void
    {
        $bill = FinanceBill::query()->find($this->financeBillId);

        if ($bill?->status === 'paid') {
            $receipts->issue($bill);
        }
    }
}
