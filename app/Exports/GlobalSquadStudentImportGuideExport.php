<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class GlobalSquadStudentImportGuideExport implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['kode_tim *', 'Wajib', 'Harus sama dengan kode Tim yang sudah terdaftar. Satu file dapat berisi banyak Tim.'],
            ['kode_siswa *', 'Wajib', 'Masukkan kode siswa 6 angka dari Data Siswa. Kode harus berasal dari Akademi yang sama.'],
            ['tanggal_mulai', 'Opsional', 'Format YYYY-MM-DD. Jika kosong, otomatis menggunakan tanggal import.'],
            ['catatan', 'Opsional', 'Catatan membership siswa dalam Tim.'],
            ['Aturan usia', 'Penting', 'Usia siswa harus sesuai dengan kelompok usia Tim.'],
            ['Aturan kode', 'Penting', 'Kode siswa tetap dan unik. Pastikan kode benar sebelum mengunggah file. Kolom wajib bertanda merah.'],
            ['Aturan sheet', 'Penting', 'Hanya sheet pertama (Data Siswa Tim) yang diproses.'],
            ['Baris kosong', 'Otomatis', 'Baris yang seluruh kolomnya kosong akan dilewati.'],
        ];
    }

    public function headings(): array
    {
        return ['Kolom', 'Keterangan', 'Petunjuk'];
    }

    public function title(): string
    {
        return 'Petunjuk';
    }
}
