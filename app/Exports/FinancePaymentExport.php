<?php

namespace App\Exports;

use App\Models\FinancePayment;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** @implements FromCollection<int, array<int, mixed>> */
final class FinancePaymentExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with(['financeBill.student', 'paymentAttempt.paymentMethod'])
            ->get()
            ->map(fn (FinancePayment $payment): array => [
                $payment->financeBill?->invoice_number,
                $payment->financeBill?->student?->name,
                $payment->financeBill?->title_id,
                $payment->paymentAttempt?->provider,
                $payment->paymentAttempt?->paymentMethod?->name,
                $payment->paymentAttempt?->external_reference,
                $payment->amount_paid,
                $payment->fee_amount,
                $this->formatDate($payment->paid_at),
                $this->formatDate($payment->settled_at),
                $payment->settled_at !== null ? 'Diselesaikan' : 'Menunggu penyelesaian',
            ]);
    }

    public function headings(): array
    {
        return ['Nomor invoice', 'Nama siswa', 'Tagihan', 'Penyedia', 'Metode pembayaran', 'Referensi eksternal', 'Jumlah dibayar', 'Biaya admin', 'Tanggal dibayar', 'Tanggal penyelesaian', 'Status'];
    }

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date === null
            ? null
            : CarbonImmutable::instance($date)->setTimezone(TenantTimezone::forUser($this->actor))->format('Y-m-d H:i:s');
    }
}
