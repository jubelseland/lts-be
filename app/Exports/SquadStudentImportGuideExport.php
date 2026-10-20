<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\Squad;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class SquadStudentImportGuideExport implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function __construct(private readonly Squad $squad) {}

    public function array(): array
    {
        return [
            ['nisn_siswa *', 'Wajib (*)', 'Isi NISN jika tersedia. Bisa dikosongkan jika menggunakan NIK atau nama.'],
            ['nik_siswa *', 'Wajib (*)', 'Isi NIK jika NISN tidak digunakan. Minimal salah satu dari NISN, NIK, atau nama wajib diisi.'],
            ['nama_lengkap_siswa *', 'Wajib (*)', 'Nama harus sama persis dengan data siswa jika tidak menggunakan NISN/NIK.'],
            ['tanggal_mulai', 'Opsional', 'Format YYYY-MM-DD. Jika kosong, otomatis menggunakan tanggal import.'],
            ['catatan', 'Opsional', 'Catatan membership siswa dalam Tim.'],
            ['Kelompok usia Tim', 'Informasi', (string) ($this->squad->ageClass?->name ?? '-')],
            ['Usia Tim', 'Informasi', $this->squad->ageClass?->age === null ? '-' : $this->squad->ageClass->age . ' tahun'],
            ['Aturan proses', 'Penting', 'Siswa hanya dapat dimasukkan jika usianya sesuai dengan kelompok usia Tim.'],
            ['Aturan sheet', 'Penting', 'Hanya sheet pertama (Data Siswa Tim) yang diproses. Sheet Contoh Data dan Petunjuk tidak diproses.'],
            ['Baris kosong', 'Otomatis', 'Baris yang seluruh kolomnya kosong akan dilewati. Baris berisi data akan diproses sesuai isinya.'],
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
