<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\FinanceBill;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class FinanceBillExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<FinanceBill> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with([
                'student:id,student_code,name',
                'billType:id,name',
            ])
            ->withSum('payments', 'amount_paid')
            ->orderByDesc('issued_at')
            ->orderBy('invoice_number')
            ->get()
            ->map(function (FinanceBill $bill): array {
                $amountDue = (float) $bill->amount_due;
                $amountPaid = (float) ($bill->payments_sum_amount_paid ?? 0);

                return [
                    $bill->invoice_number,
                    $bill->student?->student_code,
                    $bill->student?->name,
                    $bill->billType?->name,
                    $bill->title_id,
                    $bill->original_amount,
                    $bill->discount_amount,
                    $bill->amount_due,
                    $amountPaid,
                    max($amountDue - $amountPaid, 0),
                    $bill->issued_at?->format('Y-m-d H:i:s'),
                    $bill->due_date?->format('Y-m-d'),
                    StudentValueLabel::status($bill->status),
                    $bill->notes_id,
                ];
            });
    }

    public function headings(): array
    {
        return ['Nomor invoice', 'Kode siswa', 'Nama siswa', 'Jenis tagihan', 'Judul tagihan', 'Nominal awal', 'Diskon', 'Jumlah tagihan', 'Sudah dibayar', 'Sisa tagihan', 'Tanggal terbit', 'Jatuh tempo', 'Status', 'Catatan'];
    }
}
