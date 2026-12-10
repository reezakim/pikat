<?php

return [
    // Waktu disimpan UTC, ditampilkan di zona ini.
    'display_timezone' => 'Asia/Jakarta',

    // Nama, kelas, dan waktu kembali peminjam di katalog siswa. Foto, NIS, dan nama pengguna tidak pernah tampil.
    'show_borrower' => (bool) env('PIKAT_SHOW_BORROWER', true),

    // Polling Livewire (detik) untuk Pinjaman saya, Katalog, Meja Toolman, Ringkasan, dan Tindak lanjut.
    // Paling cepat 5 detik supaya jaringan sekolah tidak dibanjiri permintaan.
    'poll_detik' => max(5, (int) env('PIKAT_POLL_DETIK', 10)),

    // Polling lonceng notifikasi di kedua panel. Lebih jarang karena berjalan di setiap halaman.
    'poll_lonceng_detik' => max(5, (int) env('PIKAT_POLL_LONCENG_DETIK', 30)),

    'seed_passwords' => [
        'admin' => env('PIKAT_PASSWORD_ADMIN'),
        'toolman' => env('PIKAT_PASSWORD_TOOLMAN'),
        'kaprog' => env('PIKAT_PASSWORD_KAPROG'),
        'siswa' => env('PIKAT_PASSWORD_SISWA'),
    ],
];
