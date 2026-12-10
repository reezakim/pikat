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
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

pest()->group('survei-aktif');

/** Judul kolom ekspor Tally "Evaluasi Aplikasi PIKAT" (formulir yang tayang: 7 butir SUS, tanpa butir 1, 8, 9). */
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
    it('tidak menulis apa pun saat dry-run dan melaporkan kolom serta SUS yang tidak lengkap', function () {
        $berkas = berkasTally(csvTally([barisTally()]));

        $this->artisan('pikat:impor-survei-tally', ['berkas' => $berkas, '--dry-run' => true])
            ->expectsOutputToContain('Kolom tidak dikenali, disimpan apa adanya di "Kolom Tally lain": Pilih barang bernama Connector RJ45')
            ->expectsOutputToContain('Baris 2: baru | abc123 | SUS tidak lengkap (butir 1, 8, 9 kosong)')
            ->expectsOutputToContain('Ringkasan: 1 baru, 0 sudah diimpor, 0 ganda, 0 galat.')
            ->expectsOutputToContain('Pratinjau saja')
            ->assertSuccessful();

        expect(SurveyResponse::count())->toBe(0);
    });

    it('memasukkan respons dengan sumber tally, jawaban apa adanya, dan skor SUS null bila butir tidak lengkap', function () {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally()]))])
            ->expectsOutputToContain('1 respons dimasukkan.')->assertSuccessful();

        $respons = SurveyResponse::sole();
        expect($respons->only(['sumber', 'peran_akun', 'user_id', 'skor_sus', 'nps', 'perangkat', 'hasil_uji', 'misi_selesai', 'misi_total', 'tally_submission_id']))->toBe([
            'sumber' => 'tally', 'peran_akun' => 'siswa', 'user_id' => null, 'skor_sus' => null, 'nps' => 8, 'perangkat' => 'laptop',
            'hasil_uji' => 'bantuan', 'misi_selesai' => 4, 'misi_total' => 5, 'tally_submission_id' => 'abc123',
        ])
            ->and($respons->created_at->utc()->format('Y-m-d H:i:s'))->toBe('2026-12-02 03:15:20')
            ->and($respons->identitas)->toEqual(['nama' => 'Ucup', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK', 'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 2'])
            ->and($respons->jawaban['pengalaman'])->toBe('Pernah.')
            ->and($respons->jawaban['pencatatan'])->toBe(['Ditulis di buku atau kertas.', 'Lewat pesan WhatsApp'])
            ->and($respons->jawaban['bingung_langkah'])->toBe("Tombol tambah waktu\nsulit dicari")
            ->and($respons->jawaban['sus2'])->toBe(2)
            ->and($respons->jawaban)->not->toHaveKeys(['sus1', 'sus8', 'sus9', 'kampus'])
            ->and($respons->kolomLain())->toBe(['Pilih barang bernama Connector RJ45' => 'Connector RJ45'])
            ->and(AuditLog::where('action', 'survei.tally_diimpor')->sole()->after_data)->toMatchArray(['dimasukkan' => 1]);
    });

    it('menghitung skor SUS dari baris Tally yang memuat 10 butir', function () {
        $judul = array_column(BankSurvei::pertanyaan(), 'kolom', 'kunci');
        // Butir 1-10: 4, 2, 5, 1, 4, 2, 5, 1, 4, 2. Ganjil: 3+4+3+4+3, genap: 3+4+3+4+3, (17+17) x 2,5 = 85.
        $baris = barisTally([
            $judul['sus1'] => '4', $judul['sus2'] => '2', $judul['sus3'] => '5', $judul['sus4'] => '1', $judul['sus5'] => '4',
            $judul['sus6'] => '2', $judul['sus7'] => '5', $judul['sus8'] => '1', $judul['sus9'] => '4', $judul['sus10'] => '2',
        ]);

        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([$baris]))])
            ->expectsOutputToContain('Baris 2: baru | abc123 | SUS 85')->assertSuccessful();

        expect(SurveyResponse::sole()->skor_sus)->toBe(85.0);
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

    it('memakai kolom per pilihan bila kolom gabungannya tidak ada', function () {
        $kolom = array_values(array_diff(KOLOM_TALLY, ['Bagaimana peminjaman itu biasanya dicatat']));
        $kolom[] = 'Bagaimana peminjaman itu biasanya dicatat (Lewat spreadsheet)';
        $kolom[] = 'Bagaimana peminjaman itu biasanya dicatat (Tidak dicatat)';
        $baris = barisTally([
            'Bagaimana peminjaman itu biasanya dicatat (Lewat spreadsheet)' => 'true',
            'Bagaimana peminjaman itu biasanya dicatat (Tidak dicatat)' => 'false',
        ]);

        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([$baris], $kolom))])->assertSuccessful();

        expect(SurveyResponse::sole()->jawaban['pencatatan'])->toBe(['Lewat spreadsheet']);
    });

    it('menyimpan nilai skala yang bukan angka di kolom lain dan memperingatkannya', function () {
        $this->artisan('pikat:impor-survei-tally', ['berkas' => berkasTally(csvTally([barisTally(['Saya merasa aplikasi ini mudah digunakan.' => 'Setuju'])]))])
            ->expectsOutputToContain('peringatan: "Setuju" di kolom Saya merasa aplikasi ini mudah digunakan. bukan angka 1 sampai 5')
            ->assertSuccessful();

        expect(SurveyResponse::sole()->jawaban)->not->toHaveKey('sus3')
            ->and(SurveyResponse::sole()->kolomLain())->toHaveKey('Saya merasa aplikasi ini mudah digunakan.', 'Setuju');
    });
});

describe('ekspor CSV', function () {
    it('memakai kolom Tally ditambah skor_sus', function () {
        $judul = EksporSurvei::judul();

        expect(array_slice($judul, 0, 3))->toBe(['Submission ID', 'Respondent ID', 'Submitted at'])
            ->and(array_slice($judul, -5))->toBe(['sumber', 'peran', 'misi_selesai', 'misi_total', 'skor_sus'])
            ->and($judul)->toContain('Aktivitas Utama Saat Ini', 'Bagaimana peminjaman itu biasanya dicatat', 'Langkah Mana yang membingungkan',
                'Informasi ketersediaan barang membantu saya sebelum mengajukan peminjaman', 'Apakah ada Fitur yang ingin Anda tambahkan?')
            ->and($judul)->not->toContain('Apakah Anda bersedia mengisi survei evaluasi PIKAT?');

        // Setiap kolom Tally dikenali lagi oleh impor, jadi ekspor bisa digabung dengan data lama.
        foreach (KOLOM_TALLY as $kolom) {
            if (! str_contains($kolom, 'RJ45')) {
                expect(array_map(fn (string $nama) => ImporSurveiTally::normal($nama), $judul))
                    ->toContain(ImporSurveiTally::normal($kolom));
            }
        }
    });

    it('menulis jawaban dengan pilihan banyak digabung koma dan isian rumus diberi petik', function () {
        respons([
            'identitas' => ['nama' => '=HYPERLINK("x")', 'aktivitas' => 'Sekolah', 'jenjang' => 'Lainnya', 'jenjang_lainnya' => 'Paket C'],
            'jawaban' => ['pencatatan' => ['Lewat spreadsheet', 'Tidak dicatat'], 'sus1' => 4, 'kelebihan' => "Cepat\ndan jelas"],
            'skor_sus' => 72.5, 'misi_selesai' => 2, 'misi_total' => 5,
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
            ->and($sel['Bagaimana peminjaman itu biasanya dicatat'])->toBe('Lewat spreadsheet, Tidak dicatat')
            ->and($sel['Saya rasa saya akan sering menggunakan aplikasi ini.'])->toBe('4')
            ->and($sel['Menurut Anda, apa kelebihan utama PIKAT?'])->toBe("Cepat\ndan jelas")
            ->and($sel['sumber'])->toBe('demo')
            ->and($sel['peran'])->toBe('siswa')
            ->and($sel['misi_selesai'])->toBe('2')
            ->and($sel['skor_sus'])->toBe('72.5')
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
        // SUS 85, 50, kosong. NPS 9, 10, 6, 7: 2 promotor, 1 detraktor dari 4 = 25. Hasil: 2 sendiri dari 3.
        respons(['skor_sus' => 85.0, 'nps' => 9, 'hasil_uji' => 'sendiri', 'jawaban' => ['manfaat1' => 5, 'manfaat2' => 4]]);
        respons(['skor_sus' => 50.0, 'nps' => 10, 'hasil_uji' => 'sendiri', 'jawaban' => ['manfaat1' => 4, 'manfaat2' => 2]]);
        respons(['sumber' => 'tally', 'tally_submission_id' => 't1', 'nps' => 6, 'hasil_uji' => 'bantuan', 'jawaban' => ['manfaat1' => 3],
            'created_at' => now()->subDays(10)]);
        respons(['sumber' => 'tally', 'tally_submission_id' => 't2', 'peran_akun' => null, 'nps' => 7, 'created_at' => now()->subDays(10)]);
    });

    it('menghitung ringkasan yang sama dengan hitungan manual', function () {
        $r = RingkasanSurvei::hitung(SurveyResponse::query());

        expect($r['jumlah'])->toBe(4)
            ->and($r['sus'])->toBe(67.5)->and($r['sus_n'])->toBe(2)->and($r['predikat'])->toBe('Di bawah rata-rata')
            ->and($r['nps'])->toBe(25)->and($r['promotor'])->toBe(2)->and($r['detraktor'])->toBe(1)
            ->and($r['sendiri'])->toBe(66.7)->and($r['hasil_n'])->toBe(3)
            ->and($r['manfaat'][0])->toMatchArray(['kunci' => 'manfaat1', 'rata' => 4.0, 'n' => 3])
            ->and($r['manfaat'][1])->toMatchArray(['rata' => 3.0, 'n' => 2])
            ->and($r['manfaat'][2])->toMatchArray(['rata' => null, 'n' => 0]);
    });

    it('menampilkan ringkasan dan menyaringnya per sumber dan tanggal', function () {
        $halaman = Livewire::actingAs($this->admin)->test(Masukan::class)
            ->assertSeeHtml('data-angka="jumlah">4<')
            ->assertSeeHtml('data-angka="sus">67,5<')
            ->assertSeeHtml('data-angka="nps">25<')
            ->assertSeeHtml('data-angka="sendiri">66,7%<')
            ->assertSee('Di bawah rata-rata');

        $halaman->filterTable('sumber', ['tally'])
            ->assertSeeHtml('data-angka="jumlah">2<')
            ->assertSeeHtml('data-angka="sus">-<')
            ->assertSeeHtml('data-angka="nps">-50<');

        $halaman->resetTableFilters()->filterTable('tanggal', ['dari' => now('Asia/Jakarta')->subDay()->toDateString()])
            ->assertSeeHtml('data-angka="jumlah">2<')
            ->assertSeeHtml('data-angka="nps">100<');
    });

    it('menampilkan tabel respons dan detail jawaban dengan teks pertanyaannya', function () {
        $isi = respons([
            'identitas' => ['nama' => 'Dewi', 'aktivitas' => 'Kuliah', 'kampus' => 'Polban'],
            'jawaban' => ['pencatatan' => ['Lewat spreadsheet'], 'sus3' => 4, 'kelebihan' => "Cepat\n<b>jelas</b>", BankSurvei::LAIN => ['Kolom lama' => 'nilai lama']],
            'skor_sus' => 72.5, 'hasil_uji' => 'gagal',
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
            ->toContain('Lewat spreadsheet')
            ->toContain("Cepat\n&lt;b&gt;jelas&lt;/b&gt;")
            ->toContain('Kolom Tally lain')
            ->toContain('nilai lama')
            ->toContain('Tidak dijawab')
            ->toContain('72,5 (Di atas rata-rata)')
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
