<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas baris per import
    |--------------------------------------------------------------------------
    |
    | Preview disimpan sebagai state Livewire, jadi jumlah baris dibatasi agar
    | payload tetap kecil. File yang melebihi batas ditolak seluruhnya.
    |
    */

    'max_rows' => (int) env('IMPORT_MAX_ROWS', 1000),

    /*
    |--------------------------------------------------------------------------
    | Ambang import latar belakang
    |--------------------------------------------------------------------------
    |
    | Jika jumlah baris valid melebihi ambang ini, import dijalankan lewat queue
    | dan hasilnya dikirim sebagai notifikasi database.
    |
    */

    'queue_threshold' => (int) env('IMPORT_QUEUE_THRESHOLD', 200),

    /*
    |--------------------------------------------------------------------------
    | Baris yang ditampilkan per kelompok pada preview
    |--------------------------------------------------------------------------
    */

    'preview_display_limit' => (int) env('IMPORT_PREVIEW_DISPLAY_LIMIT', 100),

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku laporan baris bermasalah (menit)
    |--------------------------------------------------------------------------
    */

    'error_report_ttl_minutes' => (int) env('IMPORT_ERROR_REPORT_TTL_MINUTES', 120),

];
