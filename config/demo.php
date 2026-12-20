<?php

return [
    /*
    | Seed data demo (akun LTS, CMS, 20 SSB, kompetisi CUP dan Liga) hanya
    | berjalan di local/testing. Di staging (APP_ENV=staging) seeder demo
    | baru berjalan jika SEED_DEMO_DATA=true. Production selalu menolak.
    */
    'seed_enabled' => filter_var(env('SEED_DEMO_DATA', false), FILTER_VALIDATE_BOOL),

    /*
    | Password akun demo di staging wajib diisi secret minimal 12 karakter.
    | Di local/testing kosong berarti memakai "password".
    */
    'lts_password' => env('SEED_DEMO_LTS_PASSWORD'),
    'ssb_admin_password' => env('SEED_DEMO_SSB_ADMIN_PASSWORD'),
];
