<?php

namespace App\Enums;

/**
 * What an emailed one-time code proves. A code issued for one purpose never verifies another.
 */
enum OneTimeCodePurpose: string
{
    case PasswordReset = 'password_reset';
    case TenantApplicationEmail = 'tenant_application_email';

    public function mailSubject(): string
    {
        return match ($this) {
            self::PasswordReset => 'Kode atur ulang kata sandi Liga TopSkor',
            self::TenantApplicationEmail => 'Kode verifikasi email pendaftaran SSB',
        };
    }

    public function mailIntro(): string
    {
        return match ($this) {
            self::PasswordReset => 'Kami menerima permintaan untuk mengatur ulang kata sandi akun Liga TopSkor dengan email ini. Masukkan kode berikut di halaman lupa kata sandi:',
            self::TenantApplicationEmail => 'Masukkan kode berikut di formulir pendaftaran SSB untuk memverifikasi email Anda:',
        };
    }

    public function mailIgnoreNotice(): string
    {
        return match ($this) {
            self::PasswordReset => 'Jika Anda tidak meminta pengaturan ulang kata sandi, abaikan email ini. Kata sandi Anda tidak berubah.',
            self::TenantApplicationEmail => 'Jika Anda tidak sedang mendaftarkan SSB di Liga TopSkor, abaikan email ini.',
        };
    }
}
