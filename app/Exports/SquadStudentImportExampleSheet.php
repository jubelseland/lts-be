<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class SquadStudentImportExampleSheet implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['0098765432', null, 'Alya Contoh NISN', '2026-09-03', 'Contoh identifikasi menggunakan NISN.'],
            [null, '3174010101120001', 'Bagas Contoh NIK', '2026-09-03', 'Contoh identifikasi menggunakan NIK.'],
            [null, null, 'Citra Contoh Nama', '2026-09-03', 'Contoh identifikasi menggunakan nama lengkap.'],
        ];
    }

    public function headings(): array
    {
        return (new SquadStudentImportTemplateSheet)->headings();
    }

    public function title(): string
    {
        return 'Contoh Data';
    }
}
