<?php

namespace App\Exceptions;

use RuntimeException;

class ModeSwitchConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Konfigurasi mode berubah sejak halaman dibuka. Muat ulang dan jalankan preflight kembali.');
    }
}
