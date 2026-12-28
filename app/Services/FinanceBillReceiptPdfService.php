<?php

namespace App\Services;

use App\Models\FinanceBill;
use App\Models\FinanceBillReceipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;

final class FinanceBillReceiptPdfService
{
    private const PAPER_WIDTH = 595.28;

    /** @var list<float> A5 landscape first; taller only when long names or titles do not fit. */
    private const PAPER_HEIGHTS = [419.53, 510.24, 595.28];

    public function __construct(
        private readonly FinanceBillReceiptService $receiptService,
    ) {}

    /** Issues the receipt of a paid bill and stores its PDF once; later calls return it unchanged. */
    public function issue(FinanceBill $bill): FinanceBillReceipt
    {
        $receipt = FinanceBillReceipt::query()->where('finance_bill_id', $bill->getKey())->first();

        if ($receipt?->hasStoredPdf()) {
            return $receipt;
        }

        return DB::transaction(function () use ($bill): FinanceBillReceipt {
            $lockedBill = FinanceBill::query()->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedBill->status !== 'paid') {
                throw new LogicException('Only paid bills have a receipt.');
            }

            $receipt = FinanceBillReceipt::issueFor($lockedBill);

            if (! $receipt->hasStoredPdf()) {
                $this->storePdf($lockedBill, $receipt);
            }

            return $receipt;
        });
    }

    public function download(FinanceBill $bill, bool $inline = false): Response
    {
        $receipt = $this->issue($bill);
        $contents = $this->readStoredPdf($receipt) ?? $this->restorePdf($bill, $receipt);
        $filename = 'kwitansi-' . str_replace('/', '-', $receipt->receipt_number) . '.pdf';

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($contents),
        ]);
    }

    private function readStoredPdf(FinanceBillReceipt $receipt): ?string
    {
        $disk = Storage::disk(FinanceBillReceipt::DISK);
        $path = (string) $receipt->file_path;
        $contents = $disk->exists($path) ? $disk->get($path) : null;

        return is_string($contents) && hash_equals((string) $receipt->file_sha256, hash('sha256', $contents))
            ? $contents
            : null;
    }

    /** A lost or altered file is rebuilt under the same number and date rather than leaving the payer without proof. */
    private function restorePdf(FinanceBill $bill, FinanceBillReceipt $receipt): string
    {
        report(new RuntimeException('Stored PDF of receipt ' . $receipt->receipt_number . ' is missing or altered and was rendered again.'));

        return DB::transaction(function () use ($bill, $receipt): string {
            $lockedBill = FinanceBill::query()->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();

            return $this->storePdf($lockedBill, $receipt);
        });
    }

    private function storePdf(FinanceBill $bill, FinanceBillReceipt $receipt): string
    {
        $contents = $this->render($this->receiptService->viewData($bill, $receipt));
        $path = $receipt->tenant_id . '/' . $receipt->getKey() . '.pdf';

        Storage::disk(FinanceBillReceipt::DISK)->put($path, $contents);

        $receipt->update([
            'file_path' => $path,
            'file_sha256' => hash('sha256', $contents),
            'file_size' => strlen($contents),
        ]);

        return $contents;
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
}
