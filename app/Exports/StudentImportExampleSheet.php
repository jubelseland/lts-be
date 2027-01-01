<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class StudentImportExampleSheet extends SafeExcelValueBinder implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['Alya Draft', '2012-01-15', 'Jakarta', 'Islam', '3174010101120001', '0098765432', 'SMP Negeri 1 Jakarta', 'Perempuan', 'Jl. Merdeka No. 1', '081200000001', '2026-01-05', 'Diterima', 'Aktif', 'alya.draft@example.com'],
            ['Bagas Submitted', '2011-05-20', 'Bandung', 'Islam', null, '2324.10.001', 'SMP Negeri 5 Bandung', 'Laki-laki', 'Jl. Sudirman No. 2', '081200000002', '2026-01-06', 'Diterima', 'Aktif', 'bagas.submitted@example.com'],
            ['Citra Review', '2013-08-10', 'Surabaya', 'Kristen', '3174011008130003', '21/0123', 'SD Negeri Ketabang 1 Surabaya', 'Perempuan', 'Jl. Diponegoro No. 3', '081200000003', '2026-01-07', 'Diterima', 'Aktif', 'citra.review@example.com'],
            ['Daffa Accepted', '2010-11-03', 'Depok', 'Islam', null, '0098765435', 'SMP Negeri 2 Depok', 'Laki-laki', 'Jl. Pahlawan No. 4', '081200000004', '2026-01-08', 'Diterima', 'Aktif', 'daffa.accepted@example.com'],
            ['Eka Rejected', '2012-02-25', 'Bogor', 'Katolik', '3174012502120005', '0098765436', 'SMP Regina Pacis Bogor', 'Perempuan', null, '081200000005', '2026-01-09', 'Diterima', 'Aktif', 'eka.rejected@example.com'],
            ['Fajar Waitlisted', '2011-09-18', 'Tangerang', 'Islam', null, '2223-07-045', 'MTs Negeri 1 Tangerang', 'Laki-laki', 'Jl. Mawar No. 6', '081200000006', '2026-01-10', 'Diterima', 'Aktif', 'fajar.waitlisted@example.com'],
            ['Uji Import Siswa Baru', '2012-12-12', 'Jakarta', 'Islam', '3174011212120012', '0098765499', 'SMP Negeri 12 Jakarta', 'Laki-laki', 'Jl. SSB Baru No. 12', '081200000012', '2026-09-03', 'Diterima', 'Aktif', 'uji.import.siswa.20260903@example.com'],
        ];
    }

    public function headings(): array
    {
        return (new StudentImportTemplateSheet)->headings();
    }

    public function title(): string
    {
        return 'Contoh Data';
    }
}
