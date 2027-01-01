<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

final class StudentImportGuideExport implements FromArray, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    public function array(): array
    {
        return [
            ['nama_lengkap *', 'Wajib (*)', 'Nama lengkap siswa.'],
            ['tanggal_lahir *', 'Wajib (*)', 'Gunakan sel tanggal Excel atau format teks YYYY-MM-DD. Format teks lain yang ambigu akan ditolak. Password awal otomatis memakai DDMMYY.'],
            ['tempat_lahir', 'Opsional', 'Kota atau kabupaten tempat lahir siswa.'],
            ['agama', 'Opsional', 'Agama siswa.'],
            ['nik', 'Opsional', 'Nomor Induk Kependudukan (16 digit). Isi sebagai teks agar angka tidak berubah.'],
            ['nis_nisn *', 'Wajib (*)', 'NIS dari sekolah atau NISN, tidak boleh sama dengan siswa lain. Hanya angka, boleh dipisah titik, garis miring, atau tanda hubung (contoh 0098765432, 2324.10.001, 21/0123). Isi sebagai teks agar angka 0 di depan tidak hilang. Siswa dapat login memakai nomor ini.'],
            ['sekolah_asal *', 'Wajib (*)', 'Nama sekolah asal siswa, minimal 3 karakter. Contoh: SMP Negeri 1 Jakarta.'],
            ['jenis_kelamin', 'Opsional', 'Gunakan Laki-laki atau Perempuan. Kode male/female lama tetap diterima.'],
            ['alamat', 'Opsional', 'Alamat tempat tinggal siswa.'],
            ['no_telp *', 'Wajib (*)', 'Nomor telepon siswa. Digunakan untuk kebutuhan nomor virtual account.'],
            ['tanggal_bergabung', 'Opsional', 'Gunakan sel tanggal Excel atau format teks YYYY-MM-DD.'],
            ['status_pendaftaran', 'Otomatis', 'Import siswa selalu menetapkan status pendaftaran Diterima. Nilai pada kolom ini diabaikan.'],
            ['status_pemain', 'Otomatis', 'Import siswa selalu menetapkan status pemain Aktif. Nilai pada kolom ini diabaikan.'],
            ['Username', 'Otomatis', 'Format username adalah kata pertama.nama terakhir ditambah tepat 5 digit random, tanpa data pribadi. Selain username, siswa juga dapat login memakai NIS/NISN.'],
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
