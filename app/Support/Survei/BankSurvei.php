<?php

namespace App\Support\Survei;

/**
 * Pertanyaan survei evaluasi PIKAT (P33). Satu sumber untuk tampilan, validasi, impor Tally, dan ekspor CSV.
 *
 * Teks dan pilihan diambil dari formulir Tally "Evaluasi Aplikasi PIKAT" supaya data lama bisa digabung.
 * "kolom" adalah judul kolom di ekspor Tally (bila berbeda dari judul yang tampil), "alias" judul lama yang juga
 * dikenali saat impor. Jangan mengubah teks pilihan: nilai yang tersimpan adalah teks pilihan itu sendiri.
 *
 * Jenis: pilihan (satu), banyak (centang), teks (satu baris), paragraf, skala (1 sampai 5), nps (0 sampai 10).
 * "bila" [kunci, nilai]: pertanyaan hanya tampil (dan hanya dinilai) bila jawaban kunci itu sama dengan nilai.
 * "lainnya": pilihan yang membuka isian teks, disimpan di kunci {kunci}_lainnya.
 */
final class BankSurvei
{
    public const PERSETUJUAN = 'persetujuan';

    public const BERSEDIA = 'Bersedia';

    public const TIDAK_BERSEDIA = 'Tidak bersedia';

    /** Kunci jawaban untuk kolom ekspor Tally yang tidak dikenali saat impor. */
    public const LAIN = '_lain';

    /** Bagian yang jawabannya disimpan di kolom identitas. */
    public const BAGIAN_IDENTITAS = 2;

    public const BAGIAN = [
        1 => 'Persetujuan',
        2 => 'Identitas',
        3 => 'Pengalaman meminjam',
        4 => 'Uji coba',
        5 => 'Kemudahan penggunaan',
        6 => 'Kebermanfaatan',
        7 => 'Kritik dan saran',
    ];

    public const SKALA_KIRI = 'Sangat tidak setuju';

    public const SKALA_KANAN = 'Sangat setuju';

    /** Kunci butir SUS dalam urutan baku 1 sampai 10. */
    public const SUS = ['sus1', 'sus2', 'sus3', 'sus4', 'sus5', 'sus6', 'sus7', 'sus8', 'sus9', 'sus10'];

    public const MANFAAT = ['manfaat1', 'manfaat2', 'manfaat3', 'manfaat4', 'manfaat5', 'manfaat6', 'manfaat7'];

    /** Jawaban pilihan yang disalin ke kolom tabel. */
    public const PERANGKAT = ['HP' => 'hp', 'Laptop / Komputer' => 'laptop', 'Keduanya' => 'keduanya'];

    public const HASIL = ['Berhasil coba sendiri' => 'sendiri', 'Berhasil dengan bantuan' => 'bantuan', 'Tidak berhasil' => 'gagal'];

    /** @var list<array<string, mixed>>|null */
    private static ?array $daftar = null;

    /**
     * Semua pertanyaan dalam urutan tampil, dengan kunci bawaan terisi.
     *
     * @return list<array{kunci: string, bagian: int, judul: string, jenis: string, opsi: list<string>, wajib: bool, bila: ?array{0: string, 1: string}, kolom: string, alias: list<string>, bantuan: ?string, placeholder: ?string, lainnya: ?string, min: int, max: int, kiri: ?string, kanan: ?string}>
     */
    public static function pertanyaan(): array
    {
        return self::$daftar ??= array_map(fn (array $p): array => $p + [
            'opsi' => [],
            'wajib' => true,
            'bila' => null,
            'kolom' => $p['judul'],
            'alias' => [],
            'bantuan' => null,
            'placeholder' => null,
            'lainnya' => null,
            'min' => $p['jenis'] === 'nps' ? 0 : 1,
            'max' => $p['jenis'] === 'nps' ? 10 : 5,
            'kiri' => $p['jenis'] === 'skala' ? self::SKALA_KIRI : null,
            'kanan' => $p['jenis'] === 'skala' ? self::SKALA_KANAN : null,
        ], self::definisi());
    }

    /** @return array<string, array<string, mixed>> */
    public static function perKunci(): array
    {
        return array_column(self::pertanyaan(), null, 'kunci');
    }

    /**
     * Pertanyaan yang tampil untuk jawaban ini, dalam urutan.
     *
     * @param  array<string, mixed>  $jawaban
     * @return list<array<string, mixed>>
     */
    public static function terlihat(array $jawaban): array
    {
        return array_values(array_filter(
            self::pertanyaan(),
            fn (array $p): bool => $p['bila'] === null || ($jawaban[$p['bila'][0]] ?? null) === $p['bila'][1],
        ));
    }

    /** Pertanyaan yang diekspor dan diimpor (semua kecuali persetujuan, yang tidak ada di Tally). */
    public static function kolomTally(): array
    {
        return array_values(array_filter(self::pertanyaan(), fn (array $p): bool => $p['kunci'] !== self::PERSETUJUAN));
    }

    /** @return list<array<string, mixed>> */
    private static function definisi(): array
    {
        $sus = [
            // Butir 1, 8, dan 9 tidak ada di formulir Tally: terjemahan butir SUS baku, gaya kalimat sama.
            'Saya rasa saya akan sering menggunakan aplikasi ini.',
            'Saya merasa aplikasi ini terlalu rumit.',
            'Saya merasa aplikasi ini mudah digunakan.',
            'Saya rasa saya membutuhkan bantuan orang teknis untuk dapat menggunakan aplikasi ini.',
            'Saya merasa fitur-fitur dalam aplikasi ini terintegrasi dengan baik.',
            'Saya merasa ada terlalu banyak ketidakkonsistenan dalam aplikasi ini.',
            'Saya rasa kebanyakan orang akan cepat belajar menggunakan aplikasi ini.',
            'Saya merasa aplikasi ini sangat merepotkan untuk digunakan.',
            'Saya merasa sangat percaya diri menggunakan aplikasi ini.',
            'Saya perlu mempelajari banyak hal sebelum dapat menggunakan aplikasi ini.',
        ];

        $manfaat = [
            ['Informasi ketersediaan barang membantu saya sebelum mengajukan peminjaman.', 'Informasi ketersediaan barang membantu saya sebelum mengajukan peminjaman'],
            ['Status dan riwayat peminjaman ditampilkan dengan jelas.'],
            ['Aturan waktu kembali, tambah waktu, dan sanksi mudah dipahami.'],
            ['Pengelompokan barang (kategori, tipe, pabrikan, model) memudahkan saya mencari barang.'],
            ['Tampilan aplikasi nyaman digunakan di HP.'],
            ['Aplikasi ini lebih baik daripada cara pencatatan peminjaman yang saya alami sekarang.'],
            ['Saya bersedia menggunakan PIKAT bila diterapkan di sekolah.'],
        ];

        return [
            [
                'kunci' => self::PERSETUJUAN, 'bagian' => 1, 'jenis' => 'pilihan',
                'judul' => 'Apakah Anda bersedia mengisi survei evaluasi PIKAT?',
                'bantuan' => 'Jawaban dipakai untuk menilai dan memperbaiki PIKAT. Tidak ada jawaban benar atau salah. Nama boleh dikosongkan.',
                'opsi' => [self::BERSEDIA, self::TIDAK_BERSEDIA],
            ],

            ['kunci' => 'nama', 'bagian' => 2, 'jenis' => 'teks', 'judul' => 'Nama', 'wajib' => false, 'placeholder' => 'Boleh dikosongkan'],
            [
                'kunci' => 'aktivitas', 'bagian' => 2, 'jenis' => 'pilihan', 'judul' => 'Aktivitas utama saat ini', 'kolom' => 'Aktivitas Utama Saat Ini',
                'opsi' => ['Sekolah', 'Kuliah', 'Sedang bekerja', 'Tidak sedang menempuh pendidikan maupun bekerja'],
            ],
            [
                'kunci' => 'jenjang', 'bagian' => 2, 'jenis' => 'pilihan', 'judul' => 'Jenjang pendidikan saat ini', 'kolom' => 'Jenjang Pendidikan saat ini',
                'opsi' => ['SMP/MTs', 'SMA/MA', 'SMK', 'Diploma (D1 - D4)', 'Sarjana (S1)', 'Pascasarjana (S2)', 'Lainnya'],
                'lainnya' => 'Lainnya', 'bila' => ['aktivitas', 'Sekolah'],
            ],
            ['kunci' => 'sekolah', 'bagian' => 2, 'jenis' => 'teks', 'judul' => 'Nama sekolah', 'placeholder' => 'Contoh: SMKN 1 Bandung', 'bila' => ['aktivitas', 'Sekolah']],
            ['kunci' => 'kelas', 'bagian' => 2, 'jenis' => 'teks', 'judul' => 'Kelas', 'placeholder' => 'Contoh: XI - TKJ', 'bila' => ['aktivitas', 'Sekolah']],
            ['kunci' => 'kampus', 'bagian' => 2, 'jenis' => 'teks', 'judul' => 'Nama perguruan tinggi', 'kolom' => 'Nama Perguruan Tinggi', 'bila' => ['aktivitas', 'Kuliah']],
            [
                'kunci' => 'jurusan', 'bagian' => 2, 'jenis' => 'teks', 'judul' => 'Jurusan saat ini',
                'placeholder' => 'Contoh: Teknik Komputer dan Jaringan', 'bila' => ['aktivitas', 'Kuliah'],
            ],

            [
                'kunci' => 'pengalaman', 'bagian' => 3, 'jenis' => 'pilihan',
                'judul' => 'Apakah Anda memiliki pengalaman meminjam peralatan atau fasilitas?',
                'bantuan' => 'Di lingkungan pendidikan maupun di luar lingkungan pendidikan.',
                'opsi' => ['Pernah.', 'Belum pernah.'],
            ],
            [
                'kunci' => 'pencatatan', 'bagian' => 3, 'jenis' => 'banyak',
                'judul' => 'Bagaimana peminjaman itu biasanya dicatat?', 'kolom' => 'Bagaimana peminjaman itu biasanya dicatat',
                'bantuan' => 'Boleh pilih lebih dari satu.',
                'opsi' => ['Ditulis di buku atau kertas.', 'Lewat pesan WhatsApp', 'Lewat spreadsheet', 'Lewat Aplikasi khusus', 'Tidak dicatat'],
                'bila' => ['pengalaman', 'Pernah.'],
            ],
            [
                'kunci' => 'masalah', 'bagian' => 3, 'jenis' => 'banyak',
                'judul' => 'Masalah apa yang pernah Anda alami saat meminjam alat?', 'bantuan' => 'Boleh pilih lebih dari satu.',
                'opsi' => [
                    'Tidak tahu apakah barang tersedia', 'Harus menunggu atau antre lama', 'Lupa waktu pengembalian',
                    'Barang rusak tetapi tidak jelas siapa yang terakhir memakai', 'Barang hilang atau tidak tercatat', 'Tidak ada masalah',
                ],
                'bila' => ['pengalaman', 'Pernah.'],
            ],
            [
                // Tidak ada di formulir Tally yang tayang: periksa judul kolomnya di ekspor Tally.
                'kunci' => 'barang', 'bagian' => 3, 'jenis' => 'teks', 'wajib' => false,
                'judul' => 'Barang apa saja yang pernah Anda pinjam?', 'placeholder' => 'Contoh: laptop, kabel LAN, crimping tool',
                'bila' => ['pengalaman', 'Pernah.'],
            ],

            [
                'kunci' => 'perangkat', 'bagian' => 4, 'jenis' => 'pilihan', 'judul' => 'Perangkat yang Anda pakai untuk mencoba PIKAT',
                'opsi' => array_keys(self::PERANGKAT),
            ],
            [
                'kunci' => 'hasil', 'bagian' => 4, 'jenis' => 'pilihan',
                'judul' => 'Bagaimana hasil uji coba Anda?', 'kolom' => 'Untuk uji coba aplikasi, pilih hasil yang paling sesuai dengan pengalaman Anda.',
                'bantuan' => 'Pilih hasil yang paling sesuai dengan pengalaman Anda.',
                'opsi' => array_keys(self::HASIL),
            ],
            [
                'kunci' => 'bingung', 'bagian' => 4, 'jenis' => 'pilihan', 'judul' => 'Apakah ada langkah yang membingungkan?',
                'kolom' => 'Apakah ada langkah yang membingungkan', 'opsi' => ['Ada', 'Tidak ada'],
            ],
            [
                'kunci' => 'bingung_langkah', 'bagian' => 4, 'jenis' => 'paragraf', 'judul' => 'Langkah mana yang membingungkan?',
                'kolom' => 'Langkah Mana yang membingungkan', 'placeholder' => 'Contoh: saya tidak menemukan tombol tambah waktu di halaman pinjaman.',
                'bila' => ['bingung', 'Ada'],
            ],

            ...array_map(fn (int $i): array => [
                'kunci' => self::SUS[$i], 'bagian' => 5, 'jenis' => 'skala', 'judul' => $sus[$i],
            ], array_keys($sus)),

            ...array_map(fn (int $i): array => [
                'kunci' => self::MANFAAT[$i], 'bagian' => 6, 'jenis' => 'skala', 'judul' => $manfaat[$i][0], 'kolom' => $manfaat[$i][1] ?? $manfaat[$i][0],
            ], array_keys($manfaat)),

            [
                'kunci' => 'nps', 'bagian' => 7, 'jenis' => 'nps', 'judul' => 'Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?',
                'kiri' => 'Sangat tidak mungkin', 'kanan' => 'Sangat mungkin',
            ],
            ['kunci' => 'kelebihan', 'bagian' => 7, 'jenis' => 'paragraf', 'judul' => 'Menurut Anda, apa kelebihan utama PIKAT?'],
            [
                'kunci' => 'perbaikan', 'bagian' => 7, 'jenis' => 'pilihan', 'judul' => 'Apakah ada bagian yang membingungkan atau perlu diperbaiki?',
                'opsi' => ['Ya, ada', 'Tidak ada'],
            ],
            [
                'kunci' => 'perbaikan_saran', 'bagian' => 7, 'jenis' => 'paragraf', 'judul' => 'Bagian mana, dan apa saran perbaikannya?',
                'bila' => ['perbaikan', 'Ya, ada'],
            ],
            [
                'kunci' => 'fitur', 'bagian' => 7, 'jenis' => 'paragraf', 'wajib' => false, 'judul' => 'Apakah ada fitur yang ingin Anda tambahkan?',
                'kolom' => 'Apakah ada Fitur yang ingin Anda tambahkan?',
            ],
        ];
    }
}
