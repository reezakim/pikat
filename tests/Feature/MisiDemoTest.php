<?php

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Models\User;
use App\Support\Survei\GerbangSurvei;
use Illuminate\Support\Facades\DB;

const PENANDA_MISI = 'data-misi-demo';

/** Halaman awal tiap peran (PanelAccessTest). */
const HALAMAN_AWAL = [
    'siswa' => [RoleName::Student, '/siswa/katalog'],
    'toolman' => [RoleName::Toolman, '/admin/meja'],
    'kaprog' => [RoleName::Kaprog, '/admin/ringkasan'],
    'admin' => [RoleName::Admin, '/admin/meja'],
];

beforeEach(function () {
    $this->lingkungan = fn (string $env) => $this->app['env'] = $env;
    $this->buka = fn (RoleName $role, string $url) => $this->actingAs(User::factory()->role($role)->create())->get($url)->assertOk();
});

it('tidak memuat panel di luar demo, untuk peran apa pun', function (string $env, string $peran) {
    ($this->lingkungan)($env);
    [$role, $url] = HALAMAN_AWAL[$peran];

    ($this->buka)($role, $url)
        ->assertDontSee(PENANDA_MISI, false)
        ->assertDontSee('pikat-misi-demo.js', false)
        ->assertDontSee('pikat-misi-demo.css', false);
})->with(['production', 'local', 'testing'])->with(array_keys(HALAMAN_AWAL));

it('tidak menjalankan query apa pun di luar demo', function (string $env) {
    ($this->lingkungan)($env);
    $jumlah = 0;
    DB::listen(function () use (&$jumlah): void {
        $jumlah++;
    });

    expect(MisiDemo::render())->toBe('')->and($jumlah)->toBe(0);
})->with(['production', 'local', 'testing']);

it('memuat panel di demo untuk siswa, toolman, dan kaprog', function (string $peran) {
    ($this->lingkungan)('demo');
    [$role, $url] = HALAMAN_AWAL[$peran];
    $judul = config("pikat-demo.misi.{$peran}.judul");

    ($this->buka)($role, $url)
        ->assertSee(PENANDA_MISI.'="'.$peran.'"', false)
        ->assertSee($judul)
        ->assertSee('Misi demo')
        ->assertSee('aria-expanded="false"', false)
        ->assertSee('pikat-misi-demo.js', false);
})->with(['siswa', 'toolman', 'kaprog']);

it('tidak memuat panel untuk admin, bahkan di demo', function (string $url) {
    ($this->lingkungan)('demo');

    ($this->buka)(RoleName::Admin, $url)->assertDontSee(PENANDA_MISI, false);
})->with(['/admin/meja', '/admin/ringkasan']);

it('tidak memuat panel di halaman login', function (string $url) {
    ($this->lingkungan)('demo');

    $this->get($url)->assertOk()->assertDontSee(PENANDA_MISI, false);
})->with(['/siswa/login', '/admin/login']);

it('tidak memuat panel saat wajib ganti kata sandi', function (RoleName $role, string $url) {
    ($this->lingkungan)('demo');
    $user = User::factory()->role($role)->create();
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)->followingRedirects()->get($url)->assertOk()->assertDontSee(PENANDA_MISI, false);
})->with([[RoleName::Student, '/siswa/katalog'], [RoleName::Toolman, '/admin/meja']]);

it('tidak memuat panel untuk akun yang diarsipkan', function () {
    ($this->lingkungan)('demo');
    $this->actingAs(User::factory()->role(RoleName::Student)->inactive()->create());

    expect(MisiDemo::peran())->toBeNull();
});

it('membuat tautan ke survei internal dengan jumlah misi dari config', function (string $peran, string $halaman) {
    ($this->lingkungan)('demo');
    [$role, $url] = HALAMAN_AWAL[$peran];
    $total = count(config("pikat-demo.misi.{$peran}.langkah"));
    $survei = url($halaman)."?misi_selesai=0&misi_total={$total}";

    ($this->buka)($role, $url)
        ->assertSee('href="'.e($survei).'"', false)
        ->assertDontSee('target="_blank"', false)
        ->assertSee('Sudah cukup mencoba? Isi survei')
        ->assertSee("dari {$total} misi selesai")
        ->assertDontSee('tally.so', false);
})->with([['siswa', '/siswa/survei'], ['toolman', '/admin/survei'], ['kaprog', '/admin/survei']])->group('survei-aktif');

it('tidak lagi memakai PIKAT_DEMO_SURVEY_URL', function () {
    expect(config('pikat-demo'))->not->toHaveKey('survey_url')
        ->and(file_get_contents(base_path('.env.example')))->not->toContain('PIKAT_DEMO_SURVEY_URL');
});

it('menyembunyikan tombol survei bila survei mati', function () {
    ($this->lingkungan)('demo');

    ($this->buka)(RoleName::Student, '/siswa/katalog')
        ->assertSee(PENANDA_MISI, false)
        ->assertDontSee('Isi survei');
});

it('menampilkan teks dalam kurung siku sebagai chip dan meng-escape isi lainnya', function () {
    ($this->lingkungan)('demo');
    config(['pikat-demo.misi.siswa.langkah' => [
        ['teks' => 'Buka [Katalog] <b>sekarang</b>.', 'catatan' => 'Lihat [Pinjaman saya].'],
    ]]);

    ($this->buka)(RoleName::Student, '/siswa/katalog')
        ->assertSee('<span class="pikat-misi-chip">Katalog</span>', false)
        ->assertSee('Catatan: Lihat <span class="pikat-misi-chip">Pinjaman saya</span>.', false)
        ->assertSee('&lt;b&gt;sekarang&lt;/b&gt;', false)
        ->assertDontSee('<b>sekarang</b>', false)
        ->assertSee('dari 1 misi selesai');
});

it('memuat isi misi sesuai urutan dan jumlah yang disepakati', function () {
    $misi = config('pikat-demo.misi');

    expect(array_keys($misi))->toBe(['siswa', 'toolman', 'kaprog'])
        ->and(array_map(fn (array $peran): int => count($peran['langkah']), $misi))->toBe(['siswa' => 5, 'toolman' => 6, 'kaprog' => 4])
        ->and(array_column($misi, 'judul'))->toBe(['Misi Siswa', 'Misi Toolman', 'Misi Kaprog']);

    // Tidak ada langkah login: peserta sudah masuk.
    foreach ($misi as $peran) {
        foreach ($peran['langkah'] as $langkah) {
            expect(strtolower($langkah['teks']))->not->toContain('login')->not->toContain('masuk sebagai');
        }
    }
});

it('menyimpan centang di localStorage per peran, tanpa membaca database', function () {
    $js = file_get_contents(public_path('js/pikat-misi-demo.js'));

    expect($js)->toContain("'pikat-demo-misi:' + konfigurasi.peran")
        ->toContain('try {')->toContain('catch (galat)')
        ->not->toContain('fetch(')->not->toContain('$wire');
});

describe('PIKAT_FITUR_DEMO', function () {
    it('mengikuti APP_ENV bila kosong', function (string $env, bool $aktif) {
        ($this->lingkungan)($env);
        config(['pikat-demo.aktif' => null]);

        expect(MisiDemo::aktif())->toBe($aktif)
            ->and(GerbangSurvei::sumber())->toBe($aktif ? 'demo' : 'sekolah');
    })->with([['demo', true], ['production', false], ['local', false], ['testing', false]]);

    it('menyalakan panel Misi di server demo berpaket production', function (string $peran) {
        ($this->lingkungan)('production');
        config(['pikat-demo.aktif' => true]);
        [$role, $url] = HALAMAN_AWAL[$peran];

        ($this->buka)($role, $url)
            ->assertSee(PENANDA_MISI.'="'.$peran.'"', false)
            // Tur satu cerita hanya untuk akun ruang demo (P36, TurDemoTest).
            ->assertDontSee('pikat-tur-data', false)
            ->assertDontSee('data-tour=', false);

        expect(GerbangSurvei::sumber())->toBe('demo');
    })->with(['siswa', 'toolman', 'kaprog']);

    it('tetap tidak tampil untuk admin walau dinyalakan', function () {
        ($this->lingkungan)('production');
        config(['pikat-demo.aktif' => true]);

        ($this->buka)(RoleName::Admin, '/admin/meja')
            ->assertDontSee(PENANDA_MISI, false)
            ->assertDontSee('pikat-tur', false);
    });

    it('mematikan panel Misi dan tur walau APP_ENV=demo', function () {
        ($this->lingkungan)('demo');
        config(['pikat-demo.aktif' => false]);
        // Pengenalan siswa (P37) memakai gaya tur yang sama; siswa ini sudah melihatnya supaya yang diuji hanya fitur demo.
        $siswa = User::factory()->role(RoleName::Student)->create();
        $siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();

        $this->actingAs($siswa)->get('/siswa/katalog')->assertOk()
            ->assertDontSee(PENANDA_MISI, false)
            ->assertDontSee('pikat-tur', false)
            ->assertDontSee('data-tour', false);

        expect(GerbangSurvei::sumber())->toBe('sekolah');
    });

    it('membaca nilai .env sebagai true, false, atau kosong', function (?string $nilai, ?bool $hasil) {
        $lama = getenv('PIKAT_FITUR_DEMO');
        $nilai === null ? putenv('PIKAT_FITUR_DEMO') : putenv("PIKAT_FITUR_DEMO={$nilai}");
        $_ENV['PIKAT_FITUR_DEMO'] = $_SERVER['PIKAT_FITUR_DEMO'] = $nilai;

        try {
            expect((require config_path('pikat-demo.php'))['aktif'])->toBe($hasil);
        } finally {
            $lama === false ? putenv('PIKAT_FITUR_DEMO') : putenv("PIKAT_FITUR_DEMO={$lama}");
            unset($_ENV['PIKAT_FITUR_DEMO'], $_SERVER['PIKAT_FITUR_DEMO']);
        }
    })->with([['true', true], ['false', false], ['', null], [null, null]]);
});
