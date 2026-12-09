<?php

namespace App\Imports\Contracts;

use App\Imports\ImportResult;

interface ImportsPreparedRows
{
    /**
     * Menulis baris yang sudah divalidasi dan dinormalisasi. Setiap baris berjalan
     * dalam transaksinya sendiri sehingga satu baris gagal tidak membatalkan baris lain.
     *
     * @param  array<int, array<string, mixed>>  $rows  kunci = indeks baris pada file
     */
    public function importPreparedRows(array $rows): ImportResult;
}
