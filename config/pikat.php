<?php

return [
    // Waktu disimpan UTC, ditampilkan di zona ini.
    'display_timezone' => 'Asia/Jakarta',

    // Nama, kelas, dan tenggat peminjam di katalog siswa. Foto, NIS, dan nama pengguna tidak pernah tampil.
    'show_borrower' => (bool) env('PIKAT_SHOW_BORROWER', true),

    'seed_passwords' => [
        'admin' => env('PIKAT_PASSWORD_ADMIN'),
        'toolman' => env('PIKAT_PASSWORD_TOOLMAN'),
        'kaprog' => env('PIKAT_PASSWORD_KAPROG'),
        'siswa' => env('PIKAT_PASSWORD_SISWA'),
    ],
];
