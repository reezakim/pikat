<?php

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\IsiSurveiSiswa;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\MasukanBaru;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\Sus;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

pest()->group('survei-aktif');

/** Jawaban lengkap yang sah untuk responden bersekolah. SUS: 85 (lihat tes skor). */
function jawabanSurvei(array $ubah = []): array
{
    return array_merge([
        'persetujuan' => 'Bersedia',
        'nama' => 'Rina',
        'aktivitas' => 'Sekolah',
        'jenjang' => 'SMK',
        'sekolah' => 'SMKN 1 Katapang',
        'kelas' => 'XI TKJ 1',
        'pengalaman' => 'Pernah.',
        'pencatatan' => ['Ditulis di buku atau kertas.', 'Lewat pesan WhatsApp'],
        'masalah' => ['Lupa waktu pengembalian'],
        'barang' => 'Kabel LAN',
        'perangkat' => 'HP',
        'hasil' => 'Berhasil coba sendiri',
        'bingung' => 'Tidak ada',
        'sus1' => 4, 'sus2' => 2, 'sus3' => 5, 'sus4' => 1, 'sus5' => 4,
        'sus6' => 2, 'sus7' => 5, 'sus8' => 1, 'sus9' => 4, 'sus10' => 2,
        'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 4, 'manfaat4' => 3, 'manfaat5' => 5, 'manfaat6' => 4, 'manfaat7' => 5,
        'nps' => 9,
        'kelebihan' => "Status pinjaman jelas.\nBisa dari HP.",
        'perbaikan' => 'Tidak ada',
        'fitur' => '',
    ], $ubah);
}

beforeEach(function () {
    $this->siswa = User::factory()->role(RoleName::Student)->create();
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->isi = fn (?User $akun = null, string $halaman = IsiSurveiSiswa::class) => Livewire::actingAs($akun ?? $this->siswa)->test($halaman);
});

describe('skor SUS', function () {
    it('menghitung butir ganjil x-1, butir genap 5-x, jumlah x 2,5', function (array $nilai, ?float $skor) {
        expect(Sus::skor($nilai))->toBe($skor);
    })->with([
        'contoh jawabanSurvei' => [[4, 2, 5, 1, 4, 2, 5, 1, 4, 2], 85.0],
        'semua netral' => [[3, 3, 3, 3, 3, 3, 3, 3, 3, 3], 50.0],
        'terbaik' => [[5, 1, 5, 1, 5, 1, 5, 1, 5, 1], 100.0],
        'terburuk' => [[1, 5, 1, 5, 1, 5, 1, 5, 1, 5], 0.0],
        'semua 4' => [[4, 4, 4, 4, 4, 4, 4, 4, 4, 4], 50.0],
        'campuran' => [[4, 1, 4, 2, 3, 2, 4, 2, 3, 3], 70.0],
        'butir kurang' => [[4, 2, 5, 1, 4, 2, 5], null],
        'butir kosong' => [[4, 2, 5, 1, 4, 2, 5, null, 4, 2], null],
        'di luar skala' => [[6, 2, 5, 1, 4, 2, 5, 1, 4, 2], null],
    ]);

    it('memberi predikat terhadap patokan 68', function (float $skor, string $predikat) {
        expect(Sus::predikat($skor))->toBe($predikat);
    })->with([[68.1, 'Di atas rata-rata'], [70.0, 'Di atas rata-rata'], [68.0, 'Tepat rata-rata'], [67.5, 'Di bawah rata-rata']]);

    it('memuat 10 butir SUS dalam urutan baku dan butir Tally apa adanya', function () {
        $judul = array_column(BankSurvei::pertanyaan(), 'judul', 'kunci');

        expect(array_map(fn (string $kunci): string => $judul[$kunci], BankSurvei::SUS))->toHaveCount(10)
            ->and($judul['sus2'])->toBe('Saya merasa aplikasi ini terlalu rumit.')
            ->and($judul['sus10'])->toBe('Saya perlu mempelajari banyak hal sebelum dapat menggunakan aplikasi ini.')
            ->and(collect(BankSurvei::pertanyaan())->pluck('judul')->implode(' '))->not->toContain('RJ45');
    });
});

it('menyimpan respons lengkap dengan kolom turunan yang dihitung server', function () {
    $this->app['env'] = 'demo';

    ($this->isi)()->call('kirim', jawabanSurvei(), '')->assertReturned(['ok' => true])
        ->assertSet('terkirim', true)->assertSet('skor', 85.0)
        ->assertSee('Terima kasih, jawaban Anda sudah tersimpan')
        ->assertSee('85')
        ->assertSee('Di atas rata-rata')
        ->assertSee('Keluar dan coba peran lain')
        ->assertSee('Toolman atau Kaprog');

    $respons = SurveyResponse::sole();
    expect($respons->only(['sumber', 'peran_akun', 'user_id', 'skor_sus', 'nps', 'perangkat', 'hasil_uji', 'versi_aplikasi']))->toBe([
        'sumber' => 'demo', 'peran_akun' => 'siswa', 'user_id' => $this->siswa->id, 'skor_sus' => 85.0, 'nps' => 9,
        'perangkat' => 'hp', 'hasil_uji' => 'sendiri', 'versi_aplikasi' => config('pikat.versi'),
    ])
        ->and($respons->identitas)->toEqual(['nama' => 'Rina', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK', 'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 1'])
        ->and($respons->jawaban)->not->toHaveKeys(['persetujuan', 'nama', 'fitur', 'kampus'])
        ->and($respons->jawaban['pencatatan'])->toBe(['Ditulis di buku atau kertas.', 'Lewat pesan WhatsApp'])
        ->and($respons->jawaban['kelebihan'])->toBe("Status pinjaman jelas.\nBisa dari HP.");
});

it('mengisi akun yang dipakai dari peran login, bukan dari jawaban', function (RoleName $role, string $peran) {
    ($this->isi)(User::factory()->role($role)->create(), IsiSurveiPetugas::class)
        ->call('kirim', jawabanSurvei(['peran' => 'siswa', 'peran_akun' => 'siswa']), '')->assertReturned(['ok' => true]);

    expect(SurveyResponse::sole()->peran_akun)->toBe($peran)
        ->and(SurveyResponse::sole()->sumber)->toBe('sekolah');
})->with([[RoleName::Toolman, 'toolman'], [RoleName::Kaprog, 'kaprog']]);

it('tidak menyimpan IP atau user agent', function () {
    ($this->isi)()->call('kirim', jawabanSurvei(), '');

    $kolom = DB::getSchemaBuilder()->getColumnListing('survey_responses');
    $baris = json_encode(DB::table('survey_responses')->first());

    expect($kolom)->not->toContain('ip_address')->not->toContain('user_agent')
        ->and($baris)->not->toContain('127.0.0.1')->not->toContain('Symfony');
});

it('memberi tahu Admin setiap ada respons baru', function () {
    $adminLain = User::factory()->role(RoleName::Admin)->create();
    $toolman = User::factory()->role(RoleName::Toolman)->create();

    ($this->isi)()->call('kirim', jawabanSurvei(), '');

    $notifikasi = DatabaseNotification::query()->where('type', MasukanBaru::class)->get();
    expect($notifikasi->pluck('notifiable_id')->sort()->values()->all())->toBe([$this->admin->id, $adminLain->id])
        ->and($notifikasi->first()->data['title'])->toBe('Masukan baru')
        ->and($notifikasi->first()->data['body'])->toBe('Survei evaluasi diisi dari akun Siswa, skor SUS 85.')
        ->and($notifikasi->first()->data['body'])->not->toContain('Rina')
        ->and(json_encode($notifikasi->first()->data['actions']))->toContain('tableAction=lihat')
        ->and($toolman->notifications()->count())->toBe(0);
});

describe('validasi', function () {
    it('menolak jawaban wajib yang kosong dengan kunci pertanyaannya', function (string $kunci, mixed $nilai, string $pesan) {
        ($this->isi)()->call('kirim', jawabanSurvei([$kunci => $nilai]), '')
            ->assertReturned(fn (array $hasil): bool => ($hasil['galat'][$kunci] ?? null) === $pesan)
            ->assertSet('terkirim', false);

        expect(SurveyResponse::count())->toBe(0);
    })->with([
        ['aktivitas', null, 'Pilih salah satu jawaban.'],
        ['sekolah', '   ', 'Pertanyaan ini wajib dijawab.'],
        ['pencatatan', [], 'Pilih minimal satu jawaban.'],
        ['hasil', 'Berhasil sekali', 'Pilih salah satu jawaban yang tersedia.'],
        ['sus3', null, 'Pilih salah satu jawaban.'],
        ['sus3', 6, 'Pilih salah satu angka.'],
        ['nps', 11, 'Pilih salah satu angka.'],
        ['kelebihan', '', 'Pertanyaan ini wajib dijawab.'],
        ['masalah', ['Barang dicuri'], 'Pilih salah satu jawaban yang tersedia.'],
        ['kelas', str_repeat('a', 151), 'Jawaban terlalu panjang (paling banyak 150 karakter).'],
    ]);

    it('tidak menyimpan apa pun bila responden tidak bersedia', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['persetujuan' => BankSurvei::TIDAK_BERSEDIA]), '')
            ->assertReturned(fn (array $hasil): bool => isset($hasil['galat']['persetujuan']));

        expect(SurveyResponse::count())->toBe(0);
    });

    it('menilai pertanyaan lanjutan sesuai cabang', function () {
        // Kuliah: nama kampus dan jurusan wajib, pertanyaan sekolah dibuang walau dikirim.
        ($this->isi)()->call('kirim', jawabanSurvei(['aktivitas' => 'Kuliah']), '')
            ->assertReturned(fn (array $hasil): bool => array_keys($hasil['galat']) === ['kampus', 'jurusan']);

        ($this->isi)()->call('kirim', jawabanSurvei(['aktivitas' => 'Kuliah', 'kampus' => 'Politeknik', 'jurusan' => 'Informatika']), '')
            ->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->identitas)->toEqual(['nama' => 'Rina', 'aktivitas' => 'Kuliah', 'kampus' => 'Politeknik', 'jurusan' => 'Informatika']);
    });

    it('mewajibkan isian Lainnya dan langkah yang membingungkan bila dipilih', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['jenjang' => 'Lainnya', 'bingung' => 'Ada', 'perbaikan' => 'Ya, ada']), '')
            ->assertReturned(fn (array $hasil): bool => array_keys($hasil['galat']) === ['jenjang', 'bingung_langkah', 'perbaikan_saran']
                && $hasil['galat']['jenjang'] === 'Tuliskan jawaban lainnya.');
    });

    it('membuang pertanyaan pengalaman bila belum pernah meminjam', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['pengalaman' => 'Belum pernah.']), '')->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->jawaban)->not->toHaveKeys(['pencatatan', 'masalah', 'barang']);
    });

    it('menerima angka skala dari browser sebagai teks', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['sus1' => '4', 'nps' => '0']), '')->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->jawaban['sus1'])->toBe(4)->and(SurveyResponse::sole()->nps)->toBe(0);
    });

    it('membuang kunci yang tidak dikenal', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['skor_sus' => 100, 'ip' => '1.2.3.4']), '')->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->skor_sus)->toBe(85.0)
            ->and(SurveyResponse::sole()->jawaban)->not->toHaveKeys(['skor_sus', 'ip']);
    });
});

describe('perlindungan', function () {
    it('hanya menerima satu kiriman per sesi', function () {
        $halaman = ($this->isi)();
        $halaman->call('kirim', jawabanSurvei(), '')->assertReturned(['ok' => true]);
        $halaman->call('kirim', jawabanSurvei(), '')->assertReturned(fn (array $hasil): bool => str_contains($hasil['galat']['_'], 'sudah terkirim'));
        ($this->isi)()->assertSet('terkirim', true)->assertSee('Terima kasih, jawaban Anda sudah tersimpan')
            ->call('kirim', jawabanSurvei(), '')->assertReturned(fn (array $hasil): bool => isset($hasil['galat']['_']));

        expect(SurveyResponse::count())->toBe(1);
    });

    it('boleh mengisi lagi setelah keluar (sesi baru)', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(), '')->assertReturned(['ok' => true]);

        session()->invalidate();

        ($this->isi)()->assertSet('terkirim', false)->call('kirim', jawabanSurvei(), '')->assertReturned(['ok' => true]);
        expect(SurveyResponse::count())->toBe(2);
    });

    it('membuang kiriman yang mengisi honeypot tanpa memberi tahu pengirimnya', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(), 'https://spam.example')->assertReturned(['ok' => true])->assertSet('terkirim', true);

        expect(SurveyResponse::count())->toBe(0)->and(DatabaseNotification::count())->toBe(0);
    });

    it('membatasi jumlah kiriman per sesi', function () {
        $halaman = ($this->isi)();

        foreach (range(1, IsiSurveiSiswa::BATAS_KIRIM) as $_) {
            $halaman->call('kirim', jawabanSurvei(['nps' => null]), '');
        }

        $halaman->call('kirim', jawabanSurvei(), '')->assertReturned(fn (array $hasil): bool => str_contains($hasil['galat']['_'], 'Terlalu sering'));
        expect(SurveyResponse::count())->toBe(0);
    });

    it('menolak Admin yang memanggil kirim langsung', function () {
        Livewire::actingAs($this->admin)->test(IsiSurveiPetugas::class)->assertForbidden();
        expect(SurveyResponse::count())->toBe(0);
    });
});

describe('misi demo', function () {
    it('membawa jumlah misi dari panel Misi demo, dengan total dari config', function () {
        $this->app['env'] = 'demo';
        $total = count(config('pikat-demo.misi.siswa.langkah'));

        Livewire::withQueryParams(['misi_selesai' => '3', 'misi_total' => '99'])->actingAs($this->siswa)->test(IsiSurveiSiswa::class)
            ->assertSet('misiSelesai', 3)->assertSet('misiTotal', $total)
            ->call('kirim', jawabanSurvei(), '');

        expect(SurveyResponse::sole()->only(['misi_selesai', 'misi_total']))->toBe(['misi_selesai' => 3, 'misi_total' => $total]);
    });

    it('membatasi misi selesai ke totalnya dan mengabaikan nilai yang bukan angka', function (string $selesai, ?int $hasil) {
        $this->app['env'] = 'demo';
        $total = count(config('pikat-demo.misi.siswa.langkah'));

        Livewire::withQueryParams(['misi_selesai' => $selesai])->actingAs($this->siswa)->test(IsiSurveiSiswa::class)
            ->assertSet('misiSelesai', $hasil === -1 ? $total : $hasil);
    })->with([['999', -1], ['-1', null], ['dua', null]]);

    it('tidak mengisi misi di luar demo', function () {
        Livewire::withQueryParams(['misi_selesai' => '3', 'misi_total' => '5'])->actingAs($this->siswa)->test(IsiSurveiSiswa::class)
            ->assertSet('misiSelesai', null)->assertSet('misiTotal', null);
    });

    it('mengarahkan tombol Isi survei ke survei internal', function (RoleName $role, string $peran, string $alamat) {
        $this->app['env'] = 'demo';
        $total = count(config("pikat-demo.misi.{$peran}.langkah"));
        $tautan = url($alamat)."?misi_selesai=0&misi_total={$total}";

        $this->actingAs(User::factory()->role($role)->create())->get($role === RoleName::Student ? '/siswa/katalog' : '/admin/meja')
            ->assertOk()
            ->assertSee('href="'.e($tautan).'"', false)
            ->assertSee('Isi survei')
            ->assertDontSee('tally.so', false);
        expect(MisiDemo::tautanSurvei($peran, 0, $total))->toBe($tautan);
    })->with([[RoleName::Student, 'siswa', '/siswa/survei'], [RoleName::Toolman, 'toolman', '/admin/survei']]);
});

it('menutup laci Misi demo saat membuka survei, supaya pertanyaan tidak tertutup di HP', function () {
    $this->app['env'] = 'demo';
    $js = file_get_contents(public_path('js/pikat-misi-demo.js'));

    $this->actingAs($this->siswa)->get('/siswa/katalog')->assertOk()->assertSee('x-on:click="keSurvei()"', false);
    expect($js)->toContain("document.querySelector('[data-survei], [data-survei-selesai]')")
        ->toContain('keSurvei()');
});

it('merender satu kartu per pertanyaan tanpa pertanyaan cek perhatian', function () {
    $halaman = $this->actingAs($this->siswa)->get('/siswa/survei')->assertOk();

    foreach (BankSurvei::pertanyaan() as $p) {
        $halaman->assertSee('data-soal="'.$p['kunci'].'"', false);
    }

    $halaman->assertSee('pikat-survei.js', false)->assertSee('situs_web', false)->assertDontSee('RJ45');
});
