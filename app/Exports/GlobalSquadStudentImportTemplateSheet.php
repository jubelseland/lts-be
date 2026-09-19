<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class GlobalSquadStudentImportTemplateSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return ['kode_tim *', 'nisn_siswa', 'email_akun', 'tanggal_mulai', 'catatan'];
    }

    public function title(): string
    {
        return 'Data Siswa Tim';
    }
}
