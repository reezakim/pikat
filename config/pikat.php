<?php

return [
    // Waktu disimpan UTC, ditampilkan di zona ini.
    'display_timezone' => 'Asia/Jakarta',

    // Nama, kelas, dan waktu kembali peminjam di katalog siswa. Foto, NIS, dan nama pengguna tidak pernah tampil.
    'show_borrower' => (bool) env('PIKAT_SHOW_BORROWER', true),

    // Unit yang boleh dipegang satu siswa per kelompok barang, atau per jenis bila tanpa kelompok. Berlaku bila
    // "Maksimal unit per siswa" di Katalog kosong. Kosong (PIKAT_MAKS_UNIT_PER_JENIS=) dianggap tidak diisi.
    'maks_unit_per_jenis' => max(1, (int) (env('PIKAT_MAKS_UNIT_PER_JENIS') ?: 5)),

    // Siswa yang kelengkapan pinjamannya belum kembali atau rusak belum bisa mengajukan lagi (BR-068). Kosong = menyala.
    'tahan_kelengkapan' => in_array(env('PIKAT_TAHAN_KELENGKAPAN'), [null, ''], true)
        || filter_var(env('PIKAT_TAHAN_KELENGKAPAN'), FILTER_VALIDATE_BOOL),

    // Jeda hitung mundur keluar otomatis (detik) di layar Konfirmasi ATM Katalog siswa. 0 = nonaktif.
    'kiosk_auto_logout_detik' => max(0, (int) (in_array(env('PIKAT_KIOSK_AUTO_LOGOUT_DETIK'), [null, ''], true) ? 15 : env('PIKAT_KIOSK_AUTO_LOGOUT_DETIK'))),

    // Aktifkan fitur cetak struk antrean di tampilan Siswa (Konfirmasi ATM, Pinjaman saya, dan rute struk siswa). Bawaan mati.
    'kiosk_struk_aktif' => filter_var(env('PIKAT_KIOSK_STRUK', false), FILTER_VALIDATE_BOOL),

    // Format kertas bawaan struk siswa di Kiosk (a5, a6, thermal58, thermal80). Bawaan a5 (A5 landscape, setengah A4).
    'kiosk_struk_format' => in_array($formatStruk = strtolower(trim((string) env('PIKAT_KIOSK_STRUK_FORMAT', 'a5'))), ['a6', 'a5', 'thermal58', 'thermal80'], true)
        ? $formatStruk
        : 'a5',

    // Otomatis memicu cetak struk 1 kali saat layar Konfirmasi ATM muncul (optimal untuk Chrome --kiosk-printing).
    'kiosk_auto_print' => filter_var(env('PIKAT_KIOSK_AUTO_PRINT', false), FILTER_VALIDATE_BOOL),

    // Polling Livewire (detik) untuk Pinjaman saya, Katalog, Meja Toolman, Ringkasan, dan Tindak lanjut.
    // Paling cepat 5 detik supaya jaringan sekolah tidak dibanjiri permintaan.
    'poll_detik' => max(5, (int) env('PIKAT_POLL_DETIK', 10)),

    // Polling lonceng notifikasi di kedua panel. Lebih jarang karena berjalan di setiap halaman.
    'poll_lonceng_detik' => max(5, (int) env('PIKAT_POLL_LONCENG_DETIK', 30)),

    // Notifikasi real time lewat Reverb (P43). Polling di atas tetap jalan sebagai cadangan. host, port, dan skema adalah
    // alamat WebSocket yang dipakai browser; kosong = mengikuti APP_URL.
    'realtime' => [
        'aktif' => filter_var(env('PIKAT_REALTIME'), FILTER_VALIDATE_BOOL),
        'host' => env('PIKAT_REALTIME_HOST') ?: parse_url((string) env('APP_URL'), PHP_URL_HOST),
        'skema' => $skema = strtolower((string) (env('PIKAT_REALTIME_SKEMA') ?: parse_url((string) env('APP_URL'), PHP_URL_SCHEME))),
        'port' => (int) (env('PIKAT_REALTIME_PORT') ?: ($skema === 'https' ? 443 : 80)),
    ],

    // Notifikasi HP lewat Web Push (P48). Bawaan mati. Kuncinya dibuat sekali oleh bin/siapkan-env push dan tidak boleh diganti:
    // semua HP harus mendaftar ulang.
    'push' => [
        'aktif' => filter_var(env('PIKAT_PUSH'), FILTER_VALIDATE_BOOL),
        'kunci_publik' => env('VAPID_PUBLIC_KEY'),
        'kunci_privat' => env('VAPID_PRIVATE_KEY'),
    ],

    // Survei evaluasi internal (P33). Bawaan menyala hanya di APP_ENV=demo. PIKAT_SURVEI=true menyalakannya di
    // lingkungan lain (aman di production: hanya menyimpan masukan). Saat mati tidak ada rute, menu, atau tombol survei.
    'survei' => [
        // Kosong (PIKAT_SURVEI=) dianggap tidak diisi, jadi tetap mengikuti APP_ENV.
        'aktif' => in_array(env('PIKAT_SURVEI'), [null, ''], true)
            ? env('APP_ENV') === 'demo'
            : filter_var(env('PIKAT_SURVEI'), FILTER_VALIDATE_BOOL),
    ],

    // Pengenalan siswa (P37): sambutan dengan animasi alur, lalu tur petunjuk, satu kali per akun siswa. Kosong atau tidak
    // ada = menyala, supaya server yang .env-nya belum memuat kunci ini tetap mendapatkannya. false = mati total: tanpa
    // rute, menu, markup, aset, atau query tambahan.
    'pengenalan' => in_array(env('PIKAT_PENGENALAN'), [null, ''], true)
        || filter_var(env('PIKAT_PENGENALAN'), FILTER_VALIDATE_BOOL),

    // Disimpan bersama setiap respons survei, supaya masukan bisa dikaitkan dengan versi yang dicoba.
    'versi' => env('PIKAT_VERSI', 'v2'),

    // Rekap KIR dan KIA (menu Aset). Nama dan NIP penanda tangan tidak ditaruh di sini: repo ini publik, jadi keduanya hanya
    // ada di tabel rekap_penanda_tangan.
    'rekap' => [
        'propinsi' => 'JAWA BARAT',
        'kabupaten' => 'BANDUNG',
        'unit' => 'DINAS PENDIDIKAN',
        'satuan_kerja' => 'SMK NEGERI 1 KATAPANG',
        // Sama untuk semua ruangan.
        'kode_lokasi' => '12 10 01 08 01 .. .. 05',
        'kota' => 'Katapang',
        'unit_kerja' => 'TEKNIK KOMPUTER JARINGAN',
        'kode_dokumen' => 'IK - SAR -01/L1',
        // Kelompok tiap kategori aset. Kategori yang tidak disebut masuk kelompok_lain.
        'kelompok' => ['Furniture' => 'Perabot', 'Media Pembelajaran' => 'Media Pembelajaran'],
        'kelompok_lain' => 'Alat',
        'urutan_kelompok' => ['Perabot', 'Alat', 'Media Pembelajaran'],
    ],

    'seed_passwords' => [
        'admin' => env('PIKAT_PASSWORD_ADMIN'),
        'toolman' => env('PIKAT_PASSWORD_TOOLMAN'),
        'kaprog' => env('PIKAT_PASSWORD_KAPROG'),
        'guru' => env('PIKAT_PASSWORD_GURU'),
        'siswa' => env('PIKAT_PASSWORD_SISWA'),
    ],
];
