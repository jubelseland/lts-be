<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class GlobalSquadStudentImportExampleSheet implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['tim_u12_a', '668042', null, 'Contoh kode siswa.'],
            ['tim_u13_a', '660317', null, 'Gunakan kode siswa dari Data Siswa.'],
            ['tim_u14_b', '650591', null, 'Kode siswa hanya berlaku pada Akademi yang sama.'],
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
