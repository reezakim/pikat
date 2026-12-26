<?php

/*
 * Panel "Misi demo" dan tur terpandu, untuk siswa, toolman, dan kaprog (App\Filament\Support\MisiDemo). Bawaan menyala
 * hanya di APP_ENV=demo. PIKAT_FITUR_DEMO=true menyalakannya di server demo yang dipasang dengan paket production,
 * false mematikannya. Kosong = mengikuti APP_ENV.
 *
 * Teks dalam [kurung siku] tampil sebagai chip nama antarmuka. Isinya harus sama persis dengan label di layar.
 * Peserta sudah login, jadi tidak ada langkah login. Tombol "Isi survei" membuka survei internal (config pikat.survei).
 *
 * "tur": satu cerita lewat tiga peran di ruang demo (App\Services\TurRuang, App\Filament\Support\TurDemo,
 * resources/js/pikat-tur.js). Hanya untuk akun ruang demo (P35). Tiap bab:
 * - butuh: fakta yang harus sudah terjadi, alasannya, dan bab tempat mengerjakannya.
 * - buntu: daftar fakta yang membuat bab ini tidak bisa dijalankan lagi tanpa mengulang tur.
 * Tiap langkah:
 * - id: unik di seluruh tur, disimpan di demo_rooms.tur_langkah.
 * - halaman: kunci halaman di TurDemo::halaman(). Bila pengunjung di halaman lain, tur menunjuk menunya dulu.
 * - sasaran: nilai data-tour yang disorot. Di antrean, penanda hanya ada pada pengajuan milik tur ruang ini.
 * - maju: 'lanjut' (tombol Lanjut), atau menunggu aksi: ['halaman' => kunci], ['muncul' => data-tour],
 *   ['isi' => data-tour, kolom berubah dan tidak kosong], ['aktif' => data-tour, tab terpilih],
 *   ['fakta' => fakta transaksi dari TurRuang::fakta()].
 * - lewat: langkah dilewati bila salah satu fakta ini sudah terjadi (misalnya tur dilanjutkan belakangan).
 * - syarat dan kembali: bila syarat tidak terpenuhi (misalnya jendela ditutup lewat Batal), tur mundur ke langkah "kembali".
 * - kosong: petunjuk bila sasaran tidak ada di layar.
 * - habis: pengganti teks dan kosong bila tidak ada satu pun barang yang bisa dipinjam.
 * - misi: indeks misi peran itu yang ikut tercentang saat langkah ini selesai.
 */
return [
    // null = ikuti APP_ENV (menyala hanya di demo). Dibaca lewat MisiDemo::aktif().
    'aktif' => in_array(env('PIKAT_FITUR_DEMO'), [null, ''], true) ? null : filter_var(env('PIKAT_FITUR_DEMO'), FILTER_VALIDATE_BOOL),

    /*
     * Ruang demo sekali pakai (App\Services\RuangDemo, P35), tombol "Mulai demo" di halaman login.
     * - batas_per_jam: ruang baru per alamat IP per jam. Satu sekolah bisa keluar lewat satu IP (NAT).
     * - batas_aktif: ruang aktif sekaligus.
     * - masa_jam: ruang yang tidak dipakai selama ini dihapus pikat:bersihkan-demo.
     */
    'ruang' => [
        'batas_per_jam' => (int) (env('PIKAT_DEMO_RUANG_PER_JAM') ?: 20),
        'batas_aktif' => (int) (env('PIKAT_DEMO_RUANG_AKTIF') ?: 200),
        'masa_jam' => 2,
    ],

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
                ['teks' => 'Buka [Pinjaman saya]. Di pengajuan barumu tertulis [Tunggu persetujuan Toolman].'],
                ['teks' => 'Setelah Toolman memproses, muat ulang [Pinjaman saya]. Tulisannya berganti menjadi [Ambil barangnya di Toolman], lalu kapan barangnya harus kembali.'],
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

    /*
     * Satu cerita, enam bab lalu penutup. Pengunjung mengikuti pengajuan yang sama dari sisi Siswa, Toolman, dan Kaprog.
     * "kartu" tampil saat bab ini dimulai dari peran lain. "{barang}" diganti barang yang sedang tersedia.
     */
    'tur' => [
        [
            'id' => 'ajukan', 'peran' => 'siswa', 'judul' => 'Siswa mengajukan',
            'kartu' => ['judul' => 'Ceritanya dimulai dari sisi Siswa', 'teks' => 'Siswa mencari barang lalu mengajukan. Setelah itu kamu memproses pengajuan yang sama sebagai Toolman dan Kaprog.'],
            'langkah' => [
                ['id' => 'buka-katalog', 'sasaran' => 'nav-katalog', 'judul' => 'Katalog', 'teks' => 'Buka [Katalog]. Semua barang lab yang bisa dipinjam ada di sana.', 'maju' => ['halaman' => 'katalog'], 'lewat' => ['diajukan']],
                ['id' => 'cari-pinjam', 'halaman' => 'katalog', 'sasaran' => 'cari-barang', 'judul' => 'Cari barang', 'teks' => 'Di tab [Pinjam], ketik nama barang di [Cari barang], misalnya {barang}.', 'maju' => ['isi' => 'cari-barang'], 'lewat' => ['diajukan'], 'misi' => 0, 'habis' => 'Semua barang contoh sedang dipakai pengunjung lain. Barangnya kembali tersedia setelah ruang demo mereka dibersihkan, paling lama sekitar dua jam. Coba lagi nanti, atau lihat bab lain lewat Lewati bab ini.'],
                [
                    'id' => 'pinjam', 'halaman' => 'katalog', 'sasaran' => 'aksi-pinjam', 'judul' => 'Pinjam',
                    'teks' => 'Tekan [Pinjam] pada satu barang.',
                    'kosong' => 'Belum ada tombol [Pinjam] di layar. Kosongkan [Cari barang] atau coba nama barang lain.',
                    'habis' => 'Semua barang contoh sedang dipakai pengunjung lain. Barangnya kembali tersedia setelah ruang demo mereka dibersihkan, paling lama sekitar dua jam. Coba lagi nanti, atau lihat bab lain lewat Lewati bab ini.',
                    'maju' => ['muncul' => 'aksi-ajukan-pinjaman'], 'lewat' => ['diajukan'],
                ],
                ['id' => 'ajukan-pinjaman', 'halaman' => 'katalog', 'sasaran' => 'aksi-ajukan-pinjaman', 'judul' => 'Ajukan pinjaman', 'teks' => 'Barang masuk keranjang. Tekan [Ajukan pinjaman].', 'maju' => ['muncul' => 'jendela-ajukan'], 'lewat' => ['diajukan'], 'syarat' => ['muncul' => 'aksi-ajukan-pinjaman'], 'kembali' => 'pinjam'],
                ['id' => 'isi-pinjaman', 'halaman' => 'katalog', 'sasaran' => 'jendela-ajukan', 'jendela' => true, 'judul' => 'Isi pengajuan', 'teks' => 'Isi [Tujuan] dan [Waktu kembali], lalu tekan [Ajukan].', 'maju' => ['fakta' => 'diajukan'], 'syarat' => ['muncul' => 'jendela-ajukan'], 'kembali' => 'ajukan-pinjaman', 'misi' => 1],
                ['id' => 'kembali-katalog', 'sasaran' => 'nav-katalog', 'judul' => 'Katalog', 'teks' => 'Pengajuanmu terkirim. Sekarang coba meminta barang habis pakai: buka [Katalog] lagi.', 'maju' => ['halaman' => 'katalog'], 'lewat' => ['permintaan-diajukan']],
                ['id' => 'tab-minta', 'halaman' => 'katalog', 'sasaran' => 'tab-minta', 'judul' => 'Tab Minta', 'teks' => 'Pindah ke tab [Minta]. Barang di tab ini habis dipakai dan tidak dikembalikan.', 'maju' => ['aktif' => 'tab-minta'], 'lewat' => ['permintaan-diajukan']],
                ['id' => 'cari-minta', 'halaman' => 'katalog', 'sasaran' => 'cari-barang', 'judul' => 'Cari barang', 'teks' => 'Ketik Connector RJ45 di [Cari barang].', 'maju' => ['isi' => 'cari-barang'], 'lewat' => ['permintaan-diajukan'], 'syarat' => ['aktif' => 'tab-minta'], 'kembali' => 'tab-minta'],
                [
                    'id' => 'minta', 'halaman' => 'katalog', 'sasaran' => 'aksi-minta', 'judul' => 'Minta',
                    'teks' => 'Tekan [Minta] pada Connector RJ45.',
                    'kosong' => 'Belum ada tombol [Minta] di layar. Coba kata lain di [Cari barang].',
                    'maju' => ['muncul' => 'aksi-ajukan-permintaan'], 'lewat' => ['permintaan-diajukan'], 'syarat' => ['aktif' => 'tab-minta'], 'kembali' => 'tab-minta',
                ],
                ['id' => 'ajukan-permintaan', 'halaman' => 'katalog', 'sasaran' => 'aksi-ajukan-permintaan', 'judul' => 'Ajukan permintaan', 'teks' => 'Tekan [Ajukan permintaan].', 'maju' => ['muncul' => 'jendela-minta'], 'lewat' => ['permintaan-diajukan'], 'syarat' => ['muncul' => 'aksi-ajukan-permintaan'], 'kembali' => 'tab-minta'],
                ['id' => 'isi-permintaan', 'halaman' => 'katalog', 'sasaran' => 'jendela-minta', 'jendela' => true, 'judul' => 'Isi permintaan', 'teks' => 'Isi jumlah dan [Tujuan], lalu tekan [Ajukan].', 'maju' => ['fakta' => 'permintaan-diajukan'], 'syarat' => ['muncul' => 'jendela-minta'], 'kembali' => 'ajukan-permintaan', 'misi' => 2],
                [
                    'id' => 'status-menunggu', 'halaman' => 'pinjaman', 'sasaran' => 'status-pinjaman', 'judul' => 'Pinjaman saya',
                    'teks' => 'Ini [Pinjaman saya]. Di pinjaman yang tadi kamu ajukan tertulis [Tunggu persetujuan Toolman].',
                    'kosong' => 'Pinjaman yang tadi kamu ajukan tidak ada di halaman ini.',
                    'maju' => 'lanjut', 'misi' => 3,
                ],
            ],
        ],
        [
            'id' => 'setujui', 'peran' => 'toolman', 'judul' => 'Toolman menyetujui dan menyerahkan',
            'kartu' => ['judul' => 'Sekarang lihat dari sisi Toolman', 'teks' => 'Pengajuanmu sudah sampai di meja Toolman. Pindah peran untuk menyetujui dan menyerahkannya.'],
            'butuh' => ['fakta' => 'diajukan', 'teks' => 'Bab ini memproses pinjaman dari bab Siswa, dan pinjamannya belum diajukan.', 'kembali' => 'ajukan'],
            'buntu' => [
                ['fakta' => 'ditolak', 'teks' => 'Pinjaman di cerita ini ditolak, jadi tidak bisa diserahkan. Ulangi tur untuk mencoba lagi dengan pengajuan baru.'],
                ['fakta' => 'kehabisan', 'teks' => 'Semua unit barang ini baru saja dipakai pengunjung lain, jadi pengajuannya belum bisa disetujui. Ulangi tur dengan barang lain.'],
            ],
            'langkah' => [
                ['id' => 'lonceng', 'sasaran' => 'lonceng', 'judul' => 'Lonceng', 'teks' => 'Kamu sekarang Toolman. Lonceng ini sudah berisi pengajuan yang tadi kamu kirim sebagai siswa.', 'maju' => 'lanjut'],
                ['id' => 'buka-meja', 'sasaran' => 'nav-meja', 'judul' => 'Meja Toolman', 'teks' => 'Buka [Meja Toolman].', 'maju' => ['halaman' => 'meja'], 'lewat' => ['diserahkan'], 'misi' => 0],
                [
                    'id' => 'tinjau', 'halaman' => 'meja', 'sasaran' => 'aksi-tinjau', 'judul' => 'Tinjau',
                    'teks' => 'Di [Menunggu persetujuan], tekan [Tinjau] pada pinjaman yang tadi kamu ajukan.',
                    'kosong' => 'Pinjaman yang tadi kamu ajukan belum tampil di [Menunggu persetujuan]. Kosongkan kolom pencarian bila terisi.',
                    'maju' => ['muncul' => 'jendela-tinjau'], 'lewat' => ['disetujui'],
                ],
                ['id' => 'setujui', 'halaman' => 'meja', 'sasaran' => 'jendela-tinjau', 'jendela' => true, 'judul' => 'Setujui', 'teks' => 'Pilih unit, lalu tekan [Setujui].', 'maju' => ['fakta' => 'disetujui'], 'syarat' => ['muncul' => 'jendela-tinjau'], 'kembali' => 'tinjau', 'misi' => 2],
                [
                    'id' => 'serahkan', 'halaman' => 'meja', 'sasaran' => 'aksi-serahkan', 'judul' => 'Serahkan',
                    'teks' => 'Di [Siap diambil], tekan [Serahkan].',
                    'kosong' => 'Pinjaman ini belum tampil di [Siap diambil]. Kosongkan kolom pencarian bila terisi.',
                    'maju' => ['muncul' => 'jendela-serahkan'], 'lewat' => ['diserahkan'],
                ],
                ['id' => 'serahkan-pastikan', 'halaman' => 'meja', 'sasaran' => 'jendela-serahkan', 'jendela' => true, 'judul' => 'Serahkan', 'teks' => 'Tekan [Serahkan] sekali lagi untuk memastikan.', 'maju' => ['fakta' => 'diserahkan'], 'syarat' => ['muncul' => 'jendela-serahkan'], 'kembali' => 'serahkan', 'misi' => 3],
            ],
        ],
        [
            'id' => 'dipinjam', 'peran' => 'siswa', 'judul' => 'Siswa melihat statusnya berubah',
            'kartu' => ['judul' => 'Kembali ke sisi Siswa', 'teks' => 'Barangnya sudah diserahkan. Lihat apa yang berubah di layar siswa.'],
            'butuh' => ['fakta' => 'diserahkan', 'teks' => 'Bab ini menunjukkan pinjaman yang sudah diserahkan, dan pinjamannya belum diserahkan Toolman.', 'kembali' => 'setujui'],
            'langkah' => [
                ['id' => 'buka-pinjaman', 'sasaran' => 'nav-pinjaman', 'judul' => 'Pinjaman saya', 'teks' => 'Buka [Pinjaman saya].', 'maju' => ['halaman' => 'pinjaman']],
                [
                    'id' => 'status-dipinjam', 'halaman' => 'pinjaman', 'sasaran' => 'status-pinjaman', 'judul' => 'Status berubah sendiri',
                    'teks' => 'Sekarang tertulis kapan barangnya harus kembali. Siswa yang sedang membuka halaman ini melihatnya berganti sendiri, tanpa memuat ulang.',
                    'kosong' => 'Pinjaman di cerita ini tidak ada di halaman ini.',
                    'maju' => 'lanjut', 'misi' => 4,
                ],
            ],
        ],
        [
            'id' => 'periksa', 'peran' => 'toolman', 'judul' => 'Toolman menerima dan memeriksa',
            'kartu' => ['judul' => 'Barangnya dikembalikan', 'teks' => 'Siswa membawa barangnya kembali ke lab. Pindah ke Toolman untuk menerima dan memeriksanya.'],
            'butuh' => ['fakta' => 'diserahkan', 'teks' => 'Bab ini menerima barang yang sedang dipinjam, dan pinjamannya belum diserahkan Toolman.', 'kembali' => 'setujui'],
            'langkah' => [
                [
                    'id' => 'terima', 'halaman' => 'meja', 'sasaran' => 'aksi-terima', 'judul' => 'Terima kembali',
                    'teks' => 'Di [Sedang dipinjam], tekan [Terima kembali].',
                    'kosong' => 'Pinjaman ini belum tampil di [Sedang dipinjam]. Kosongkan kolom pencarian bila terisi.',
                    'maju' => ['muncul' => 'jendela-terima'], 'lewat' => ['diterima'],
                ],
                ['id' => 'terima-pastikan', 'halaman' => 'meja', 'sasaran' => 'jendela-terima', 'jendela' => true, 'judul' => 'Terima kembali', 'teks' => 'Biarkan unitnya tetap tercentang, lalu tekan [Terima kembali].', 'maju' => ['fakta' => 'diterima'], 'syarat' => ['muncul' => 'jendela-terima'], 'kembali' => 'terima', 'misi' => 4],
                [
                    'id' => 'periksa', 'halaman' => 'meja', 'sasaran' => 'aksi-periksa', 'judul' => 'Periksa',
                    'teks' => 'Barang yang diterima belum langsung tersedia. Di [Menunggu pemeriksaan], tekan [Periksa].',
                    'kosong' => 'Barang ini belum tampil di [Menunggu pemeriksaan]. Kosongkan kolom pencarian bila terisi.',
                    'maju' => ['muncul' => 'jendela-periksa'], 'lewat' => ['diperiksa'],
                ],
                [
                    'id' => 'periksa-isi', 'halaman' => 'meja', 'sasaran' => 'jendela-periksa', 'jendela' => true, 'judul' => 'Selesai periksa',
                    'teks' => 'Bila unitnya lebih dari satu, pilih dulu unitnya. Di [Hasil pemeriksaan], pilih [Rusak, perlu tindak lanjut]. Isi [Catatan kerusakan], lalu tekan [Selesai periksa].',
                    'maju' => ['fakta' => 'diperiksa'], 'syarat' => ['muncul' => 'jendela-periksa'], 'kembali' => 'periksa', 'misi' => 5,
                ],
                [
                    'id' => 'teruskan', 'halaman' => 'meja', 'sasaran' => 'aksi-teruskan', 'judul' => 'Teruskan ke Kaprog',
                    'teks' => 'Di [Rusak, belum diteruskan], tekan [Teruskan ke Kaprog].',
                    'kosong' => 'Barang ini belum tampil di [Rusak, belum diteruskan]. Kosongkan kolom pencarian bila terisi.',
                    'maju' => ['muncul' => 'jendela-teruskan'], 'lewat' => ['diteruskan', 'lolos'],
                ],
                ['id' => 'teruskan-pastikan', 'halaman' => 'meja', 'sasaran' => 'jendela-teruskan', 'jendela' => true, 'judul' => 'Teruskan ke Kaprog', 'teks' => 'Catatan tambahan boleh kosong. Tekan [Teruskan].', 'maju' => ['fakta' => 'diteruskan'], 'lewat' => ['lolos'], 'syarat' => ['muncul' => 'jendela-teruskan'], 'kembali' => 'teruskan'],
            ],
        ],
        [
            'id' => 'tindak-lanjut', 'peran' => 'kaprog', 'judul' => 'Kaprog menindaklanjuti',
            'kartu' => ['judul' => 'Sekarang lihat dari sisi Kaprog', 'teks' => 'Laporan kerusakannya sudah sampai ke Kaprog. Pindah peran untuk menindaklanjutinya.'],
            'butuh' => ['fakta' => 'diteruskan', 'teks' => 'Bab ini membuka kasus kerusakan, dan kasusnya belum diteruskan Toolman.', 'kembali' => 'periksa'],
            'buntu' => [['fakta' => 'lolos', 'teks' => 'Barangnya lolos pemeriksaan, jadi tidak ada kasus untuk Kaprog. Ulangi tur dan pilih [Rusak, perlu tindak lanjut] untuk melihat bab ini.']],
            'langkah' => [
                ['id' => 'buka-ringkasan', 'sasaran' => 'nav-ringkasan', 'judul' => 'Ringkasan', 'teks' => 'Buka [Ringkasan].', 'maju' => ['halaman' => 'ringkasan'], 'lewat' => ['pesan-dikirim']],
                ['id' => 'angka', 'halaman' => 'ringkasan', 'sasaran' => 'ringkasan-angka', 'gabung' => true, 'judul' => 'Ringkasan', 'teks' => 'Baca empat angka: [Aset tersedia], [Sedang dipinjam], [Menunggu pemeriksaan], dan [Perlu tindak lanjut].', 'maju' => 'lanjut', 'misi' => 0],
                ['id' => 'buka-tindak-lanjut', 'sasaran' => 'nav-tindak-lanjut', 'judul' => 'Tindak lanjut', 'teks' => 'Buka [Tindak lanjut] di menu [Operasional].', 'maju' => ['halaman' => 'tindak-lanjut'], 'lewat' => ['pesan-dikirim'], 'misi' => 1],
                [
                    'id' => 'lihat', 'halaman' => 'tindak-lanjut', 'sasaran' => 'aksi-lihat', 'judul' => 'Lihat kasus',
                    'teks' => 'Ini kasus dari barang yang tadi kamu periksa. Tekan [Lihat].',
                    'kosong' => 'Kasus dari cerita ini tidak ada di layar. Kosongkan pencarian atau saringan bila terisi.',
                    'maju' => ['muncul' => 'kasus-ringkasan'], 'lewat' => ['pesan-dikirim'],
                ],
                ['id' => 'baca-kasus', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'kasus-ringkasan', 'judul' => 'Isi kasus', 'teks' => 'Baca [Catatan Toolman] dan [Riwayat].', 'maju' => 'lanjut', 'lewat' => ['pesan-dikirim'], 'syarat' => ['muncul' => 'kasus-ringkasan'], 'kembali' => 'lihat', 'misi' => 2],
                [
                    'id' => 'kirim-pesan', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'aksi-kirim-pesan', 'judul' => 'Kirim pesan',
                    'teks' => 'Tekan [Kirim pesan].',
                    'kosong' => 'Kasus ini sudah tidak menunggu Kaprog, jadi tidak bisa dikirimi pesan.',
                    'maju' => ['muncul' => 'jendela-kirim-pesan'], 'lewat' => ['pesan-dikirim'], 'syarat' => ['muncul' => 'kasus-ringkasan'], 'kembali' => 'lihat',
                ],
                ['id' => 'tulis-pesan', 'halaman' => 'tindak-lanjut-lihat', 'sasaran' => 'jendela-kirim-pesan', 'jendela' => true, 'judul' => 'Kirim pesan', 'teks' => 'Tulis pesan untuk siswa, lalu tekan [Kirim].', 'maju' => ['fakta' => 'pesan-dikirim'], 'syarat' => ['muncul' => 'jendela-kirim-pesan'], 'kembali' => 'kirim-pesan', 'misi' => 3],
            ],
        ],
        [
            'id' => 'pesan', 'peran' => 'siswa', 'judul' => 'Siswa membaca pesan Kaprog',
            'kartu' => ['judul' => 'Terakhir, kembali ke sisi Siswa', 'teks' => 'Kaprog baru saja mengirim pesan. Baca dari sisi siswa.'],
            'butuh' => ['fakta' => 'pesan-dikirim', 'teks' => 'Bab ini membaca pesan Kaprog, dan pesannya belum dikirim.', 'kembali' => 'tindak-lanjut'],
            'buntu' => [['fakta' => 'lolos', 'teks' => 'Barangnya lolos pemeriksaan, jadi Kaprog tidak mengirim pesan.']],
            'langkah' => [
                ['id' => 'buka-pesan', 'sasaran' => 'nav-pesan', 'judul' => 'Pesan', 'teks' => 'Buka [Pesan].', 'maju' => ['halaman' => 'pesan'], 'lewat' => ['pesan-dibaca']],
                [
                    'id' => 'baca-pesan', 'halaman' => 'pesan', 'sasaran' => 'pesan-kaprog', 'judul' => 'Pesan dari Kaprog',
                    'teks' => 'Ini pesan yang tadi kamu tulis sebagai Kaprog. Baca, lalu tekan [Tandai sudah dibaca].',
                    'kosong' => 'Pesan dari cerita ini tidak ada di halaman ini.',
                    'maju' => ['fakta' => 'pesan-dibaca'],
                ],
            ],
        ],
        // Ringkasan perjalanan dan survei. Ditampilkan sebagai jendela sendiri, untuk peran apa pun.
        ['id' => 'penutup', 'peran' => null, 'judul' => 'Penutup', 'langkah' => [['id' => 'penutup', 'judul' => 'Penutup', 'teks' => '', 'maju' => 'lanjut']]],
    ],
];
