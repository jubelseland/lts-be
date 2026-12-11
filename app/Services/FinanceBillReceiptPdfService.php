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
    private const TEMPLATE_VERSION = 23;

    private const PAPER_WIDTH = 595.28;

    /** @var list<float> A5 landscape first; taller only when long names or titles do not fit. */
    private const PAPER_HEIGHTS = [419.53, 510.24, 595.28];

    public function __construct(
        private readonly FinanceBillReceiptService $receiptService,
    ) {}

    public function download(FinanceBill $bill, User $user, bool $inline = false): Response
    {
        $disk = Storage::disk((string) config('filesystems.default'));
        $path = $this->cachePath($bill);

        if (! $disk->exists($path)) {
            $disk->put($path, $this->render($this->receiptService->viewData($bill, $user)), [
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

    /** @param array<string, mixed> $viewData */
    private function render(array $viewData): string
    {
        $contents = '';

        foreach (self::PAPER_HEIGHTS as $height) {
            $pdf = Pdf::loadView('finance.bills.receipt-pdf', $viewData)
                ->setPaper([0.0, 0.0, self::PAPER_WIDTH, $height])
                ->setOptions([
                    'defaultFont' => 'DejaVu Sans',
                    'isFontSubsettingEnabled' => true,
                    'isJavascriptEnabled' => false,
                    'isRemoteEnabled' => false,
                ]);
            $contents = $pdf->output();

            if ($pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                break;
            }
        }

        return $contents;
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
