<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class WalletReconciliationExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param list<array<string, mixed>> $rows */
    public function __construct(private readonly array $rows) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return collect($this->rows)->map(fn (array $row): array => [
            $row['tenant_name'],
            $row['payments_count'],
            $row['gross_amount'],
            $row['mdr_amount'],
            $row['platform_fee_amount'],
            $row['net_credited'],
            $row['withdrawals_requested'],
            $row['withdrawals_reversed'],
            $row['withdrawals_paid'],
            $row['withdrawals_held'],
            $row['balance'],
            $row['ledger_balance'],
            $row['issues'] === [] ? 'Sesuai' : implode(' | ', $row['issues']),
        ]);
    }

    public function headings(): array
    {
        return [
            'SSB', 'Jumlah pembayaran', 'Bruto dibayar siswa', 'MDR QRIS', 'Fee platform', 'Kredit dompet',
            'Penarikan diajukan', 'Penarikan dikembalikan', 'Penarikan ditransfer', 'Penarikan tertahan',
            'Saldo dompet', 'Saldo menurut buku besar', 'Status rekonsiliasi',
        ];
    }
}
