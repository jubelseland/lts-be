<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

final class StudentImportTemplateSheet implements FromArray, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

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
            'nis_nisn *',
            'sekolah_asal *',
            'jenis_kelamin',
            'alamat',
            'no_telp *',
            'tanggal_bergabung',
            'status_pendaftaran',
            'status_pemain',
            'email_akun',
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'B:B' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'E:F' => NumberFormat::FORMAT_TEXT,
            'K:K' => NumberFormat::FORMAT_DATE_YYYYMMDD,
        ];
    }

    public function title(): string
    {
        return 'Data Siswa';
    }
}
