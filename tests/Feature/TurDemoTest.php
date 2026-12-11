<?php

use App\Enums\RoleName;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\TurDemo;
use App\Models\Asset;
use App\Models\User;
use Filament\Actions\View\ActionsRenderHook;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Tur terpandu demo (P34). Gerbangnya sama dengan panel Misi demo: hanya APP_ENV=demo, untuk siswa, toolman, dan kaprog.
 * Di luar itu tidak ada skrip, gaya, data, sambutan, maupun penanda data-tour di halaman.
 */

const HALAMAN_TUR = [
    'siswa' => [RoleName::Student, '/siswa/katalog'],
    'toolman' => [RoleName::Toolman, '/admin/meja'],
    'kaprog' => [RoleName::Kaprog, '/admin/ringkasan'],
    'admin' => [RoleName::Admin, '/admin/meja'],
];

/** Semua penanda yang mungkin dirender. Tes di bawah memastikan tiap sasaran tur ada di daftar ini dan di kodenya. */
const PENANDA_TUR = [
    'nav-katalog', 'nav-pinjaman', 'nav-meja', 'nav-ringkasan', 'nav-tindak-lanjut',
    'tab-pinjam', 'tab-minta', 'cari-barang', 'aksi-pinjam', 'aksi-minta',
    'aksi-ajukan-pinjaman', 'jendela-ajukan', 'aksi-ajukan-permintaan', 'jendela-minta', 'status-pinjaman',
    'antrean-sanksi', 'aksi-tinjau', 'jendela-tinjau', 'aksi-serahkan', 'jendela-serahkan',
    'aksi-terima', 'jendela-terima', 'aksi-periksa', 'jendela-periksa',
    'ringkasan-angka', 'aksi-lihat', 'kasus-ringkasan', 'aksi-kirim-pesan', 'jendela-kirim-pesan',
];

beforeEach(function () {
    $this->lingkungan = fn (string $env) => $this->app['env'] = $env;
    $this->buka = fn (RoleName $role, string $url) => $this->actingAs(User::factory()->role($role)->create())->get($url)->assertOk();
});

it('tidak memuat aset, data, sambutan, atau penanda tur di luar demo', function (string $env, string $peran) {
    ($this->lingkungan)($env);
    [$role, $url] = HALAMAN_TUR[$peran];

    ($this->buka)($role, $url)
        ->assertDontSee('pikat-tur', false)
        ->assertDontSee('data-tour', false)
        ->assertDontSee('data-tur-sambutan', false)
        ->assertDontSee('Selamat datang di demo PIKAT')
        ->assertDontSee('Ulangi tur');
})->with(['production', 'local', 'testing'])->with(array_keys(HALAMAN_TUR));

it('memuat tur di demo untuk siswa, toolman, dan kaprog', function (string $peran, string $nav) {
    ($this->lingkungan)('demo');
    [$role, $url] = HALAMAN_TUR[$peran];

    ($this->buka)($role, $url)
        ->assertSee('id="pikat-tur-data"', false)
        ->assertSee('/build/assets/pikat-tur-', false)
        ->assertSee('data-tur-sambutan', false)
        ->assertSee('Selamat datang di demo PIKAT')
        ->assertSee('Kamu masuk sebagai <strong>'.TurDemo::PERAN[$peran].'</strong>', false)
        ->assertSee('Mulai tur')
        ->assertSee('Lewati, saya coba sendiri')
        ->assertSee('Ulangi tur')
        ->assertSee('data-tour="'.$nav.'"', false)
        // Dibundel Vite, tanpa CDN.
        ->assertDontSee('cdn.jsdelivr', false)
        ->assertDontSee('unpkg.com', false)
        ->assertDontSee('cdnjs', false);
})->with([['siswa', 'nav-katalog'], ['toolman', 'nav-meja'], ['kaprog', 'nav-ringkasan']]);

it('tidak memuat tur untuk admin, bahkan di demo', function (string $url) {
    ($this->lingkungan)('demo');

    ($this->buka)(RoleName::Admin, $url)
        ->assertDontSee('pikat-tur', false)
        ->assertDontSee('data-tour', false);
})->with(['/admin/meja', '/admin/ringkasan', '/admin/tindak-lanjut']);

it('tidak memuat tur di halaman login', function (string $url) {
    ($this->lingkungan)('demo');

    $this->get($url)->assertOk()->assertDontSee('pikat-tur', false)->assertDontSee('data-tour', false);
})->with(['/siswa/login', '/admin/login']);

it('menyorot simpul alur milik peran yang sedang dipakai', function (string $peran, int $jumlah) {
    ($this->lingkungan)('demo');
    [$role, $url] = HALAMAN_TUR[$peran];

    $html = ($this->buka)($role, $url)->getContent();

    expect(substr_count($html, 'pikat-alur-satu is-peran'))->toBe($jumlah)
        ->and(substr_count($html, 'data-tur-simpul'))->toBe(6);
})->with([['siswa', 2], ['toolman', 4], ['kaprog', 1]]);

it('memasang penanda tur pada halaman siswa', function () {
    ($this->lingkungan)('demo');
    $this->seed();
    $siswa = User::firstWhere('username', 'siswa');
    $siswa->forceFill(['must_change_password' => false])->save();

    $this->actingAs($siswa)->get('/siswa/katalog')->assertOk()
        ->assertSee('data-tour="nav-katalog"', false)
        ->assertSee('data-tour="nav-pinjaman"', false)
        ->assertSee('data-tour="tab-pinjam"', false)
        ->assertSee('data-tour="tab-minta"', false)
        ->assertSee('data-tour="cari-barang"', false)
        ->assertSee('data-tour="aksi-pinjam"', false);
});

it('memasang penanda tur pada antrean dan tombol Toolman', function () {
    $this->seed();
    User::query()->update(['must_change_password' => false]);
    $siswa = User::firstWhere('username', 'siswa');
    $unit = Asset::firstWhere('inventory_number', 'DEMO-015');

    // Pengajuan dibuat di luar demo; penanda hanya diperiksa di halaman Toolman.
    Filament::setCurrentPanel('student');
    $this->actingAs($siswa);
    Livewire::test(Katalog::class)
        ->call('tambah', $unit->catalog_item_id)
        ->callAction('ajukan', ['purpose' => 'Praktik', 'requested_due_at' => now('Asia/Jakarta')->addDays(2)->format('Y-m-d H:i')])
        ->assertHasNoFormErrors();

    ($this->lingkungan)('demo');
    $html = $this->actingAs(User::firstWhere('username', 'toolman'))->get('/admin/meja')->assertOk()->getContent();

    foreach (['antrean-persetujuan', 'antrean-siap-diambil', 'antrean-dipinjam', 'antrean-pemeriksaan', 'antrean-rusak', 'antrean-sanksi', 'aksi-tinjau'] as $penanda) {
        expect($html)->toContain('data-tour="'.$penanda.'"');
    }
});

it('menaruh petunjuk langkah tur di dalam jendela aksi hanya di demo', function (string $env, bool $tampil) {
    $this->seed();
    $siswa = User::firstWhere('username', 'siswa');
    $siswa->forceFill(['must_change_password' => false])->save();
    $unit = Asset::firstWhere('inventory_number', 'DEMO-015');

    ($this->lingkungan)($env);
    Filament::setCurrentPanel('student');
    $this->actingAs($siswa);

    // Modal aksi Filament dirender terpisah dari HTML halaman; yang diuji adalah aksi asli Katalog dan isi render hook-nya.
    // Render hook panel baru terdaftar saat panel di-boot, seperti pada request sungguhan.
    Filament::bootCurrentPanel();
    $aksi = Livewire::test(Katalog::class)
        ->call('tambah', $unit->catalog_item_id)
        ->mountAction('ajukan')
        ->instance()
        ->getMountedAction();
    $isi = FilamentView::renderHook(ActionsRenderHook::MODAL_CUSTOM_CONTENT_BEFORE, data: ['action' => $aksi])->toHtml();

    if ($tampil) {
        expect($aksi->getExtraModalWindowAttributes())->toBe(['data-tour' => 'jendela-ajukan'])
            ->and($isi)->toContain('data-tur-petunjuk="jendela-ajukan"')
            ->and($isi)->toContain('Langkah tur:')
            ->and($isi)->toContain('<span class="pikat-misi-chip">Ajukan</span>');
    } else {
        expect($aksi->getExtraModalWindowAttributes())->toBe([])
            ->and($isi)->not->toContain('data-tur-petunjuk')
            ->and($isi)->not->toContain('Langkah tur:');
    }
})->with([['demo', true], ['production', false], ['local', false]]);

it('memasang penanda pada keempat angka Ringkasan', function () {
    ($this->lingkungan)('demo');

    $html = ($this->buka)(RoleName::Kaprog, '/admin/ringkasan')->getContent();

    expect(substr_count($html, 'data-tour="ringkasan-angka"'))->toBe(4)
        ->and($html)->toContain('data-tour="nav-tindak-lanjut"');
});

it('menyusun langkah tur yang konsisten dengan misi', function (string $peran) {
    $langkah = config("pikat-demo.tur.{$peran}");
    $ids = array_column($langkah, 'id');
    $halaman = TurDemo::halaman($peran);
    $totalMisi = count(config("pikat-demo.misi.{$peran}.langkah"));

    expect($ids)->toHaveCount(count(array_unique($ids)));

    foreach ($langkah as $satu) {
        expect($satu)->toHaveKeys(['id', 'judul', 'teks', 'maju']);

        if (isset($satu['halaman'])) {
            expect($halaman)->toHaveKey($satu['halaman']);
        }

        if (isset($satu['kembali'])) {
            expect($ids)->toContain($satu['kembali']);
        }

        if (isset($satu['sasaran'])) {
            expect(PENANDA_TUR)->toContain($satu['sasaran']);
        }

        foreach (array_filter([$satu['maju'], $satu['syarat'] ?? null], 'is_array') as $kondisi) {
            expect(array_keys($kondisi))->toHaveCount(1)
                ->and(['halaman', 'muncul', 'isi', 'aktif', 'peristiwa'])->toContain(array_key_first($kondisi));

            if (isset($kondisi['halaman'])) {
                expect($halaman)->toHaveKey($kondisi['halaman']);
            }
        }

        if ($satu['maju'] !== 'lanjut') {
            expect($satu['maju'])->toBeArray();
        }

        // Langkah jendela selalu bisa mundur bila jendelanya ditutup.
        if ($satu['jendela'] ?? false) {
            expect($satu)->toHaveKeys(['syarat', 'kembali']);
        }
    }

    // Setiap misi tercentang tepat satu kali, sesuai urutan misi.
    $misi = array_values(array_filter(array_column($langkah, 'misi'), 'is_int'));
    expect($misi)->toBe(range(0, $totalMisi - 1));
})->with(['siswa', 'toolman', 'kaprog']);

it('memakai label antarmuka yang sama dengan misi', function () {
    $chip = function (array $teks): array {
        preg_match_all('/\[([^\[\]]+)\]/', implode(' ', $teks), $cocok);

        return array_unique($cocok[1]);
    };

    $labelMisi = $chip(collect(config('pikat-demo.misi'))->flatMap(fn (array $peran) => collect($peran['langkah'])
        ->flatMap(fn (array $satu) => [$satu['teks'], $satu['catatan'] ?? '']))->all());
    $labelTur = $chip(collect(config('pikat-demo.tur'))->flatten(1)
        ->flatMap(fn (array $satu) => [$satu['teks'], $satu['catatan'] ?? '', $satu['kosong'] ?? ''])->all());

    expect(array_values(array_diff($labelTur, $labelMisi)))->toBe([]);
});

it('menaruh setiap penanda tur di kode aplikasi', function () {
    $kode = collect([app_path(), resource_path('views')])
        ->flatMap(fn (string $folder) => iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS))))
        ->filter(fn (SplFileInfo $berkas) => str_ends_with($berkas->getFilename(), '.php'))
        ->map(fn (SplFileInfo $berkas) => file_get_contents($berkas->getPathname()))
        ->implode("\n");

    foreach (PENANDA_TUR as $penanda) {
        // Antrean ditandai dari nama kelas widget (antrean-...); sisanya ditulis apa adanya.
        $dicari = str_starts_with($penanda, 'antrean-') ? 'class Antrean'.Str::studly(Str::after($penanda, 'antrean-')).' ' : "'{$penanda}'";
        expect($kode)->toContain($dicari);
    }
});

it('meng-escape teks langkah dan mengubah kurung siku menjadi chip', function () {
    config(['pikat-demo.tur.siswa' => [
        ['id' => 'a', 'judul' => 'Uji', 'teks' => 'Tekan [Pinjam] <b>sekarang</b>.', 'maju' => 'lanjut', 'misi' => 0],
    ]]);

    $data = TurDemo::data('siswa', null);

    expect($data['langkah'][0]['teks'])->toBe('Tekan <span class="pikat-misi-chip">Pinjam</span> &lt;b&gt;sekarang&lt;/b&gt;.')
        ->and($data['langkah'][0])->not->toHaveKey('catatan')
        ->and($data['label'])->toBe('Siswa')
        ->and($data['halaman'])->toHaveKeys(['katalog', 'pinjaman']);
});

it('menulis data tur tanpa tag yang bisa menutup elemen script', function () {
    ($this->lingkungan)('demo');
    config(['pikat-demo.tur.siswa.0.teks' => 'Buka </script><script>alert(1)</script> [Katalog].']);

    ($this->buka)(RoleName::Student, '/siswa/katalog')
        ->assertDontSee('</script><script>alert(1)', false);
});

it('menjalankan tur tanpa timer, menyimpan keadaan per peran, dan memakai pustaka dari npm', function () {
    $js = file_get_contents(resource_path('js/pikat-tur.js'));
    $paket = json_decode(file_get_contents(base_path('package.json')), true);

    expect($js)->toContain("'pikat-demo-tur:' + data.peran")
        ->toContain("from 'driver.js'")
        ->toContain("from 'gsap'")
        ->toContain('pikat-misi-centang')
        ->toContain('prefers-reduced-motion')
        ->not->toContain('setTimeout')
        ->not->toContain('setInterval')
        ->not->toContain('http')
        ->and($paket['dependencies'])->toHaveKeys(['gsap', 'driver.js']);
});
