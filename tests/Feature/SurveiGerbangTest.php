<?php

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Models\User;

/*
 * Gerbang survei evaluasi (P33). Halaman survei didaftarkan saat panel dibangun, jadi tes dengan survei menyala
 * memakai grup "survei-aktif" (tests/TestCase.php mengatur PIKAT_SURVEI sebelum aplikasi dibuat).
 */

beforeEach(function () {
    $this->akun = fn (RoleName $role) => User::factory()->role($role)->create();
});

/** Menjalankan isi config/pikat.php dengan APP_ENV dan PIKAT_SURVEI tertentu, lalu mengembalikan env aslinya. */
function surveiBawaan(string $env, ?string $saklar): bool
{
    $asli = [getenv('APP_ENV'), getenv('PIKAT_SURVEI'), $_ENV, $_SERVER];

    foreach (['APP_ENV' => $env, 'PIKAT_SURVEI' => $saklar] as $nama => $nilai) {
        if ($nilai === null) {
            unset($_ENV[$nama], $_SERVER[$nama]);
            putenv($nama);
        } else {
            $_ENV[$nama] = $_SERVER[$nama] = $nilai;
            putenv("{$nama}={$nilai}");
        }
    }

    try {
        return (require config_path('pikat.php'))['survei']['aktif'];
    } finally {
        [$appEnv, $saklarAsli, $_ENV, $_SERVER] = $asli;
        putenv("APP_ENV={$appEnv}");
        $saklarAsli === false ? putenv('PIKAT_SURVEI') : putenv("PIKAT_SURVEI={$saklarAsli}");
    }
}

it('menyala bawaan hanya di demo, dan bisa diatur dengan PIKAT_SURVEI', function (string $env, ?string $saklar, bool $hasil) {
    expect(surveiBawaan($env, $saklar))->toBe($hasil);
})->with([
    'demo tanpa saklar' => ['demo', null, true],
    'demo, saklar kosong' => ['demo', '', true],
    'production tanpa saklar' => ['production', null, false],
    'local tanpa saklar' => ['local', null, false],
    'production dinyalakan' => ['production', 'true', true],
    'demo dimatikan' => ['demo', 'false', false],
]);

describe('saat mati', function () {
    it('tidak punya rute survei dan Masukan', function (RoleName $role, string $url) {
        $this->actingAs(($this->akun)($role))->get($url)->assertNotFound();
    })->with([
        [RoleName::Student, '/siswa/survei'],
        [RoleName::Toolman, '/admin/survei'],
        [RoleName::Kaprog, '/admin/survei'],
        [RoleName::Admin, '/admin/masukan'],
    ]);

    it('tidak menampilkan menu survei atau Masukan', function (RoleName $role, string $url) {
        $this->actingAs(($this->akun)($role))->get($url)->assertOk()
            ->assertDontSee('/survei"', false)
            ->assertDontSee('/admin/masukan', false);
    })->with([
        [RoleName::Student, '/siswa/katalog'],
        [RoleName::Toolman, '/admin/meja'],
        [RoleName::Admin, '/admin/meja'],
    ]);

    it('tidak menampilkan tombol survei di panel Misi demo', function () {
        $this->app['env'] = 'demo';

        $this->actingAs(($this->akun)(RoleName::Student))->get('/siswa/katalog')->assertOk()
            ->assertSee('data-misi-demo', false)
            ->assertDontSee('Isi survei');
        expect(MisiDemo::tautanSurvei('siswa', 0, 5))->toBeNull();
    });
});

describe('saat menyala', function () {
    it('membuka halaman survei untuk siswa, Toolman, dan Kaprog', function (RoleName $role, string $url) {
        $this->actingAs(($this->akun)($role))->get($url)->assertOk()
            ->assertSee('data-survei', false)
            ->assertSee('Apakah Anda bersedia mengisi survei evaluasi PIKAT?');
    })->with([
        [RoleName::Student, '/siswa/survei'],
        [RoleName::Toolman, '/admin/survei'],
        [RoleName::Kaprog, '/admin/survei'],
    ]);

    it('menampilkan menu Survei bagi pengisi', function (RoleName $role, string $url, string $tautan) {
        $this->actingAs(($this->akun)($role))->get($url)->assertOk()->assertSee($tautan, false);
    })->with([
        [RoleName::Student, '/siswa/katalog', '/siswa/survei'],
        [RoleName::Toolman, '/admin/meja', '/admin/survei'],
    ]);

    it('tidak membiarkan Admin mengisi survei', function () {
        $admin = ($this->akun)(RoleName::Admin);

        $this->actingAs($admin)->get('/admin/survei')->assertForbidden();
        $this->actingAs($admin)->get('/admin/meja')->assertOk()->assertDontSee('/admin/survei"', false);
    });

    it('membuka Masukan hanya untuk Admin', function () {
        $this->actingAs(($this->akun)(RoleName::Admin))->get('/admin/masukan')->assertOk()
            ->assertSee('Jumlah respons')
            ->assertSee('Belum ada masukan');
    });

    it('tidak membuka Masukan untuk Toolman dan Kaprog', function (RoleName $role) {
        $this->actingAs(($this->akun)($role))->get('/admin/masukan')->assertForbidden();
        $this->actingAs(($this->akun)($role))->get('/admin/meja')->assertDontSee('/admin/masukan', false);
    })->with([RoleName::Toolman, RoleName::Kaprog]);

    it('tidak membuka Masukan untuk siswa', function () {
        $this->actingAs(($this->akun)(RoleName::Student))->get('/admin/masukan')->assertRedirect('/siswa');
        $this->actingAs(($this->akun)(RoleName::Student))->get('/siswa/masukan')->assertNotFound();
    });

    it('menolak tamu', function (string $url) {
        $this->get($url)->assertRedirect();
    })->with(['/siswa/survei', '/admin/survei', '/admin/masukan']);
})->group('survei-aktif');
