<?php

/*
 * Panel "Misi demo" dan tur terpandu, untuk siswa, toolman, dan kaprog (App\Filament\Support\MisiDemo). Bawaan menyala
 * hanya di APP_ENV=demo. PIKAT_FITUR_DEMO=true menyalakannya di server demo yang dipasang dengan paket production,
 * false mematikannya. Kosong = mengikuti APP_ENV.
 *
 * Teks dalam [kurung siku] tampil sebagai chip nama antarmuka. Isinya harus sama persis dengan label di layar.
 * Peserta sudah login, jadi tidak ada langkah login. Tombol "Isi survei" membuka survei internal (config pikat.survei).
 *
 * "tur": tur terpandu (App\Filament\Support\TurDemo, resources/js/pikat-tur.js), urutannya mengikuti misi. Tiap langkah:
 * - id: unik per peran, disimpan di localStorage supaya tur berlanjut setelah pindah halaman.
 * - halaman: kunci halaman di TurDemo::halaman(). Bila peserta di halaman lain, tur menunjuk menunya dulu.
 * - sasaran: nilai data-tour yang disorot. Tanpa sasaran, popover tampil di tengah layar.
 * - maju: 'lanjut' (tombol Lanjut), atau menunggu aksi peserta: ['halaman' => kunci], ['muncul' => data-tour],
 *   ['isi' => data-tour, kolom berubah dan tidak kosong], ['aktif' => data-tour, tab terpilih],
 *   ['peristiwa' => event Livewire yang sudah ada, misalnya meja-diperbarui setelah aksi Toolman berhasil].
 * - syarat dan kembali: bila syarat tidak terpenuhi (misalnya jendela ditutup lewat Batal), tur mundur ke langkah "kembali".
 * - kosong: petunjuk bila sasaran tidak ada di layar. Peserta bisa melewati langkah itu.
 * - misi: indeks misi di atas yang ikut tercentang saat langkah ini selesai.
 */
return [
    // null = ikuti APP_ENV (menyala hanya di demo). Dibaca lewat MisiDemo::aktif().
    'aktif' => in_array(env('PIKAT_FITUR_DEMO'), [null, ''], true) ? null : filter_var(env('PIKAT_FITUR_DEMO'), FILTER_VALIDATE_BOOL),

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

    'tur' => [
        'siswa' => [
            ['id' => 'buka-katalog', 'sasaran' => 'nav-katalog', 'judul' => 'Katalog', 'teks' => 'Buka [Katalog]. Semua barang lab yang bisa dipinjam ada di sana.', 'maju' => ['halaman' => 'katalog']],
            ['id' => 'tab-pinjam', 'halaman' => 'katalog', 'sasaran' => 'tab-pinjam', 'judul' => 'Tab Pinjam', 'teks' => 'Tetap di tab [Pinjam]. Barang di tab ini dipinjam, lalu dikembalikan.', 'maju' => 'lanjut'],
            ['id' => 'cari-pinjam', 'halaman' => 'katalog', 'sasaran' => 'cari-barang', 'judul' => 'Cari barang', 'teks' => 'Ketik nama barang di [Cari barang], misalnya Switch.', 'maju' => ['isi' => 'cari-barang'], 'misi' => 0],
            [
                'id' => 'pinjam', 'halaman' => 'katalog', 'sasaran' => 'aksi-pinjam', 'judul' => 'Pinjam',
                'teks' => 'Tekan [Pinjam] pada satu barang.',
                'catatan' => 'Muncul [Belum bisa meminjam]? Minta Toolman menekan [Cabut sanksi].',
                'kosong' => 'Belum ada tombol [Pinjam] di layar. Kosongkan [Cari barang] atau coba nama barang lain.',
                'maju' => ['muncul' => 'aksi-ajukan-pinjaman'],
            ],
            ['id' => 'ajukan-pinjaman', 'halaman' => 'katalog', 'sasaran' => 'aksi-ajukan-pinjaman', 'judul' => 'Ajukan pinjaman', 'teks' => 'Barang masuk keranjang. Tekan [Ajukan pinjaman].', 'maju' => ['muncul' => 'jendela-ajukan'], 'syarat' => ['muncul' => 'aksi-ajukan-pinjaman'], 'kembali' => 'pinjam'],
            ['id' => 'isi-pinjaman', 'halaman' => 'katalog', 'sasaran' => 'jendela-ajukan', 'jendela' => true, 'judul' => 'Isi pengajuan', 'teks' => 'Isi [Tujuan] dan [Waktu kembali], lalu tekan [Ajukan].', 'maju' => ['halaman' => 'pinjaman'], 'syarat' => ['muncul' => 'jendela-ajukan'], 'kembali' => 'ajukan-pinjaman', 'misi' => 1],
            ['id' => 'kembali-katalog', 'sasaran' => 'nav-katalog', 'judul' => 'Katalog', 'teks' => 'Pengajuanmu terkirim. Sekarang coba meminta barang habis pakai: buka [Katalog] lagi.', 'maju' => ['halaman' => 'katalog']],
            ['id' => 'tab-minta', 'halaman' => 'katalog', 'sasaran' => 'tab-minta', 'judul' => 'Tab Minta', 'teks' => 'Pindah ke tab [Minta]. Barang di tab ini habis dipakai dan tidak dikembalikan.', 'maju' => ['aktif' => 'tab-minta']],
            ['id' => 'cari-minta', 'halaman' => 'katalog', 'sasaran' => 'cari-barang', 'judul' => 'Cari barang', 'teks' => 'Ketik Connector RJ45 di [Cari barang].', 'maju' => ['isi' => 'cari-barang'], 'syarat' => ['aktif' => 'tab-minta'], 'kembali' => 'tab-minta'],
            [
                'id' => 'minta', 'halaman' => 'katalog', 'sasaran' => 'aksi-minta', 'judul' => 'Minta',
                'teks' => 'Tekan [Minta] pada Connector RJ45.',
                'kosong' => 'Belum ada tombol [Minta] di layar. Coba kata lain di [Cari barang].',
                'maju' => ['muncul' => 'aksi-ajukan-permintaan'], 'syarat' => ['aktif' => 'tab-minta'], 'kembali' => 'tab-minta',
            ],
            ['id' => 'ajukan-permintaan', 'halaman' => 'katalog', 'sasaran' => 'aksi-ajukan-permintaan', 'judul' => 'Ajukan permintaan', 'teks' => 'Tekan [Ajukan permintaan].', 'maju' => ['muncul' => 'jendela-minta'], 'syarat' => ['muncul' => 'aksi-ajukan-permintaan'], 'kembali' => 'tab-minta'],
            ['id' => 'isi-permintaan', 'halaman' => 'katalog', 'sasaran' => 'jendela-minta', 'jendela' => true, 'judul' => 'Isi permintaan', 'teks' => 'Isi jumlah dan [Tujuan], lalu tekan [Ajukan].', 'maju' => ['halaman' => 'pinjaman'], 'syarat' => ['muncul' => 'jendela-minta'], 'kembali' => 'ajukan-permintaan', 'misi' => 2],
            [
                'id' => 'status', 'halaman' => 'pinjaman', 'sasaran' => 'status-pinjaman', 'judul' => 'Pinjaman saya',
                'teks' => 'Ini [Pinjaman saya]. Pengajuan barumu berstatus [Menunggu persetujuan].',
                'kosong' => 'Belum ada pengajuan di [Pinjaman saya]. Kembali ke [Katalog] dan tekan [Ajukan] dulu.',
                'maju' => 'lanjut', 'misi' => 3,
            ],
            ['id' => 'tunggu-toolman', 'halaman' => 'pinjaman', 'sasaran' => 'status-pinjaman', 'judul' => 'Tunggu Toolman', 'teks' => 'Setelah Toolman memproses, status di sini berganti sendiri menjadi [Disetujui, siap diambil], lalu [Sedang dipinjam].', 'maju' => 'lanjut', 'misi' => 4],
        ],
        'toolman' => [
            ['id' => 'buka-meja', 'sasaran' => 'nav-meja', 'judul' => 'Meja Toolman', 'teks' => 'Buka [Meja Toolman].', 'maju' => ['halaman' => 'meja']],
            ['id' => 'meja', 'halaman' => 'meja', 'judul' => 'Meja Toolman', 'teks' => 'Ini [Meja Toolman]. Semua pekerjaanmu ada di sini, diurutkan dari atas: menyetujui, menyerahkan, menerima kembali, lalu memeriksa.', 'maju' => 'lanjut', 'misi' => 0],
            ['id' => 'sanksi', 'halaman' => 'meja', 'sasaran' => 'antrean-sanksi', 'judul' => 'Siswa kena sanksi', 'teks' => 'Lihat antrean [Siswa kena sanksi]. Bila siswa demo ada di sana, tekan [Cabut sanksi] dan isi [Alasan pencabutan], supaya siswa bisa mengajukan.', 'maju' => 'lanjut', 'misi' => 1],
            [
                'id' => 'tinjau', 'halaman' => 'meja', 'sasaran' => 'aksi-tinjau', 'judul' => 'Tinjau',
                'teks' => 'Di [Menunggu persetujuan], tekan [Tinjau] pada pengajuan siswa.',
                'kosong' => 'Belum ada pengajuan di [Menunggu persetujuan]. Minta siswa menekan [Ajukan] dulu. Antrean diperbarui sendiri.',
                'maju' => ['muncul' => 'jendela-tinjau'],
            ],
            ['id' => 'setujui', 'halaman' => 'meja', 'sasaran' => 'jendela-tinjau', 'jendela' => true, 'judul' => 'Setujui', 'teks' => 'Pilih unit, atau atur jumlah untuk permintaan, lalu tekan [Setujui].', 'maju' => ['peristiwa' => 'meja-diperbarui'], 'syarat' => ['muncul' => 'jendela-tinjau'], 'kembali' => 'tinjau', 'misi' => 2],
            [
                'id' => 'serahkan', 'halaman' => 'meja', 'sasaran' => 'aksi-serahkan', 'judul' => 'Serahkan',
                'teks' => 'Di [Siap diambil], tekan [Serahkan].',
                'kosong' => 'Belum ada barang di [Siap diambil]. Setujui pengajuan siswa dulu.',
                'maju' => ['muncul' => 'jendela-serahkan'],
            ],
            [
                'id' => 'serahkan-pastikan', 'halaman' => 'meja', 'sasaran' => 'jendela-serahkan', 'jendela' => true, 'judul' => 'Serahkan',
                'teks' => 'Tekan [Serahkan] sekali lagi untuk memastikan.',
                'catatan' => 'Permintaan Connector RJ45 langsung selesai setelah diserahkan, karena tidak perlu dikembalikan.',
                'maju' => ['peristiwa' => 'meja-diperbarui'], 'syarat' => ['muncul' => 'jendela-serahkan'], 'kembali' => 'serahkan', 'misi' => 3,
            ],
            [
                'id' => 'terima', 'halaman' => 'meja', 'sasaran' => 'aksi-terima', 'judul' => 'Terima kembali',
                'teks' => 'Di [Sedang dipinjam], tekan [Terima kembali] saat barang dikembalikan.',
                'kosong' => 'Belum ada barang di [Sedang dipinjam]. Serahkan barang pinjaman dulu.',
                'maju' => ['muncul' => 'jendela-terima'],
            ],
            ['id' => 'terima-pastikan', 'halaman' => 'meja', 'sasaran' => 'jendela-terima', 'jendela' => true, 'judul' => 'Terima kembali', 'teks' => 'Biarkan unit yang dikembalikan tetap tercentang, lalu tekan [Terima kembali].', 'maju' => ['peristiwa' => 'meja-diperbarui'], 'syarat' => ['muncul' => 'jendela-terima'], 'kembali' => 'terima', 'misi' => 4],
            [
                'id' => 'periksa', 'halaman' => 'meja', 'sasaran' => 'aksi-periksa', 'judul' => 'Periksa',
                'teks' => 'Di [Menunggu pemeriksaan], tekan [Periksa].',
                'kosong' => 'Belum ada barang di [Menunggu pemeriksaan]. Terima kembali barang pinjaman dulu.',
                'maju' => ['muncul' => 'jendela-periksa'],
            ],
            [
                'id' => 'periksa-isi', 'halaman' => 'meja', 'sasaran' => 'jendela-periksa', 'jendela' => true, 'judul' => 'Selesai periksa',
                'teks' => 'Pilih [Hasil pemeriksaan], lalu tekan [Selesai periksa].',
                'catatan' => 'Pilih [Rusak, perlu tindak lanjut], lalu tekan [Teruskan ke Kaprog] di antrean [Rusak, belum diteruskan], supaya Kaprog punya kasus.',
                'maju' => ['peristiwa' => 'meja-diperbarui'], 'syarat' => ['muncul' => 'jendela-periksa'], 'kembali' => 'periksa', 'misi' => 5,
            ],
        ],
        'kaprog' => [
            ['id' => 'buka-ringkasan', 'sasaran' => 'nav-ringkasan', 'judul' => 'Ringkasan', 'teks' => 'Buka [Ringkasan].', 'maju' => ['halaman' => 'ringkasan']],
            ['id' => 'angka', 'halaman' => 'ringkasan', 'sasaran' => 'ringkasan-angka', 'gabung' => true, 'judul' => 'Ringkasan', 'teks' => 'Baca empat angka: [Aset tersedia], [Sedang dipinjam], [Menunggu pemeriksaan], dan [Perlu tindak lanjut].', 'maju' => 'lanjut', 'misi' => 0],
            ['id' => 'buka-tindak-lanjut', 'sasaran' => 'nav-tindak-lanjut', 'judul' => 'Tindak lanjut', 'teks' => 'Buka [Tindak lanjut] di menu [Operasional].', 'maju' => ['halaman' => 'tindak-lanjut'], 'misi' => 1],
            [
                'id' => 'lihat', 'halaman' => 'tindak-lanjut', 'sasaran' => 'aksi-lihat', 'judul' => 'Lihat kasus',
                'teks' => 'Pilih kasus berstatus [Menunggu Kaprog], lalu tekan [Lihat].',
                'kosong' => 'Belum ada kasus berstatus [Menunggu Kaprog]. Minta Toolman menekan [Teruskan ke Kaprog] dulu. Daftar diperbarui sendiri.',
                'maju' => ['halaman' => 'tindak-lanjut-lihat'],
            ],
            ['id' => 'baca-kasus', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'kasus-ringkasan', 'judul' => 'Isi kasus', 'teks' => 'Baca [Catatan Toolman] dan [Riwayat].', 'maju' => 'lanjut', 'kembali' => 'lihat', 'misi' => 2],
            [
                'id' => 'kirim-pesan', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'aksi-kirim-pesan', 'judul' => 'Kirim pesan',
                'teks' => 'Tekan [Kirim pesan].',
                'kosong' => 'Kasus ini sudah tidak menunggu Kaprog. Kembali ke [Tindak lanjut] dan pilih kasus berstatus [Menunggu Kaprog].',
                'maju' => ['muncul' => 'jendela-kirim-pesan'], 'kembali' => 'lihat',
            ],
            [
                'id' => 'tulis-pesan', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'jendela-kirim-pesan', 'jendela' => true, 'judul' => 'Kirim pesan',
                'teks' => 'Tulis pesan untuk siswa, lalu tekan [Kirim]. Siswa membacanya di menu [Pesan].',
                'catatan' => '[Tutup tanpa perbaikan] mengakhiri kasus. Pakai hanya untuk kasus buatan kelompokmu, supaya teman berikutnya masih punya kasus contoh.',
                'maju' => ['peristiwa' => 'meja-diperbarui'], 'syarat' => ['muncul' => 'jendela-kirim-pesan'], 'kembali' => 'kirim-pesan', 'misi' => 3,
            ],
        ],
    ],
];
