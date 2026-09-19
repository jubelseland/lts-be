<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class GlobalSquadStudentImportGuideExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [
            ['kode_tim *', 'Wajib', 'Harus sama dengan kode Tim yang sudah terdaftar. Satu file dapat berisi banyak Tim.'],
            ['nisn_siswa', 'Opsional', 'Isi NISN jika tersedia. Dapat dikosongkan jika menggunakan email akun.'],
            ['email_akun', 'Opsional', 'Isi email akun siswa jika NISN tidak tersedia. Minimal salah satu identitas wajib diisi.'],
            ['tanggal_mulai', 'Opsional', 'Format YYYY-MM-DD. Jika kosong, otomatis menggunakan tanggal import.'],
            ['catatan', 'Opsional', 'Catatan membership siswa dalam Tim.'],
            ['Aturan usia', 'Penting', 'Usia siswa harus sesuai dengan kelompok usia Tim.'],
            ['Aturan identitas', 'Penting', 'Jika NISN dan email sama-sama diisi, keduanya harus menunjuk siswa yang sama.'],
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
