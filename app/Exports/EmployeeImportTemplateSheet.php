<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class EmployeeImportTemplateSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'nama_lengkap *',
            'nomor_employee',
            'nik',
            'no_ktp',
            'no_kta',
            'lisensi',
            'kode_tim',
            'peran *',
            'telepon',
            'alamat',
            'tanggal_lahir',
            'tempat_lahir',
            'jenis_kelamin',
            'agama',
            'tanggal_bergabung',
            'status_kepegawaian',
            'email_akun *',
            'password_akun *',
        ];
    }

    public function title(): string
    {
        return 'Template Employee';
    }
}
