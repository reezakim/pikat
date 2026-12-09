<?php

use App\Enums\RoleName;
use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

/** Nilai konfigurasi yang dihasilkan variabel lingkungan ini, dibaca lewat berkas config yang sebenarnya. */
function konfigurasiDari(array $env): array
{
    $lama = [];

    foreach (['APP_URL', 'SESSION_SECURE_COOKIE', 'TRUSTED_PROXIES'] as $kunci) {
        $lama[$kunci] = $_SERVER[$kunci] ?? null;
        $_SERVER[$kunci] = $env[$kunci];
    }

    try {
        return [
            'app.url' => (require config_path('app.php'))['url'],
            'session.secure' => (require config_path('session.php'))['secure'],
            'trustedproxy.proxies' => (require config_path('trustedproxy.php'))['proxies'],
        ];
    } finally {
        foreach ($lama as $kunci => $nilai) {
            if ($nilai === null) {
                unset($_SERVER[$kunci]);
            } else {
                $_SERVER[$kunci] = $nilai;
            }
        }
    }
}

function cookieSesi(TestResponse $response): ?Cookie
{
    return $response->getCookie(config('session.cookie'), false);
}

/** @return list<bool> label secure semua cookie */
function labelSecure(TestResponse $response): array
{
    return array_map(fn (Cookie $cookie): bool => $cookie->isSecure(), $response->headers->getCookies());
}

const ENV_LAN = ['APP_URL' => 'http://192.168.10.5:8081', 'SESSION_SECURE_COOKIE' => 'false', 'TRUSTED_PROXIES' => ''];

beforeEach(function () {
    // Laravel melewati CSRF di lingkungan tes. Di sini diaktifkan seperti di server, tanpa memalsukan APP_ENV:
    // Filament menolak proses konsol yang mengaku bukan tes.
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $this->pakai = function (array $env): array {
        config($konfigurasi = konfigurasiDari($env));

        return $konfigurasi;
    };
    // APP_URL di template sengaja kosong (diisi bin/siapkan-env), jadi diberi domain contoh di sini.
    $this->bawaan = [...Dotenv::parse(file_get_contents(base_path('.env.production.example'))), 'APP_URL' => 'https://pikat.sekolah.test'];

    // Alur browser: buka halaman masuk, simpan cookie, lalu kirim formulir Livewire.
    $this->masuk = function (string $asal, string $path, string $username, array $header = [], bool $denganToken = true): array {
        $halaman = $this->get("{$asal}/{$path}", $header)->assertOk();

        preg_match_all('/wire:snapshot="([^"]+)"/', $halaman->getContent(), $cocok);
        $snapshot = collect($cocok[1])->map(fn (string $isi): string => html_entity_decode($isi, ENT_QUOTES))
            ->first(fn (string $isi): bool => array_key_exists('data', json_decode($isi, true)['data']));
        expect($snapshot)->not->toBeNull();

        $token = session()->token();
        app('livewire')->flushState();

        $kirim = $this->withCredentials()
            ->withUnencryptedCookie(config('session.cookie'), cookieSesi($halaman)->getValue())
            ->postJson($asal.app('livewire')->getUpdateUri(), [
                '_token' => $denganToken ? $token : 'salah',
                'components' => [[
                    'snapshot' => $snapshot,
                    'updates' => ['data.username' => $username, 'data.password' => 'kata-sandi-tes'],
                    'calls' => [['method' => 'authenticate', 'params' => []]],
                ]],
            ], ['X-Livewire' => '1', ...$header]);

        return [$halaman, $kirim];
    };
});

it('membaca mode jaringan lokal dari variabel lingkungan saja', function () {
    expect(($this->pakai)(ENV_LAN))->toBe([
        'app.url' => 'http://192.168.10.5:8081', 'session.secure' => false, 'trustedproxy.proxies' => null,
    ]);
});

it('mengizinkan masuk lewat http dengan cookie tanpa label secure', function (RoleName $role, string $panel) {
    ($this->pakai)(ENV_LAN);
    $user = User::factory()->role($role)->create(['username' => 'pengguna.tes']);

    [$halaman, $kirim] = ($this->masuk)(ENV_LAN['APP_URL'], "{$panel}/login", 'pengguna.tes');

    $kirim->assertOk();
    $this->assertAuthenticatedAs($user);
    expect($kirim->json('components.0.effects.redirect'))->toStartWith(ENV_LAN['APP_URL']."/{$panel}");

    foreach ([$halaman, $kirim] as $respons) {
        expect(cookieSesi($respons))->not->toBeNull()
            ->and(labelSecure($respons))->each->toBeFalse();
        $respons->assertHeaderMissing('Strict-Transport-Security');
    }
    expect(cookieSesi($halaman)->isHttpOnly())->toBeTrue()
        ->and($halaman->getContent())->toContain(ENV_LAN['APP_URL'].'/css/filament/filament/app.css')
        ->not->toContain('https://192.168.10.5');
})->with([[RoleName::Admin, 'admin'], [RoleName::Student, 'siswa']]);

it('tetap memeriksa CSRF lewat http', function () {
    ($this->pakai)(ENV_LAN);
    User::factory()->create(['username' => 'pengguna.tes']);

    [, $kirim] = ($this->masuk)(ENV_LAN['APP_URL'], 'siswa/login', 'pengguna.tes', denganToken: false);

    $kirim->assertStatus(419);
    $this->assertGuest();
});

it('tidak memercayai header proxy di mode jaringan lokal', function () {
    ($this->pakai)(ENV_LAN);

    $isi = $this->withServerVariables(['REMOTE_ADDR' => '172.30.80.1'])
        ->get(ENV_LAN['APP_URL'].'/admin/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '10.9.9.9'])->getContent();

    expect($isi)->toContain(ENV_LAN['APP_URL'].'/css/')->not->toContain('https://192.168.10.5')
        ->and(request()->ip())->toBe('172.30.80.1');
});

it('mempertahankan cookie secure dan URL https pada konfigurasi production bawaan', function (RoleName $role, string $panel) {
    $konfigurasi = ($this->pakai)($this->bawaan);
    expect($konfigurasi['app.url'])->toStartWith('https://')->and($konfigurasi['session.secure'])->toBeTrue();

    $host = parse_url($konfigurasi['app.url'], PHP_URL_HOST);
    $user = User::factory()->role($role)->create(['username' => 'pengguna.tes']);
    $this->withServerVariables(['REMOTE_ADDR' => '172.30.80.1']);

    [$halaman, $kirim] = ($this->masuk)("http://{$host}", "{$panel}/login", 'pengguna.tes', ['X-Forwarded-Proto' => 'https']);

    $kirim->assertOk();
    $this->assertAuthenticatedAs($user);

    $asal = 'https://'.strtolower($host);
    expect(strtolower($kirim->json('components.0.effects.redirect')))->toStartWith("{$asal}/{$panel}")
        ->and(strtolower($halaman->getContent()))->toContain("{$asal}/css/filament/filament/app.css");

    foreach ([$halaman, $kirim] as $respons) {
        expect(labelSecure($respons))->not->toBeEmpty()->each->toBeTrue();
    }
})->with([[RoleName::Admin, 'admin'], [RoleName::Student, 'siswa']]);

it('tetap memberi label secure bila production bawaan dibuka lewat http langsung', function () {
    ($this->pakai)($this->bawaan);

    $halaman = $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.50'])->get('http://192.168.10.5:8081/siswa/login')->assertOk();

    // Browser tidak akan mengirim balik cookie ini lewat http, jadi login memang tidak bisa.
    expect(labelSecure($halaman))->not->toBeEmpty()->each->toBeTrue();
});
