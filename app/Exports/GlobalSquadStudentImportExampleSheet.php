<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class GlobalSquadStudentImportExampleSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [
            ['tim_u12_a', '0098765432', null, '2026-09-03', 'Contoh identifikasi menggunakan NISN.'],
            ['tim_u13_a', null, 'siswa.contoh@example.com', '2026-09-03', 'Contoh identifikasi menggunakan email akun.'],
            ['tim_u14_b', '0011223344', 'siswa.lengkap@example.com', '2026-09-03', 'NISN dan email dapat diisi bersamaan untuk validasi.'],
        ];
    }

    public function headings(): array
    {
        return (new GlobalSquadStudentImportTemplateSheet)->headings();
    }

    public function title(): string
    {
        return 'Contoh Data';
    }
}
