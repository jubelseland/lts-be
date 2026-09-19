<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class StudentImportGuideExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [
            ['nama_lengkap *', 'Wajib (*)', 'Nama lengkap siswa.'],
            ['tanggal_lahir *', 'Wajib (*)', 'Format tanggal YYYY-MM-DD.'],
            ['tempat_lahir', 'Opsional', 'Kota atau kabupaten tempat lahir siswa.'],
            ['agama', 'Opsional', 'Agama siswa.'],
            ['nik', 'Opsional', 'Nomor Induk Kependudukan.'],
            ['nisn', 'Opsional', 'Nomor Induk Siswa Nasional.'],
            ['jenis_kelamin', 'Opsional', 'Gunakan Laki-laki atau Perempuan. Kode male/female lama tetap diterima.'],
            ['alamat', 'Opsional', 'Alamat tempat tinggal siswa.'],
            ['no_telp', 'Opsional', 'Nomor telepon siswa.'],
            ['tanggal_bergabung', 'Opsional', 'Format tanggal YYYY-MM-DD.'],
            ['status_pendaftaran', 'Opsional', 'Pilihan: Draf, Diajukan, Sedang ditinjau, Diterima, Ditolak, atau Daftar tunggu. Kode lama tetap diterima.'],
            ['status_pemain', 'Opsional', 'Pilihan: Menunggu, Aktif, Tidak aktif, atau Alumni. Kode lama tetap diterima.'],
            ['Username', 'Otomatis', 'Format username adalah kata pertama.nama terakhir ditambah tepat 5 digit random, tanpa data pribadi.'],
            ['email_akun', 'Opsional', 'Email akun siswa. Sistem akan otomatis mengubah email menjadi lowercase.'],
            ['Password awal', 'Otomatis', 'Password awal dibuat dari tanggal lahir dengan format DDMMYY.'],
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
