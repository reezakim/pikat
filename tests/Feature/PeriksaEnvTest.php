<?php

use Dotenv\Dotenv;

/** Kunci aplikasi acak yang sah untuk AES-256-CBC. */
function kunciSah(): string
{
    return 'base64:'.base64_encode(random_bytes(32));
}

/** @return array<string, string> isi template sebagai pasangan kunci-nilai */
function isiTemplate(string $berkas): array
{
    return Dotenv::parse(file_get_contents(base_path($berkas)));
}

/** @return list<string> kunci aktif (bukan komentar), berurutan, termasuk yang ganda */
function kunciAktif(string $berkas): array
{
    preg_match_all('/^([A-Z_][A-Z0-9_]*)=/m', file_get_contents(base_path($berkas)), $cocok);

    return $cocok[1];
}

beforeEach(function () {
    // Mulai dari konfigurasi demo yang lulus. Tiap tes hanya mengubah yang diuji.
    $this->atur = function (string $env = 'demo', array $config = []): void {
        $this->app['env'] = $env;
        config([
            'app.key' => kunciSah(),
            'app.url' => 'http://localhost:8080',
            'app.debug' => false,
            'session.secure' => false,
            ...$config,
        ]);
    };
    $this->periksa = fn () => $this->artisan('pikat:periksa-env');
});

it('lulus untuk demo bawaan dan mencetak satu baris ringkas', function () {
    ($this->atur)();

    ($this->periksa)()->expectsOutput('pikat:periksa-env lulus: env=demo, host=localhost, debug=false')->assertSuccessful();
});

it('lulus untuk production dengan https', function () {
    ($this->atur)('production', ['app.url' => 'https://Pikat.Sekolah.test', 'session.secure' => true]);

    ($this->periksa)()->expectsOutput('pikat:periksa-env lulus: env=production, host=pikat.sekolah.test, debug=false')
        ->assertSuccessful();
});

it('gagal bila APP_KEY kosong', function () {
    ($this->atur)('demo', ['app.key' => '']);

    ($this->periksa)()->expectsOutputToContain('APP_KEY kosong. Isi: APP_KEY=base64:')->assertExitCode(1);
});

it('gagal bila APP_KEY tidak sah', function (string $kunci) {
    ($this->atur)('demo', ['app.key' => $kunci]);

    ($this->periksa)()->expectsOutputToContain('APP_KEY tidak valid. Isi: APP_KEY=base64:')->assertExitCode(1);
})->with(['terlalu pendek' => 'base64:'.base64_encode('pendek'), 'bukan base64' => 'base64:@@@', 'teks biasa' => 'rahasia']);

it('gagal bila APP_URL kosong', function (string $env, string $contoh) {
    ($this->atur)($env, ['app.url' => '', 'session.secure' => true]);

    ($this->periksa)()->expectsOutputToContain("APP_URL kosong. Isi alamat yang dibuka pengguna, tanpa garis miring di akhir. Contoh: APP_URL={$contoh}")
        ->assertExitCode(1);
})->with([['demo', 'http://localhost:8080'], ['production', 'https://domain-sekolah']]);

it('gagal bila APP_URL tidak punya skema', function (string $url, string $saran) {
    ($this->atur)('production', ['app.url' => $url, 'session.secure' => true]);

    ($this->periksa)()->expectsOutputToContain("APP_URL={$url} tidak diawali http:// atau https://, sehingga semua alamat ditolak (400). Contoh: APP_URL={$saran}")
        ->assertExitCode(1);
})->with([
    'domain saja' => ['pikat.sekolah.test', 'https://pikat.sekolah.test'],
    'domain dan garis miring' => ['pikat.sekolah.test/', 'https://pikat.sekolah.test'],
    'host dan port' => ['localhost:8080', 'https://localhost:8080'],
    'skema lain' => ['ftp://pikat.sekolah.test', 'https://pikat.sekolah.test'],
]);

it('gagal bila APP_URL tidak memuat host', function () {
    ($this->atur)('demo', ['app.url' => 'https://']);

    ($this->periksa)()->expectsOutputToContain('APP_URL=https:// tidak memuat nama host. Contoh: APP_URL=http://localhost:8080')
        ->assertExitCode(1);
});

it('gagal bila APP_URL masih berisi contoh dari template', function (string $url) {
    ($this->atur)('production', ['app.url' => $url, 'session.secure' => true]);

    ($this->periksa)()->expectsOutputToContain("APP_URL={$url} masih berisi contoh dari template")->assertExitCode(1);
})->with(['https://DOMAINMU', 'https://GANTI.contoh.sch.id', 'https://pikat.contoh.sch.id', 'https://domain-sekolah', 'https://domain-demo']);

it('gagal bila production memakai http tanpa mode jaringan lokal', function (?bool $secure) {
    ($this->atur)('production', ['app.url' => 'http://pikat.sekolah.test', 'session.secure' => $secure]);

    ($this->periksa)()->expectsOutputToContain('APP_ENV=production butuh APP_URL https. Contoh: APP_URL=https://pikat.sekolah.test')
        ->assertExitCode(1);
})->with(['secure true' => [true], 'secure tidak diisi' => [null]]);

it('hanya memperingatkan production lewat http di mode jaringan lokal', function () {
    ($this->atur)('production', ['app.url' => 'http://192.168.10.5:8081', 'session.secure' => false]);

    ($this->periksa)()->expectsOutputToContain('Peringatan: APP_URL=http://192.168.10.5:8081 tanpa https di production (mode jaringan lokal')
        ->expectsOutput('pikat:periksa-env lulus: env=production, host=192.168.10.5, debug=false')
        ->assertSuccessful();
});

it('gagal bila APP_DEBUG=true di luar local', function (string $env) {
    ($this->atur)($env, ['app.debug' => true, 'app.url' => 'https://pikat.sekolah.test', 'session.secure' => true]);

    ($this->periksa)()->expectsOutputToContain("APP_DEBUG=true di APP_ENV={$env} menampilkan isi galat dan konfigurasi ke pengunjung. Isi: APP_DEBUG=false")
        ->assertExitCode(1);
})->with(['demo', 'production']);

it('membolehkan APP_DEBUG=true di local', function () {
    ($this->atur)('local', ['app.debug' => true]);

    ($this->periksa)()->expectsOutput('pikat:periksa-env lulus: env=local, host=localhost, debug=true')->assertSuccessful();
});

it('melaporkan semua galat sekaligus', function () {
    ($this->atur)('demo', ['app.key' => '', 'app.url' => '', 'app.debug' => true]);

    ($this->periksa)()->expectsOutputToContain('APP_KEY kosong')
        ->expectsOutputToContain('APP_URL kosong')
        ->expectsOutputToContain('APP_DEBUG=true')
        ->expectsOutputToContain('pikat:periksa-env gagal. Perbaiki .env, lalu: docker compose up -d --force-recreate app')
        ->assertExitCode(1);
});

it('memperingatkan kunci yang ditulis dua kali di .env', function () {
    $folder = sys_get_temp_dir().'/periksa-env-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("{$folder}/.env", "APP_URL=https://satu.sekolah.test\nAPP_NAME=PIKAT\nAPP_URL=https://dua.sekolah.test\n");
    $this->app->useEnvironmentPath($folder);
    ($this->atur)();

    try {
        ($this->periksa)()->expectsOutputToContain('Peringatan: APP_URL ditulis 2 kali di .env. Hanya baris terakhir yang dipakai, jadi mengubah baris lain tidak berpengaruh.')
            ->doesntExpectOutputToContain('APP_NAME ditulis')
            ->assertSuccessful();
    } finally {
        unlink("{$folder}/.env");
        rmdir($folder);
    }
});

it('gagal bila real time menyala tanpa kunci Reverb', function () {
    ($this->atur)('demo', ['pikat.realtime.aktif' => true, 'broadcasting.connections.reverb.key' => 'ada',
        'broadcasting.connections.reverb.secret' => '', 'broadcasting.connections.reverb.app_id' => null]);

    ($this->periksa)()
        ->expectsOutputToContain('PIKAT_REALTIME=true tetapi REVERB_APP_ID, REVERB_APP_SECRET kosong. Jalankan bin/siapkan-env realtime')
        ->assertExitCode(1);
});

it('lulus bila real time menyala dan kuncinya terisi, tanpa mencetak kuncinya', function () {
    ($this->atur)('demo', ['pikat.realtime.aktif' => true]);

    ($this->periksa)()->doesntExpectOutputToContain('rahasia-tes')->doesntExpectOutputToContain('kunci-publik-tes')
        ->expectsOutputToContain('pikat:periksa-env lulus')->assertSuccessful();
});

it('tidak memeriksa kunci Reverb bila real time mati', function () {
    ($this->atur)('demo', ['pikat.realtime.aktif' => false, 'broadcasting.connections.reverb.key' => '']);

    ($this->periksa)()->doesntExpectOutputToContain('REVERB')->assertSuccessful();
});

it('memperingatkan real time menyala tanpa profil compose', function (string $profil, bool $diperingatkan) {
    $folder = sys_get_temp_dir().'/periksa-env-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("{$folder}/.env", "PIKAT_REALTIME=true\nCOMPOSE_PROFILES={$profil}\n");
    $this->app->useEnvironmentPath($folder);
    ($this->atur)('demo', ['pikat.realtime.aktif' => true]);

    try {
        $pesan = 'COMPOSE_PROFILES di .env tidak memuat realtime';
        $hasil = ($this->periksa)();
        ($diperingatkan ? $hasil->expectsOutputToContain($pesan) : $hasil->doesntExpectOutputToContain($pesan))->assertSuccessful()->run();
    } finally {
        unlink("{$folder}/.env");
        rmdir($folder);
    }
})->with(['kosong' => ['', true], 'lain' => ['lain', true], 'realtime' => ['realtime', false], 'bersama lain' => ['lain,realtime', false]]);

it('menjalankan pemeriksaan di entrypoint sebelum migrasi', function () {
    $isi = file_get_contents(base_path('docker/entrypoint.sh'));

    expect($isi)->toContain('php artisan pikat:periksa-env')->not->toContain("grep -q '^APP_KEY")
        ->and(strpos($isi, 'pikat:periksa-env'))->toBeLessThan(strpos($isi, 'migrate --force'));
});

it('template demo lulus hanya dengan APP_KEY diisi', function () {
    $env = isiTemplate('.env.example');
    ($this->atur)($env['APP_ENV'], [
        'app.url' => $env['APP_URL'], 'app.debug' => $env['APP_DEBUG'] === 'true', 'session.secure' => $env['SESSION_SECURE_COOKIE'] === 'true',
    ]);

    ($this->periksa)()->expectsOutput('pikat:periksa-env lulus: env=demo, host=localhost, debug=false')->assertSuccessful();
});

it('template production ditolak sampai APP_KEY dan APP_URL diisi', function () {
    $env = isiTemplate('.env.production.example');
    ($this->atur)($env['APP_ENV'], ['app.key' => $env['APP_KEY'], 'app.url' => $env['APP_URL'], 'session.secure' => true]);

    ($this->periksa)()->expectsOutputToContain('APP_KEY kosong')->expectsOutputToContain('APP_URL kosong')->assertExitCode(1);
});

it('mengunci template demo', function () {
    $env = isiTemplate('.env.example');

    expect($env)->toMatchArray([
        'COMPOSE_PROJECT_NAME' => 'pikat-demo', 'COMPOSE_FILE' => 'docker-compose.yml', 'APP_ENV' => 'demo',
        'APP_URL' => 'http://localhost:8080', 'APP_PORT' => '8080', 'SESSION_SECURE_COOKIE' => 'false', 'TRUSTED_PROXIES' => '',
        'APP_KEY' => '', 'DB_PASSWORD' => '',
    ])->not->toHaveKey('CLOUDFLARE_TUNNEL_TOKEN');

    // Bagian tunnel hanya komentar, dan memuat semua nilai yang harus diganti bersama.
    $isi = file_get_contents(base_path('.env.example'));
    foreach (['# COMPOSE_FILE=docker-compose.yml:docker-compose.tunnel.yml', '# APP_URL=https://', '# APP_PORT=127.0.0.1:8082',
        '# SESSION_SECURE_COOKIE=true', '# TRUSTED_PROXIES=*', '# CLOUDFLARE_TUNNEL_TOKEN='] as $baris) {
        expect($isi)->toContain($baris);
    }
});

it('tidak menulis kunci ganda atau kata tenggat di kedua template', function (string $berkas) {
    $kunci = kunciAktif($berkas);

    expect($kunci)->toBe(array_values(array_unique($kunci)))
        ->and(file_get_contents(base_path($berkas)))->not->toContain('tenggat')->not->toContain('DOMAINMU')->not->toContain('tokenmu');
})->with(['.env.example', '.env.production.example']);
