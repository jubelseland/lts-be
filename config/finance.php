<?php

return [
    /*
    | Pembayaran tagihan siswa secara tunai/transfer yang dicatat tanpa bukti
    | dimatikan. Set FINANCE_OFFLINE_PAYMENTS_ENABLED=true untuk menyalakannya
    | kembali. Pembayaran QRIS berbukti dan BTN VA tidak terpengaruh.
    */
    'offline_payments_enabled' => (bool) env('FINANCE_OFFLINE_PAYMENTS_ENABLED', false),
];
