<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class SquadStudentImportTemplateSheet implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'nisn_siswa *',
            'nik_siswa *',
            'nama_lengkap_siswa *',
            'tanggal_mulai',
            'catatan',
        ];
    }

    public function title(): string
    {
        return 'Data Siswa Tim';
    }
}
