<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class EmployeeImportGuideExport implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use Concerns\HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['nama_lengkap *', 'Wajib (*)', 'Nama lengkap pegawai.'],
            ['nomor_employee', 'Diabaikan', 'Nomor dibuat otomatis dari role, 2 digit kode Akademi, dan 4 digit acak. Kolom ini dipertahankan untuk kompatibilitas template lama.'],
            ['nik', 'Opsional', 'Nomor Induk Kependudukan pegawai.'],
            ['no_ktp', 'Opsional', 'Nomor KTP pegawai.'],
            ['no_kta', 'Opsional', 'Nomor KTA pegawai.'],
            ['lisensi', 'Opsional', 'Nomor lisensi pelatih; digunakan jika kolom peran berisi Pelatih.'],
            ['kode_tim', 'Opsional', 'Kode tim yang diajar pelatih. Kode tim harus sudah terdaftar dan satu pelatih hanya dapat memiliki satu tim aktif.'],
            ['peran *', 'Wajib (*)', 'Gunakan Pelatih atau nama role custom. Role baru akan dibuat otomatis jika belum ada.'],
            ['telepon', 'Opsional', 'Nomor telepon pegawai.'],
            ['alamat', 'Opsional', 'Alamat pegawai.'],
            ['tanggal_lahir', 'Opsional', 'Format tanggal YYYY-MM-DD.'],
            ['tempat_lahir', 'Opsional', 'Kota atau kabupaten tempat lahir Official atau Pelatih.'],
            ['jenis_kelamin', 'Opsional', 'Gunakan Laki-laki atau Perempuan. Kode lama male/female masih dinormalisasi.'],
            ['agama', 'Opsional', 'Gunakan Islam, Kristen, Katolik, Hindu, Buddha, Konghucu, atau Lainnya.'],
            ['tanggal_bergabung', 'Opsional', 'Format tanggal YYYY-MM-DD.'],
            ['status_kepegawaian', 'Opsional', 'Pilihan: Aktif atau Tidak aktif. Lihat kedua contoh pada sheet Contoh Data.'],
            ['Catatan akun', 'Otomatis', 'Import Excel selalu membuat akun pengguna baru dan menetapkan role pada kolom peran. Tidak ada opsi menghubungkan akun pada import.'],
            ['email_akun *', 'Wajib (*)', 'Email akun employee baru. Sistem akan otomatis mengubah email menjadi lowercase.'],
            ['password_akun *', 'Wajib (*)', 'Minimal 8 karakter untuk akun employee baru.'],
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
