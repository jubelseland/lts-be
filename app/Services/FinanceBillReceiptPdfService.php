<?php

namespace App\Services;

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\Tenant;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class FinanceBillReceiptPdfService
{
    private const TEMPLATE_VERSION = 19;

    /** @var array{0: float, 1: float, 2: float, 3: float} */
    private const PAPER_SIZE = [0.0, 0.0, 595.28, 368.50];

    public function __construct(
        private readonly FinanceBillReceiptService $receiptService,
    ) {}

    public function download(FinanceBill $bill, User $user, bool $inline = false): Response
    {
        $disk = Storage::disk((string) config('filesystems.default'));
        $path = $this->cachePath($bill);

        if (! $disk->exists($path)) {
            $contents = Pdf::loadView(
                'finance.bills.receipt-pdf',
                $this->receiptService->viewData($bill, $user),
            )
                ->setPaper(self::PAPER_SIZE)
                ->setOptions([
                    'defaultFont' => 'DejaVu Sans',
                    'isFontSubsettingEnabled' => true,
                    'isJavascriptEnabled' => false,
                    'isRemoteEnabled' => false,
                ])
                ->output();

            $disk->put($path, $contents, [
                'visibility' => 'private',
                'ContentType' => 'application/pdf',
            ]);
        }

        $contents = $disk->get($path);

        if (! is_string($contents)) {
            throw new RuntimeException('PDF kwitansi tidak dapat dibaca dari storage.');
        }

        $filename = 'kwitansi-' . $this->receiptService->receiptNumber($bill) . '.pdf';

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($contents),
        ]);
    }

    private function cachePath(FinanceBill $bill): string
    {
        $tenant = Tenant::query()->whereKey($bill->tenant_id)->first();
        $payments = FinancePayment::query()
            ->where('finance_bill_id', $bill->id)
            ->with('paymentAttempt:id,created_at')
            ->orderBy('id')
            ->get(['id', 'payment_attempt_id', 'amount_paid', 'paid_at', 'updated_at'])
            ->map(fn (FinancePayment $payment): array => [
                'id' => (string) $payment->id,
                'amount_paid' => (string) $payment->amount_paid,
                'paid_at' => (string) $payment->getRawOriginal('paid_at'),
                'updated_at' => (string) $payment->getRawOriginal('updated_at'),
                'payment_attempt_created_at' => $payment->paymentAttempt?->getRawOriginal('created_at'),
            ])
            ->all();
        $version = hash('sha256', serialize([
            self::TEMPLATE_VERSION,
            (string) $bill->getRawOriginal('updated_at'),
            $tenant?->logo_path,
            $payments,
        ]));

        return 'finance/receipts/' . $bill->tenant_id . '/' . $bill->id . '/' . $version . '.pdf';
    }
}
