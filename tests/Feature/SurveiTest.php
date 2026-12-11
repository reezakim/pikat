<?php

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\IsiSurveiSiswa;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\MasukanBaru;
use App\Support\Survei\BankSurvei;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

pest()->group('survei-aktif');

/** Jawaban lengkap yang sah untuk responden bersekolah. */
function jawabanSurvei(array $ubah = []): array
{
    return array_merge([
        'persetujuan' => 'Bersedia',
        'nama' => 'Rina',
        'aktivitas' => 'Sekolah',
        'jenjang' => 'SMK',
        'sekolah' => 'SMKN 1 Katapang',
        'kelas' => 'XI TKJ 1',
        'perangkat' => 'HP',
        'hasil' => 'Berhasil coba sendiri',
        'bingung' => 'Tidak ada',
        'kemudahan1' => 4, 'kemudahan2' => 2, 'kemudahan3' => 5, 'kemudahan4' => 1,
        'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 4, 'manfaat4' => 3, 'manfaat5' => 5, 'manfaat6' => 4,
        'kritik_saran' => "Status pinjaman jelas.\nTambah pengingat sebelum jatuh tempo.",
    ], $ubah);
}

beforeEach(function () {
    $this->siswa = User::factory()->role(RoleName::Student)->create();
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->isi = fn (?User $akun = null, string $halaman = IsiSurveiSiswa::class) => Livewire::actingAs($akun ?? $this->siswa)->test($halaman);
});

it('memuat pertanyaan yang dipangkas pemilik: tanpa pengalaman meminjam, SUS lengkap, NPS, dan cek perhatian', function () {
    $pertanyaan = collect(BankSurvei::pertanyaan());
    $judul = $pertanyaan->pluck('judul')->implode(' ');

    expect($pertanyaan->where('bagian', 4)->pluck('kunci')->all())->toBe(BankSurvei::KEMUDAHAN)
        ->and($pertanyaan->where('bagian', 5)->pluck('kunci')->all())->toBe(BankSurvei::MANFAAT)
        ->and($pertanyaan->where('negatif', true)->pluck('kunci')->all())->toBe(['kemudahan2', 'kemudahan4'])
        ->and($pertanyaan->where('bagian', 6)->pluck('kunci')->all())->toBe(['kritik_saran'])
        ->and($pertanyaan->last())->toMatchArray(['kunci' => 'kritik_saran', 'jenis' => 'paragraf', 'wajib' => true])
        ->and($pertanyaan->pluck('jenis')->unique()->sort()->values()->all())->toBe(['paragraf', 'pilihan', 'skala', 'teks'])
        ->and(array_values(BankSurvei::BAGIAN))->not->toContain('Pengalaman meminjam');

    foreach ([
        'RJ45',
        'Saya rasa saya akan sering menggunakan aplikasi ini.',
        'Saya merasa aplikasi ini terlalu rumit.',
        'ketidakkonsistenan',
        'sangat merepotkan',
        'sangat percaya diri',
        'cepat belajar',
        'Pengelompokan barang',
        'merekomendasikan',
        'meminjam barang',
    ] as $dihapus) {
        expect($judul)->not->toContain($dihapus);
    }
});

it('menyimpan respons lengkap dengan kolom turunan yang dihitung server', function () {
    $this->app['env'] = 'demo';

    ($this->isi)()->call('kirim', jawabanSurvei(), '')->assertReturned(['ok' => true])
        ->assertSet('terkirim', true)
        ->assertSee('Terima kasih, jawaban Anda sudah tersimpan')
        ->assertSee('Masukan Anda membantu kami memperbaiki PIKAT.')
        ->assertDontSee('Skor SUS')
        ->assertSee('Keluar dan coba peran lain')
        ->assertSee('Toolman atau Kaprog');

    $respons = SurveyResponse::sole();
    expect($respons->only(['sumber', 'peran_akun', 'user_id', 'perangkat', 'hasil_uji', 'versi_aplikasi']))->toBe([
        'sumber' => 'demo', 'peran_akun' => 'siswa', 'user_id' => $this->siswa->id,
        'perangkat' => 'hp', 'hasil_uji' => 'sendiri', 'versi_aplikasi' => config('pikat.versi'),
    ])
        ->and($respons->identitas)->toEqual(['nama' => 'Rina', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK', 'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 1'])
        ->and($respons->jawaban)->not->toHaveKeys(['persetujuan', 'nama', 'kampus'])
        ->and($respons->jawaban['kemudahan2'])->toBe(2)
        ->and($respons->jawaban['kritik_saran'])->toBe("Status pinjaman jelas.\nTambah pengingat sebelum jatuh tempo.")
        ->and(DB::getSchemaBuilder()->getColumnListing('survey_responses'))->not->toContain('skor_sus')->not->toContain('nps');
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
        ->and($notifikasi->first()->data['body'])->toBe('Survei evaluasi diisi dari akun Siswa, hasil uji coba: berhasil sendiri.')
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
        ['nama', null, 'Pertanyaan ini wajib dijawab.'],
        ['nama', '   ', 'Pertanyaan ini wajib dijawab.'],
        ['sekolah', '   ', 'Pertanyaan ini wajib dijawab.'],
        ['hasil', 'Berhasil sekali', 'Pilih salah satu jawaban yang tersedia.'],
        ['perangkat', 'Tablet', 'Pilih salah satu jawaban yang tersedia.'],
        ['kemudahan3', null, 'Pilih salah satu jawaban.'],
        ['kemudahan3', 6, 'Pilih salah satu angka.'],
        ['manfaat6', 0, 'Pilih salah satu angka.'],
        ['kritik_saran', '', 'Pertanyaan ini wajib dijawab.'],
        ['kritik_saran', '   ', 'Pertanyaan ini wajib dijawab.'],
        ['kritik_saran', str_repeat('a', 2001), 'Jawaban terlalu panjang (paling banyak 2000 karakter).'],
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
        ($this->isi)()->call('kirim', jawabanSurvei(['jenjang' => 'Lainnya', 'bingung' => 'Ada']), '')
            ->assertReturned(fn (array $hasil): bool => array_keys($hasil['galat']) === ['jenjang', 'bingung_langkah']
                && $hasil['galat']['jenjang'] === 'Tuliskan jawaban lainnya.');
    });

    it('menerima angka skala dari browser sebagai teks', function () {
        ($this->isi)()->call('kirim', jawabanSurvei(['kemudahan1' => '4', 'manfaat1' => '1']), '')->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->jawaban['kemudahan1'])->toBe(4)->and(SurveyResponse::sole()->jawaban['manfaat1'])->toBe(1);
    });

    it('membuang kunci yang tidak dikenal, termasuk pertanyaan yang sudah dihapus', function () {
        $dihapus = ['skor_sus' => 100, 'ip' => '1.2.3.4', 'sus1' => 5, 'nps' => 10, 'pengalaman' => 'Pernah.', 'kelebihan' => 'x', 'fitur' => 'y'];
        ($this->isi)()->call('kirim', jawabanSurvei($dihapus), '')->assertReturned(['ok' => true]);

        expect(SurveyResponse::sole()->jawaban)->not->toHaveKeys(array_keys($dihapus));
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
            $halaman->call('kirim', jawabanSurvei(['kritik_saran' => null]), '');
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

it('mewajibkan nama dan memakai tombol panah untuk Kembali dan Lanjut', function () {
    expect(BankSurvei::perKunci()['nama']['wajib'])->toBeTrue();

    $this->actingAs($this->siswa)->get('/siswa/survei')->assertOk()
        ->assertDontSee('Boleh dikosongkan')
        ->assertDontSee('Nama boleh dikosongkan')
        ->assertSee('aria-label="Kembali"', false)
        ->assertSee("x-bind:aria-label=\"terakhir ? null : 'Lanjut'\"", false)
        ->assertSee('pikat-survei-panah', false)
        ->assertSee('Kirim jawaban')
        ->assertDontSee('>Kembali</button>', false)
        ->assertDontSee('<span x-show="!terakhir">Lanjut</span>', false);
});
