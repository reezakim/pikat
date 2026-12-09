<?php

/*
 * Panel "Misi demo": hanya tampil bila APP_ENV=demo, untuk siswa, toolman, dan kaprog (App\Filament\Support\MisiDemo).
 *
 * Teks dalam [kurung siku] tampil sebagai chip nama antarmuka. Isinya harus sama persis dengan label di layar.
 * Peserta sudah login, jadi tidak ada langkah login.
 */
return [
    // Formulir survei, dibuka di tab baru dengan sumber, peran, dan jumlah misi yang selesai.
    'survey_url' => env('PIKAT_DEMO_SURVEY_URL', 'https://tally.so/r/vXyqL8'),

    'misi' => [
        'siswa' => [
            'judul' => 'Misi Siswa',
            'langkah' => [
                ['teks' => 'Buka [Katalog], tetap di tab [Pinjam], lalu ketik nama barang di [Cari barang], misalnya Switch.'],
                [
                    'teks' => 'Tekan [Pinjam] pada satu barang, lalu [Ajukan pinjaman]. Isi [Tujuan] dan [Waktu kembali], lalu tekan [Ajukan].',
                    'catatan' => 'Muncul [Belum bisa meminjam]? Data contoh membuat siswa demo kena sanksi. Minta Toolman menekan [Cabut sanksi].',
                ],
                ['teks' => 'Pindah ke tab [Minta], cari Connector RJ45, tekan [Minta], lalu [Ajukan permintaan]. Isi jumlah dan [Tujuan], lalu tekan [Ajukan].'],
                ['teks' => 'Buka [Pinjaman saya]. Pengajuan barumu berstatus [Menunggu persetujuan].'],
                ['teks' => 'Setelah Toolman memproses, muat ulang [Pinjaman saya]. Statusnya berganti menjadi [Disetujui, siap diambil], lalu [Sedang dipinjam].'],
            ],
        ],
        'toolman' => [
            'judul' => 'Misi Toolman',
            'langkah' => [
                ['teks' => 'Buka [Meja Toolman].'],
                ['teks' => 'Lihat antrean [Siswa kena sanksi]. Bila siswa demo ada di sana, tekan [Cabut sanksi] dan isi [Alasan pencabutan], supaya siswa bisa mengajukan.'],
                ['teks' => 'Di [Menunggu persetujuan], tekan [Tinjau] pada pengajuan siswa. Pilih unit, atau atur jumlah untuk permintaan, lalu tekan [Setujui].'],
                [
                    'teks' => 'Di [Siap diambil], tekan [Serahkan], lalu [Serahkan] sekali lagi untuk memastikan.',
                    'catatan' => 'Permintaan Connector RJ45 langsung selesai setelah diserahkan, karena tidak perlu dikembalikan.',
                ],
                ['teks' => 'Di [Sedang dipinjam], tekan [Terima kembali] saat barang dikembalikan.'],
                [
                    'teks' => 'Di [Menunggu pemeriksaan], tekan [Periksa], pilih [Hasil pemeriksaan], lalu tekan [Selesai periksa].',
                    'catatan' => 'Pilih [Rusak, perlu tindak lanjut], lalu tekan [Teruskan ke Kaprog] di antrean [Rusak, belum diteruskan], supaya Kaprog punya kasus.',
                ],
            ],
        ],
        'kaprog' => [
            'judul' => 'Misi Kaprog',
            'langkah' => [
                ['teks' => 'Buka [Ringkasan], lalu baca empat angka: [Aset tersedia], [Sedang dipinjam], [Menunggu pemeriksaan], dan [Perlu tindak lanjut].'],
                ['teks' => 'Buka [Tindak lanjut] di menu [Operasional].'],
                ['teks' => 'Pilih kasus berstatus [Menunggu Kaprog], tekan [Lihat], lalu baca [Catatan Toolman] dan [Riwayat].'],
                [
                    'teks' => 'Tekan [Kirim pesan], tulis pesan untuk siswa, lalu tekan [Kirim]. Siswa membacanya di menu [Pesan].',
                    'catatan' => '[Tutup tanpa perbaikan] mengakhiri kasus. Pakai hanya untuk kasus buatan kelompokmu, supaya teman berikutnya masih punya kasus contoh.',
                ],
            ],
        ],
    ],
];
