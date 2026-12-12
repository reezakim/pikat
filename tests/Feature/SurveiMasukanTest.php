<?php

use App\Enums\RoleName;
use App\Filament\Survei\Masukan;
use App\Models\AuditLog;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\ImporSurveiTally;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\EksporSurvei;
use App\Support\Survei\RingkasanSurvei;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

pest()->group('survei-aktif');

/**
 * Judul kolom ekspor Tally "Evaluasi Aplikasi PIKAT" seperti formulir lama. Pertanyaan yang sudah dihapus dari survei
 * (pengalaman meminjam, butir SUS lain, NPS, pertanyaan terbuka) tetap ada di sini: data lama harus tetap bisa diimpor.
 */
const KOLOM_TALLY = [
    'Submission ID', 'Respondent ID', 'Submitted at', 'Nama', 'Aktivitas Utama Saat Ini', 'Jenjang Pendidikan saat ini', 'Nama sekolah', 'Kelas',
    'Nama Perguruan Tinggi', 'Jurusan saat ini', '"Apakah Anda memiliki pengalaman meminjam peralatan atau fasilitas?',
    'Bagaimana peminjaman itu biasanya dicatat', 'Masalah apa yang pernah Anda alami saat meminjam alat?',
    'Perangkat yang Anda pakai untuk mencoba PIKAT', 'Untuk uji coba aplikasi, pilih hasil yang paling sesuai dengan pengalaman Anda.',
    'Apakah ada langkah yang membingungkan', 'Langkah Mana yang membingungkan',
    'Saya merasa aplikasi ini terlalu rumit.', 'Saya merasa aplikasi ini mudah digunakan.',
    'Saya rasa saya membutuhkan bantuan orang teknis untuk dapat menggunakan aplikasi ini.',
    'Saya merasa fitur-fitur dalam aplikasi ini terintegrasi dengan baik.', 'Saya merasa ada terlalu banyak ketidakkonsistenan dalam aplikasi ini.',
    'Saya rasa kebanyakan orang akan cepat belajar menggunakan aplikasi ini.', 'Saya perlu mempelajari banyak hal sebelum dapat menggunakan aplikasi ini.',
    'Informasi ketersediaan barang membantu saya sebelum mengajukan peminjaman', 'Status dan riwayat peminjaman ditampilkan dengan jelas.',
    'Aturan waktu kembali, tambah waktu, dan sanksi mudah dipahami.', 'Pengelompokan barang (kategori, tipe, pabrikan, model) memudahkan saya mencari barang.',
    'Tampilan aplikasi nyaman digunakan di HP.', 'Aplikasi ini lebih baik daripada cara pencatatan peminjaman yang saya alami sekarang.',
    'Saya bersedia menggunakan PIKAT bila diterapkan di sekolah.', 'Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?',
    'Menurut Anda, apa kelebihan utama PIKAT?', 'Apakah ada bagian yang membingungkan atau perlu diperbaiki?', 'Bagian mana, dan apa saran perbaikannya?',
    'Apakah ada Fitur yang ingin Anda tambahkan?', 'Pilih barang bernama Connector RJ45', 'sumber', 'peran', 'misi_selesai', 'misi_total',
];

/** Satu baris Tally dengan nilai yang bisa diganti per judul kolom. */
function barisTally(array $ubah = []): array
{
    $isi = array_combine(KOLOM_TALLY, [
        'abc123', 'r1', '2026-12-02 03:15:20', 'Ucup', 'Sekolah', 'SMK', 'SMKN 1 Katapang', 'XI TKJ 2',
        '', '', 'Pernah.',
        'Ditulis di buku atau kertas., Lewat pesan WhatsApp', 'Lupa waktu pengembalian',
        'Laptop / Komputer', 'Berhasil dengan bantuan',
        'Ada', "Tombol tambah waktu\nsulit dicari",
        '2', '4', '2', '4', '2', '4', '2',
        '5', '4', '3', '4', '5', '4', '5', '8',
        'Mudah dipakai', 'Tidak ada', '', '', 'Connector RJ45', 'demo', 'siswa', '4', '5',
    ]);

    return array_merge($isi, $ubah);
}

/** @param  list<array<string, string>>  $baris */
function csvTally(array $baris, ?array $kolom = null): string
{
    $kolom ??= array_keys($baris[0]);
    $aliran = fopen('php://memory', 'r+b');
    fputcsv($aliran, $kolom, ',', '"', '');

    foreach ($baris as $isi) {
        fputcsv($aliran, array_map(fn (string $judul): string => $isi[$judul] ?? '', $kolom), ',', '"', '');
    }

    rewind($aliran);

    return "\xEF\xBB\xBF".stream_get_contents($aliran);
}

function berkasTally(string $isi): string
{
    $jalur = storage_path('framework/testing/tally-'.uniqid().'.csv');
    File::ensureDirectoryExists(dirname($jalur));
    File::put($jalur, $isi);

    return $jalur;
}

function respons(array $atribut = []): SurveyResponse
{
    return SurveyResponse::create([
        'sumber' => 'demo', 'peran_akun' => 'siswa', 'identitas' => (object) [], 'jawaban' => (object) [],
        'created_at' => now(), ...$atribut,
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->role(RoleName::Admin)->create();
});

describe('impor Tally', function () {
    it('tidak menulis apa pun saat dry-run dan melaporkan kolom yang tidak dikenali', function () {
        $berkas = berkasTally(csvTally([barisTally()]));

        $this->artisan('pikat:impor-survei-tally', ['berkas' => $berkas, '--dry-run' => true])
            ->expectsOutputToContain('Kolom tidak dikenali, disimpan apa adanya di "Kolom Tally lain": "Apakah Anda memiliki pengalaman')
            ->expectsOutputToContain('Pertanyaan tanpa kolom di berkas (dikosongkan): Kritik dan saran')
            ->expectsOutputToContain('Baris 2: baru | abc123')
            ->expectsOutputToContain('Ringkasan: 1 baru, 0 sudah diimpor, 0 ganda, 0 galat.')
            ->expectsOutputToContain('Pratinjau saja')
            ->assertSuccessful();

        expect(SurveyResponse::count())->toBe(0);
    });

    it('memasukkan respons dengan sumber tally, jawaban apa adanya, dan pertanyaan yang sudah dihapus di kolom lain', function () {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally()]))])
            ->expectsOutputToContain('1 respons dimasukkan.')->assertSuccessful();

        $respons = SurveyResponse::sole();
        expect($respons->only(['sumber', 'peran_akun', 'user_id', 'perangkat', 'hasil_uji', 'misi_selesai', 'misi_total', 'tally_submission_id']))->toBe([
            'sumber' => 'tally', 'peran_akun' => 'siswa', 'user_id' => null, 'perangkat' => 'laptop',
            'hasil_uji' => 'bantuan', 'misi_selesai' => 4, 'misi_total' => 5, 'tally_submission_id' => 'abc123',
        ])
            ->and($respons->created_at->utc()->format('Y-m-d H:i:s'))->toBe('2026-12-02 03:15:20')
            ->and($respons->identitas)->toEqual(['nama' => 'Ucup', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK', 'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 2'])
            ->and($respons->jawaban['bingung_langkah'])->toBe("Tombol tambah waktu\nsulit dicari")
            ->and(array_intersect_key($respons->jawaban, array_flip(BankSurvei::KEMUDAHAN)))->toBe([
                'kemudahan1' => 4, 'kemudahan2' => 2, 'kemudahan3' => 4, 'kemudahan4' => 2,
            ])
            ->and(array_intersect_key($respons->jawaban, array_flip(BankSurvei::MANFAAT)))->toBe([
                'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 3, 'manfaat4' => 5, 'manfaat5' => 4, 'manfaat6' => 5,
            ])
            ->and($respons->jawaban)->not->toHaveKeys(['kampus', 'kritik_saran'])
            ->and($respons->kolomLain())->toEqual([
                '"Apakah Anda memiliki pengalaman meminjam peralatan atau fasilitas?' => 'Pernah.',
                'Bagaimana peminjaman itu biasanya dicatat' => 'Ditulis di buku atau kertas., Lewat pesan WhatsApp',
                'Masalah apa yang pernah Anda alami saat meminjam alat?' => 'Lupa waktu pengembalian',
                'Saya merasa aplikasi ini terlalu rumit.' => '2',
                'Saya merasa ada terlalu banyak ketidakkonsistenan dalam aplikasi ini.' => '2',
                'Saya rasa kebanyakan orang akan cepat belajar menggunakan aplikasi ini.' => '4',
                'Pengelompokan barang (kategori, tipe, pabrikan, model) memudahkan saya mencari barang.' => '4',
                'Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?' => '8',
                'Menurut Anda, apa kelebihan utama PIKAT?' => 'Mudah dipakai',
                'Apakah ada bagian yang membingungkan atau perlu diperbaiki?' => 'Tidak ada',
                'Pilih barang bernama Connector RJ45' => 'Connector RJ45',
            ])
            ->and(AuditLog::where('action', 'survei.tally_diimpor')->sole()->after_data)->toMatchArray(['dimasukkan' => 1]);
    });

    it('mengimpor kolom Kritik dan saran dari ekspor PIKAT', function () {
        $baris = barisTally(['Kritik dan saran untuk PIKAT' => "Bagus.\nTambah pengingat."]);

        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([$baris], [...KOLOM_TALLY, 'Kritik dan saran untuk PIKAT']))])
            ->assertSuccessful();

        expect(SurveyResponse::sole()->jawaban['kritik_saran'])->toBe("Bagus.\nTambah pengingat.");
    });

    it('tidak mengimpor dua kali', function () {
        $berkas = berkasTally(csvTally([barisTally(), barisTally(['Submission ID' => 'def456'])]));

        $this->artisan('pikat:impor-survei-tally', ['berkas' => $berkas])->expectsOutputToContain('2 respons dimasukkan.')->assertSuccessful();
        $this->artisan('pikat:impor-survei-tally', ['berkas' => $berkas])
            ->expectsOutputToContain('Baris 2: sudah diimpor | abc123 (dilewati)')
            ->expectsOutputToContain('0 respons dimasukkan.')->assertSuccessful();

        expect(SurveyResponse::count())->toBe(2);
    });

    it('melewati Submission ID yang muncul dua kali di berkas, dengan nomor baris berkas', function () {
        // Baris data pertama memuat isian dua baris, jadi baris data kedua dimulai di baris 4.
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally(), barisTally(['Nama' => 'Lain'])]))])
            ->expectsOutputToContain('Baris 4: ganda | abc123 | Submission ID sama dengan baris 2 (dilewati)')
            ->assertSuccessful();

        expect(SurveyResponse::sole()->identitas['nama'])->toBe('Ucup');
    });

    it('membatalkan semuanya bila ada baris galat', function (array $ubah, string $alasan) {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally(['Submission ID' => 'ok1']), barisTally($ubah)]))])
            ->expectsOutputToContain($alasan)
            ->expectsOutputToContain('Ada galat. Tidak ada respons yang dimasukkan.')
            ->assertFailed();

        expect(SurveyResponse::count())->toBe(0);
    })->with([
        [['Submission ID' => ''], 'Submission ID kosong'],
        [['Submitted at' => 'kemarin sore'], 'bukan tanggal'],
    ]);

    it('menolak berkas tanpa kolom Submission ID', function () {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally("Nama,Kelas\nUcup,XI\n")])
            ->expectsOutputToContain('Kolom "Submission ID" tidak ada')->assertFailed();
    });

    it('menyimpan nilai skala yang bukan angka di kolom lain dan memperingatkannya', function () {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally(['Saya merasa aplikasi ini mudah digunakan.' => 'Setuju'])]))])
            ->expectsOutputToContain('peringatan: "Setuju" di kolom Saya merasa aplikasi ini mudah digunakan. bukan angka 1 sampai 5')
            ->assertSuccessful();

        expect(SurveyResponse::sole()->jawaban)->not->toHaveKey('kemudahan1')
            ->and(SurveyResponse::sole()->kolomLain())->toHaveKey('Saya merasa aplikasi ini mudah digunakan.', 'Setuju');
    });
});

describe('ekspor CSV', function () {
    it('memakai judul kolom Tally untuk pertanyaan yang tersisa, tanpa skor_sus dan NPS', function () {
        $judul = EksporSurvei::judul();

        expect(array_slice($judul, 0, 3))->toBe(['Submission ID', 'Respondent ID', 'Submitted at'])
            ->and(array_slice($judul, -6))->toBe(['sumber', 'peran', 'misi_selesai', 'misi_total', 'tur_bab', 'tur_selesai'])
            ->and($judul)->toContain('Aktivitas Utama Saat Ini', 'Langkah Mana yang membingungkan', 'Saya merasa aplikasi ini mudah digunakan.',
                'Informasi ketersediaan barang membantu saya sebelum mengajukan peminjaman', 'Kritik dan saran')
            ->and($judul)->not->toContain('skor_sus')
            ->and($judul)->not->toContain('Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?')
            ->and($judul)->not->toContain('Bagaimana peminjaman itu biasanya dicatat')
            ->and($judul)->not->toContain('Apakah Anda bersedia mengisi survei evaluasi PIKAT?');

        // Kolom Tally untuk pertanyaan yang tersisa dikenali lagi oleh impor, jadi ekspor bisa digabung dengan data lama.
        $normal = array_map(fn (string $nama) => ImporSurveiTally::normal($nama), $judul);
        $dikenali = array_filter(KOLOM_TALLY, fn (string $kolom): bool => in_array(ImporSurveiTally::normal($kolom), $normal, true));
        expect($dikenali)->toContain('Saya merasa aplikasi ini mudah digunakan.', 'Saya bersedia menggunakan PIKAT bila diterapkan di sekolah.', 'Nama Perguruan Tinggi');
    });

    it('menulis jawaban dengan pilihan banyak digabung koma dan isian rumus diberi petik', function () {
        respons([
            'identitas' => ['nama' => '=HYPERLINK("x")', 'aktivitas' => 'Sekolah', 'jenjang' => 'Lainnya', 'jenjang_lainnya' => 'Paket C'],
            'jawaban' => ['kemudahan1' => 4, 'kritik_saran' => "Cepat\ndan jelas"],
            'misi_selesai' => 2, 'misi_total' => 5,
        ]);
        $aliran = fopen('php://memory', 'r+b');
        EksporSurvei::tulis(SurveyResponse::query(), $aliran);
        rewind($aliran);
        $isi = stream_get_contents($aliran);
        $judul = EksporSurvei::judul();
        $baris = str_getcsv(explode("\n", substr($isi, 3), 2)[1], ',', '"', '');
        $sel = array_combine($judul, array_slice($baris, 0, count($judul)));

        expect(str_starts_with($isi, "\xEF\xBB\xBF"))->toBeTrue()
            ->and($sel['Nama'])->toBe("'=HYPERLINK(\"x\")")
            ->and($sel['Jenjang Pendidikan saat ini'])->toBe('Paket C')
            ->and($sel['Saya merasa aplikasi ini mudah digunakan.'])->toBe('4')
            ->and($sel['Kritik dan saran'])->toBe("Cepat\ndan jelas")
            ->and($sel['sumber'])->toBe('demo')
            ->and($sel['peran'])->toBe('siswa')
            ->and($sel['misi_selesai'])->toBe('2')
            ->and($sel['Submission ID'])->toStartWith('pikat-');
    });

    it('mengunduh CSV dari halaman Masukan', function () {
        $this->travelTo(now()->setTimezone('Asia/Jakarta')->setDate(2026, 12, 10)->setTime(9, 30));
        respons();

        Livewire::actingAs($this->admin)->test(Masukan::class)
            ->callAction('ekspor')
            ->assertFileDownloaded('masukan-pikat-20261210-0930.csv');
    });
});

describe('halaman Masukan', function () {
    beforeEach(function () {
        // Hasil: 2 sendiri dari 3 yang menjawab. Manfaat1: (5+4+3)/3 = 4. Kemudahan2: (1+2)/2 = 1,5; teks bukan angka diabaikan.
        respons(['hasil_uji' => 'sendiri', 'jawaban' => ['manfaat1' => 5, 'manfaat2' => 4, 'kemudahan1' => 5, 'kemudahan2' => 1]]);
        respons(['hasil_uji' => 'sendiri', 'jawaban' => ['manfaat1' => 4, 'manfaat2' => 2, 'kemudahan1' => 4, 'kemudahan2' => 2]]);
        respons(['sumber' => 'tally', 'tally_submission_id' => 't1', 'hasil_uji' => 'bantuan', 'jawaban' => ['manfaat1' => 3, 'kemudahan1' => '5'],
            'created_at' => now()->subDays(10)]);
        respons(['sumber' => 'tally', 'tally_submission_id' => 't2', 'peran_akun' => null, 'jawaban' => ['kemudahan1' => 1], 'created_at' => now()->subDays(10)]);
    });

    it('menghitung ringkasan yang sama dengan hitungan manual', function () {
        $r = RingkasanSurvei::hitung(SurveyResponse::query());

        expect($r)->not->toHaveKeys(['sus', 'nps', 'predikat'])
            ->and($r['jumlah'])->toBe(4)
            ->and($r['sendiri'])->toBe(66.7)->and($r['hasil_n'])->toBe(3)
            ->and($r['kemudahan'][0])->toMatchArray(['kunci' => 'kemudahan1', 'rata' => 3.33, 'n' => 3, 'negatif' => false])
            ->and($r['kemudahan'][1])->toMatchArray(['kunci' => 'kemudahan2', 'rata' => 1.5, 'n' => 2, 'negatif' => true])
            ->and($r['manfaat'][0])->toMatchArray(['kunci' => 'manfaat1', 'rata' => 4.0, 'n' => 3])
            ->and($r['manfaat'][1])->toMatchArray(['rata' => 3.0, 'n' => 2])
            ->and($r['manfaat'][2])->toMatchArray(['rata' => null, 'n' => 0]);
    });

    it('menampilkan ringkasan dan menyaringnya per sumber dan tanggal', function () {
        $halaman = Livewire::actingAs($this->admin)->test(Masukan::class)
            ->assertSeeHtml('data-angka="jumlah">4<')
            ->assertSeeHtml('data-angka="sendiri">66,7%<')
            ->assertSeeHtml('data-rata="kemudahan1">3,33<')
            ->assertSeeHtml('data-rata="kemudahan2">1,50<')
            ->assertSeeHtml('data-rata="manfaat1">4,00<')
            ->assertSeeHtml('data-rata="manfaat3">-<')
            ->assertSee('makin rendah makin baik')
            ->assertDontSee('SUS')
            ->assertDontSee('NPS');

        $halaman->filterTable('sumber', ['tally'])
            ->assertSeeHtml('data-angka="jumlah">2<')
            ->assertSeeHtml('data-angka="sendiri">0%<')
            ->assertSeeHtml('data-rata="kemudahan1">1,00<');

        $halaman->resetTableFilters()->filterTable('tanggal', ['dari' => now('Asia/Jakarta')->subDay()->toDateString()])
            ->assertSeeHtml('data-angka="jumlah">2<')
            ->assertSeeHtml('data-angka="sendiri">100%<')
            ->assertSeeHtml('data-rata="kemudahan1">4,50<');
    });

    it('menampilkan tabel respons dan detail jawaban dengan teks pertanyaannya', function () {
        $isi = respons([
            'identitas' => ['nama' => 'Dewi', 'aktivitas' => 'Kuliah', 'kampus' => 'Polban'],
            'jawaban' => ['kemudahan1' => 4, 'kritik_saran' => "Cepat\n<b>jelas</b>", BankSurvei::LAIN => ['Kolom lama' => 'nilai lama']],
            'hasil_uji' => 'gagal',
        ]);

        $halaman = Livewire::actingAs($this->admin)->test(Masukan::class)
            ->assertCanSeeTableRecords(SurveyResponse::all())
            ->assertSee('Tidak berhasil')
            ->mountTableAction('lihat', $isi)
            ->assertSet('mountedActions.0.name', 'lihat');

        // Modal dirender sebagai partial Livewire, jadi isinya diperiksa langsung dari aksi yang ter-mount.
        $modal = (string) $halaman->instance()->getMountedAction()->getModalContent()->render();
        expect($modal)->toContain('Aktivitas utama saat ini')
            ->toContain('Polban')
            ->toContain('Saya merasa aplikasi ini mudah digunakan.')
            ->toContain('4 dari 5')
            ->toContain('Kritik dan saran untuk PIKAT')
            ->toContain("Cepat\n&lt;b&gt;jelas&lt;/b&gt;")
            ->toContain('Kolom Tally lain')
            ->toContain('nilai lama')
            ->toContain('Tidak dijawab')
            ->not->toContain('SUS')
            ->not->toContain('{&quot;')
            ->not->toContain('<b>jelas');
    });

    it('membuka detail dari tautan notifikasi', function () {
        $isi = respons(['identitas' => ['nama' => 'Tautan Notifikasi']]);

        // Di browser, wire:init memanggil mountDefaultActions setelah halaman dimuat.
        Livewire::withQueryParams(['tableAction' => 'lihat', 'tableActionRecord' => (string) $isi->id])
            ->actingAs($this->admin)->test(Masukan::class)
            ->assertSeeHtml('wire:init="mountDefaultActions"')
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'lihat')
            ->assertSet('mountedActions.0.context.recordKey', (string) $isi->id);
    });
});

it('mempertahankan masukan saat akun pengisi dihapus', function () {
    $siswa = User::factory()->role(RoleName::Student)->create();
    $isi = respons(['user_id' => $siswa->id]);

    $siswa->delete();

    expect($isi->fresh()->user_id)->toBeNull();
});

it('memindahkan respons lama ke kunci baru tanpa membuang jawaban pertanyaan yang dihapus', function () {
    $migrasi = require database_path('migrations/2026_12_10_000005_drop_sus_and_nps_from_survey_responses.php');
    $migrasi->down();

    $lama = [
        'pengalaman' => 'Pernah.', 'pencatatan' => ['Ditulis di buku atau kertas.', 'Lewat pesan WhatsApp'], 'hasil' => 'Berhasil coba sendiri',
        'sus1' => 5, 'sus2' => 1, 'sus3' => 5, 'sus4' => 1, 'sus5' => 4, 'sus6' => 1, 'sus7' => 5, 'sus8' => 1, 'sus9' => 5, 'sus10' => 2,
        'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 3, 'manfaat4' => 2, 'manfaat5' => 5, 'manfaat6' => 4, 'manfaat7' => 1,
        'nps' => 10, 'kelebihan' => 'Cepat', BankSurvei::LAIN => ['Kolom lama' => 'nilai lama'],
    ];
    $id = DB::table('survey_responses')->insertGetId([
        'sumber' => 'demo', 'peran_akun' => 'siswa', 'identitas' => '{}', 'jawaban' => json_encode($lama),
        'skor_sus' => 92.5, 'nps' => 10, 'created_at' => now(),
    ]);

    $migrasi->up();

    $jawaban = SurveyResponse::findOrFail($id)->jawaban;
    expect(array_diff_key($jawaban, [BankSurvei::LAIN => 1]))->toEqual([
        'hasil' => 'Berhasil coba sendiri',
        'kemudahan1' => 5, 'kemudahan2' => 1, 'kemudahan3' => 4, 'kemudahan4' => 2,
        'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 3, 'manfaat4' => 5, 'manfaat5' => 4, 'manfaat6' => 1,
    ])
        ->and($jawaban[BankSurvei::LAIN])->toMatchArray([
            'Kolom lama' => 'nilai lama',
            'Apakah Anda memiliki pengalaman meminjam peralatan atau fasilitas?' => 'Pernah.',
            'Bagaimana peminjaman itu biasanya dicatat' => 'Ditulis di buku atau kertas., Lewat pesan WhatsApp',
            'Saya rasa saya akan sering menggunakan aplikasi ini.' => '5',
            'Pengelompokan barang (kategori, tipe, pabrikan, model) memudahkan saya mencari barang.' => '2',
            'Seberapa besar kemungkinan Anda merekomendasikan PIKAT ke sekolah lain?' => '10',
            'Menurut Anda, apa kelebihan utama PIKAT?' => 'Cepat',
            'Skor SUS (sebelum survei dipangkas)' => '92.5',
        ])
        ->and($jawaban[BankSurvei::LAIN])->toHaveCount(13)
        ->and(DB::getSchemaBuilder()->getColumnListing('survey_responses'))->not->toContain('skor_sus');

    // Rollback mengembalikan bentuk lama apa adanya.
    $migrasi->down();
    $baris = DB::table('survey_responses')->find($id);
    expect(json_decode($baris->jawaban, true))->toEqual($lama)
        ->and((float) $baris->skor_sus)->toBe(92.5)
        ->and($baris->nps)->toBe(10);

    $migrasi->up();
});
