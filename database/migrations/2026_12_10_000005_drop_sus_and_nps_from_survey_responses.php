<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Survei dipangkas atas permintaan pemilik (10 Des 2026): tinggal 4 butir kemudahan dan 6 butir kebermanfaatan,
 * tanpa skor SUS dan NPS.
 *
 * Respons yang sudah ada dipindahkan ke kunci baru supaya artinya tidak bergeser (manfaat4 lama = pengelompokan
 * barang, manfaat4 baru = tampilan HP). Jawaban pertanyaan yang dihapus, dan skor SUS yang sudah dihitung, tidak
 * dibuang: disimpan di jawaban._lain dengan judul kolom ekspornya, sama seperti kolom Tally yang tidak dikenali.
 * Daftar di bawah sengaja ditulis lengkap di sini, tidak dibaca dari BankSurvei yang bisa berubah lagi.
 */
return new class extends Migration
{
    /** Kunci lama => kunci baru, untuk butir yang tetap ada. */
    private const PINDAH = [
        'sus3' => 'kemudahan1',
        'sus4' => 'kemudahan2',
        'sus5' => 'kemudahan3',
        'sus10' => 'kemudahan4',
        'manfaat5' => 'manfaat4',
        'manfaat6' => 'manfaat5',
        'manfaat7' => 'manfaat6',
    ];

    /** Kunci lama yang pertanyaannya dihapus => judul kolom ekspornya. */
    private const DIHAPUS = [
        'pengalaman' => 'Apakah Anda memiliki pengalaman meminjam peralatan atau fasilitas?',
        'pencatatan' => 'Bagaimana peminjaman itu biasanya dicatat',
        'masalah' => 'Masalah apa yang pernah Anda alami saat meminjam alat?',
        'barang' => 'Barang apa saja yang pernah Anda pinjam?',
        'sus1' => 'Saya rasa saya akan sering menggunakan aplikasi ini.',
        'sus2' => 'Saya merasa aplikasi ini terlalu rumit.',
        'sus6' => 'Saya merasa ada terlalu banyak ketidakkonsistenan dalam aplikasi ini.',
        'sus7' => 'Saya rasa kebanyakan orang akan cepat belajar menggunakan aplikasi ini.',
        'sus8' => 'Saya merasa aplikasi ini sangat merepotkan untuk digunakan.',
        'sus9' => 'Saya merasa sangat percaya diri menggunakan aplikasi ini.',
        'manfaat4' => 'Pengelompokan barang (kategori, tipe, pabrikan, model) memudahkan saya mencari barang.',
        'nps' => 'Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?',
        'kelebihan' => 'Menurut Anda, apa kelebihan utama PIKAT?',
        'perbaikan' => 'Apakah ada bagian yang membingungkan atau perlu diperbaiki?',
        'perbaikan_saran' => 'Bagian mana, dan apa saran perbaikannya?',
        'fitur' => 'Apakah ada Fitur yang ingin Anda tambahkan?',
    ];

    /** Pertanyaan lama yang jawabannya daftar pilihan. */
    private const BANYAK = ['pencatatan', 'masalah'];

    private const SKOR_SUS = 'Skor SUS (sebelum survei dipangkas)';

    private const LAIN = '_lain';

    public function up(): void
    {
        DB::transaction(function () {
            DB::table('survey_responses')->lockForUpdate()->orderBy('id')->select(['id', 'jawaban', 'skor_sus'])
                ->each(function (object $baris) {
                    $jawaban = json_decode($baris->jawaban, true) ?: [];
                    $lain = $jawaban[self::LAIN] ?? [];
                    $baru = [];

                    foreach ($jawaban as $kunci => $nilai) {
                        if ($kunci === self::LAIN) {
                            continue;
                        }

                        if (isset(self::DIHAPUS[$kunci])) {
                            $lain[self::DIHAPUS[$kunci]] ??= is_array($nilai) ? implode(', ', $nilai) : (string) $nilai;
                        } else {
                            $baru[self::PINDAH[$kunci] ?? $kunci] = $nilai;
                        }
                    }

                    if ($baris->skor_sus !== null) {
                        $lain[self::SKOR_SUS] ??= rtrim(rtrim((string) $baris->skor_sus, '0'), '.');
                    }

                    if ($lain !== []) {
                        $baru[self::LAIN] = $lain;
                    }

                    DB::table('survey_responses')->where('id', $baris->id)->update(['jawaban' => json_encode((object) $baru)]);
                });

            DB::statement('ALTER TABLE survey_responses DROP CONSTRAINT survey_responses_angka_check');

            Schema::table('survey_responses', function (Blueprint $table) {
                $table->dropColumn(['skor_sus', 'nps']);
            });

            DB::statement('ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_misi_check
                CHECK (misi_selesai IS NULL OR misi_total IS NULL OR misi_selesai <= misi_total)');
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE survey_responses DROP CONSTRAINT survey_responses_misi_check');

            Schema::table('survey_responses', function (Blueprint $table) {
                $table->decimal('skor_sus', 5, 2)->nullable();
                $table->unsignedSmallInteger('nps')->nullable();
            });

            $kembali = array_flip(self::PINDAH);
            $judulKeKunci = array_flip(self::DIHAPUS);

            DB::table('survey_responses')->lockForUpdate()->orderBy('id')->select(['id', 'jawaban'])
                ->each(function (object $baris) use ($kembali, $judulKeKunci) {
                    $jawaban = json_decode($baris->jawaban, true) ?: [];
                    $lain = $jawaban[self::LAIN] ?? [];
                    $lama = [];

                    foreach ($jawaban as $kunci => $nilai) {
                        if ($kunci !== self::LAIN) {
                            $lama[$kembali[$kunci] ?? $kunci] = $nilai;
                        }
                    }

                    foreach ($lain as $judul => $nilai) {
                        $kunci = $judulKeKunci[$judul] ?? null;

                        if ($kunci === null) {
                            continue;
                        }

                        $lama[$kunci] = match (true) {
                            in_array($kunci, self::BANYAK, true) => explode(', ', $nilai),
                            preg_match('/\A\d{1,2}\z/', $nilai) === 1 => (int) $nilai,
                            default => $nilai,
                        };
                        unset($lain[$judul]);
                    }

                    $skor = $lain[self::SKOR_SUS] ?? null;
                    unset($lain[self::SKOR_SUS]);

                    if ($lain !== []) {
                        $lama[self::LAIN] = $lain;
                    }

                    $nps = $lama['nps'] ?? null;

                    DB::table('survey_responses')->where('id', $baris->id)->update([
                        'jawaban' => json_encode((object) $lama),
                        'skor_sus' => is_numeric($skor) ? $skor : null,
                        'nps' => is_int($nps) && $nps >= 0 && $nps <= 10 ? $nps : null,
                    ]);
                });

            DB::statement('ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_angka_check
                CHECK ((skor_sus IS NULL OR skor_sus BETWEEN 0 AND 100) AND (nps IS NULL OR nps <= 10) AND (misi_selesai IS NULL OR misi_total IS NULL OR misi_selesai <= misi_total))');
        });
    }
};
