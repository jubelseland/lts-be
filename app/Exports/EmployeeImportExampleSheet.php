<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class EmployeeImportExampleSheet implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use Concerns\HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['Budi Pelatih', null, '3273011203880001', '3273011203880001', 'KTA-001', 'Lisensi A', null, 'Pelatih', '081234567890', 'Jl. Stadion Utama', '1988-03-12', 'Bandung', 'Laki-laki', 'Islam', '2026-01-05', 'Aktif', 'budi.pelatih@example.com', 'password123'],
            ['Sari Keuangan', null, '3273012208920002', '3273012208920002', null, null, null, 'Operator Keuangan', '081298765432', 'Jl. Lapangan SSB', '1992-08-21', 'Jakarta', 'Perempuan', 'Kristen', '2026-01-10', 'Aktif', 'sari.keuangan@example.com', 'password123'],
            ['Tono Pelatih Tidak Aktif', null, '3273011806870003', '3273011806870003', 'KTA-003', 'Lisensi B', null, 'Pelatih', '081234567891', 'Jl. Stadion Barat', '1987-06-18', 'Surabaya', 'Laki-laki', 'Islam', '2026-01-12', 'Tidak aktif', 'tono.pelatih@example.com', 'password123'],
            ['Wulan Administrasi Tidak Aktif', null, null, null, null, null, null, 'Administrasi', '081298765433', 'Jl. Sekolah No. 4', '1995-11-27', 'Bogor', 'Perempuan', 'Katolik', '2026-01-15', 'Tidak aktif', 'wulan.admin@example.com', 'password123'],
            ['Uji Import Employee Baru', null, null, null, null, 'Lisensi C', null, 'Pelatih', '081200000099', 'Jl. SSB Baru No. 99', '1991-12-12', 'Depok', 'Laki-laki', 'Islam', '2026-09-03', 'Aktif', 'uji.import.employee.20260903@example.com', 'password123'],
        ];
    }

    public function headings(): array
    {
        return (new EmployeeImportTemplateSheet)->headings();
    }

    public function title(): string
    {
        return 'Contoh Data';
    }
}
