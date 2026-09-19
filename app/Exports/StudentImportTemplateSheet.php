<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class StudentImportTemplateSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'nama_lengkap *',
            'tanggal_lahir *',
            'tempat_lahir',
            'agama',
            'nik',
            'nisn',
            'jenis_kelamin',
            'alamat',
            'no_telp',
            'tanggal_bergabung',
            'status_pendaftaran',
            'status_pemain',
            'email_akun',
        ];
    }

    public function title(): string
    {
        return 'Data Siswa';
    }
}
