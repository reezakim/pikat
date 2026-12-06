<?php

/*
 * Istilah waktu pengembalian di antarmuka siswa dan petugas.
 * "Tenggat" tidak dipakai lagi di layar: selalu "Waktu kembali", dan lewat waktunya disebut "Terlambat".
 * Nama kolom, variabel, dan kelas di kode tetap memakai istilah lama.
 */
return [
    // Label
    'waktu_kembali' => 'Waktu kembali',
    'waktu_kembali_diminta' => 'Waktu kembali yang diminta',
    'waktu_kembali_disetujui' => 'Waktu kembali yang disetujui',
    'waktu_kembali_sebelumnya' => 'Waktu kembali sebelumnya',
    'waktu_kembali_baru' => 'Waktu kembali baru',
    'terlambat' => 'Terlambat',

    // Baris ringkas di antrean dan profil
    'baris_tanpa_waktu_kembali' => 'Diminta :waktu, tanpa waktu kembali',
    'baris_terlambat' => 'Terlambat, waktu kembali :waktu',
    'baris_waktu_kembali' => 'Waktu kembali: :waktu',
    'baris_diterima' => 'Diterima: :diterima, waktu kembali: :waktu',
    'baris_waktu_kembali_sekarang' => 'Waktu kembali sekarang: :waktu. Diminta: :diminta',
    'baris_profil_terlambat' => 'Waktu kembali :waktu, diterima :diterima',

    // Bantuan dan keadaan kosong
    'saran_dipinjam' => 'Barang yang sudah diserahkan muncul di sini, waktu kembali terdekat di atas.',
    'saran_tambah_waktu' => 'Permintaan tambah waktu dari siswa muncul di sini.',
    'bantuan_disetujui' => 'Awalnya sama dengan waktu kembali yang diminta siswa.',
    'bantuan_tambah_waktu_siswa' => 'Toolman yang memutuskan. Selama belum disetujui, waktu kembali lama tetap berlaku.',
    'bantuan_tolak_tambah_waktu' => 'Siswa akan membaca alasan ini. Waktu kembalinya tetap.',
    'perhatian_terlambat' => 'Terlambat. Segera kembalikan ke Toolman.',

    // Notifikasi dan deskripsi modal
    'tambah_waktu_disetujui' => 'Waktu kembali transaksi sudah berubah.',
    'tambah_waktu_ditolak' => 'Waktu kembali transaksi tidak berubah.',
    'modal_tambah_waktu' => 'Waktu kembali sekarang :waktu, diminta :diminta. Alasan: :alasan',

    // Pesan galat
    'galat_setelah_sekarang' => 'Waktu kembali harus setelah waktu sekarang.',
    'galat_disetujui_setelah_sekarang' => 'Waktu kembali yang disetujui harus setelah waktu sekarang.',
    'galat_baru_setelah_sekarang' => 'Waktu kembali baru harus setelah waktu sekarang.',
    'galat_baru_setelah_lama' => 'Waktu kembali baru harus setelah waktu kembali sekarang, :waktu.',
    'galat_minta_tanpa_waktu_kembali' => 'Permintaan barang habis pakai diproses tanpa unit dan waktu kembali.',
    'galat_tambah_waktu_terlambat' => 'Sudah terlambat, jadi tambah waktu tidak bisa diajukan lagi.',
    'galat_tambah_waktu_ditolak' => 'Permintaan tambah waktu sebelumnya ditolak, jadi waktu kembali tetap.',
    'blokir_terlambat' => 'Kembalikan :barang dulu, sudah terlambat.',
];
