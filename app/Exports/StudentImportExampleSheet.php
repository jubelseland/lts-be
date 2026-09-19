<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class StudentImportExampleSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [
            ['Alya Draft', '2012-01-15', 'Jakarta', 'Islam', '3174010101120001', '0098765432', 'Perempuan', 'Jl. Merdeka No. 1', '081200000001', '2026-01-05', 'Draft', 'Menunggu', 'alya.draft@example.com'],
            ['Bagas Submitted', '2011-05-20', 'Bandung', 'Islam', null, '0098765433', 'Laki-laki', 'Jl. Sudirman No. 2', '081200000002', '2026-01-06', 'Diajukan', 'Aktif', 'bagas.submitted@example.com'],
            ['Citra Review', '2013-08-10', 'Surabaya', 'Kristen', '3174011008130003', null, 'Perempuan', 'Jl. Diponegoro No. 3', '081200000003', '2026-01-07', 'Sedang ditinjau', 'Tidak aktif', 'citra.review@example.com'],
            ['Daffa Accepted', '2010-11-03', 'Depok', 'Islam', null, '0098765435', 'Laki-laki', 'Jl. Pahlawan No. 4', '081200000004', '2026-01-08', 'Diterima', 'Alumni', 'daffa.accepted@example.com'],
            ['Eka Rejected', '2012-02-25', 'Bogor', 'Katolik', '3174012502120005', '0098765436', 'Perempuan', null, '081200000005', '2026-01-09', 'Ditolak', 'Menunggu', 'eka.rejected@example.com'],
            ['Fajar Waitlisted', '2011-09-18', 'Tangerang', 'Islam', null, null, 'Laki-laki', 'Jl. Mawar No. 6', '081200000006', '2026-01-10', 'Daftar tunggu', 'Aktif', 'fajar.waitlisted@example.com'],
            ['Uji Import Siswa Baru', '2012-12-12', 'Jakarta', 'Islam', '3174011212120012', '0098765499', 'Laki-laki', 'Jl. SSB Baru No. 12', '081200000012', '2026-09-03', 'Diterima', 'Aktif', 'uji.import.siswa.20260903@example.com'],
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
