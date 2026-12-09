<?php

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Models\User;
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

it('membuat tautan survei dengan sumber, peran, dan jumlah misi dari config', function (string $peran) {
    ($this->lingkungan)('demo');
    [$role, $url] = HALAMAN_AWAL[$peran];
    $total = count(config("pikat-demo.misi.{$peran}.langkah"));
    $survei = config('pikat-demo.survey_url')."?sumber=demo&peran={$peran}&misi_selesai=0&misi_total={$total}";

    ($this->buka)($role, $url)
        ->assertSee('href="'.e($survei).'"', false)
        ->assertSee('target="_blank" rel="noopener"', false)
        ->assertSee('Sudah cukup mencoba? Isi survei')
        ->assertSee('Isi survei (1 menit)')
        ->assertSee("dari {$total} misi selesai")
        ->assertDontSee('tally.so/widgets', false);
})->with(['siswa', 'toolman', 'kaprog']);

it('memakai alamat survei bawaan dan menyambung query yang sudah ada', function () {
    expect(config('pikat-demo.survey_url'))->toBe('https://tally.so/r/vXyqL8')
        ->and(MisiDemo::tautanSurvei('kaprog', 2, 4))->toBe('https://tally.so/r/vXyqL8?sumber=demo&peran=kaprog&misi_selesai=2&misi_total=4');

    config(['pikat-demo.survey_url' => 'https://contoh.test/survei?kelas=xi']);
    expect(MisiDemo::tautanSurvei('siswa', 0, 5))->toBe('https://contoh.test/survei?kelas=xi&sumber=demo&peran=siswa&misi_selesai=0&misi_total=5');
});

it('menyembunyikan tombol survei bila alamatnya bukan http atau https', function (string $alamat) {
    ($this->lingkungan)('demo');
    config(['pikat-demo.survey_url' => $alamat]);

    ($this->buka)(RoleName::Student, '/siswa/katalog')
        ->assertSee(PENANDA_MISI, false)
        ->assertDontSee('Isi survei')
        ->assertDontSee('javascript:', false);
})->with(['javascript:alert(1)', '', 'tally.so/r/vXyqL8']);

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
