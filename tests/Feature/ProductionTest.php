<?php

use App\Enums\RoleName;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Role;
use App\Models\User;
use App\Services\DemoAssetSource;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

const SANDI = 'Rahasia-Admin-2026!';

beforeEach(function () {
    $this->production = fn () => $this->app['env'] = 'production';
    $this->setup = fn (string $sandi = SANDI, ?string $ulang = null, string $username = 'Kepala.Lab') => $this->artisan('pikat:setup')
        ->expectsQuestion('Nama lengkap admin', 'Admin Sekolah')
        ->expectsQuestion('Nama pengguna admin', $username)
        ->expectsQuestion('Kata sandi (minimal 12 karakter)', $sandi)
        ->expectsQuestion('Ulangi kata sandi', $ulang ?? $sandi);
});

it('menghasilkan instalasi kosong: 5 peran, 1 pengguna, tanpa data lain', function () {
    ($this->production)();
    ($this->setup)()->assertSuccessful();

    expect(Role::pluck('name')->map->value->sort()->values()->all())->toBe(['admin', 'kaprog', 'student', 'teacher', 'toolman']);

    foreach ([Role::class => 5, User::class => 1, Category::class => 0, Location::class => 0, Manufacturer::class => 0,
        CatalogItem::class => 0, Asset::class => 0, Borrowing::class => 0] as $model => $jumlah) {
        expect($model::count())->toBe($jumlah, $model);
    }

    $admin = User::sole();
    expect($admin)->name->toBe('Admin Sekolah')->username->toBe('kepala.lab')->is_active->toBeTrue()
        ->and($admin->hasRole(RoleName::Admin))->toBeTrue()
        ->and(Hash::check(SANDI, $admin->password))->toBeTrue();
});

it('tidak menduplikasi bila dijalankan dua kali', function () {
    ($this->setup)()->assertSuccessful();
    $this->artisan('pikat:setup')->expectsOutputToContain('Admin sudah ada')->assertSuccessful();

    expect(Role::count())->toBe(5)->and(User::count())->toBe(1)
        ->and(AuditLog::where('action', 'setup.admin_created')->count())->toBe(1)
        ->and(AuditLog::where('action', 'setup.role_created')->count())->toBe(5);
});

it('menolak kata sandi pendek atau terlalu panjang', function (string $sandi) {
    $this->artisan('pikat:setup')
        ->expectsQuestion('Nama lengkap admin', 'Admin Sekolah')
        ->expectsQuestion('Nama pengguna admin', 'admin')
        ->expectsQuestion('Kata sandi (minimal 12 karakter)', $sandi)
        ->expectsOutputToContain('Kata sandi minimal 12')
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with(['kosong' => [''], '11 karakter' => ['abcdefghijk'], '73 karakter' => [str_repeat('a', 73)]]);

it('menolak kata sandi yang diulang berbeda', function () {
    ($this->setup)(SANDI, 'Rahasia-Admin-2027!')->expectsOutputToContain('tidak sama')->assertFailed();

    expect(User::count())->toBe(0);
});

it('menolak nama pengguna yang sudah ada dan yang tidak sah', function (string $username, string $pesan) {
    User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman']);

    $this->artisan('pikat:setup')
        ->expectsQuestion('Nama lengkap admin', 'Admin Sekolah')
        ->expectsQuestion('Nama pengguna admin', $username)
        ->expectsOutputToContain($pesan)
        ->assertFailed();

    expect(User::count())->toBe(1);
})->with([['TOOLMAN', 'sudah ada'], ['nama dengan spasi', 'hanya boleh'], ['', 'hanya boleh']]);

it('menolak dijalankan tanpa interaksi dan tidak punya argumen atau opsi', function () {
    $this->artisan('pikat:setup', ['--no-interaction' => true])->assertFailed();
    expect(Role::count())->toBe(0)->and(User::count())->toBe(0);

    $definisi = app(Kernel::class)->all()['pikat:setup']->getNativeDefinition();
    expect($definisi->getArguments())->toBe([])->and($definisi->getOptions())->toBe([]);
});

it('tidak mencetak atau mencatat kata sandi', function () {
    $log = [];
    Event::listen(function (MessageLogged $event) use (&$log): void {
        $log[] = $event->message.json_encode($event->context);
    });

    ($this->setup)()->doesntExpectOutputToContain(SANDI)->assertSuccessful();

    $audit = json_encode(AuditLog::all());
    expect(implode("\n", $log))->not->toContain(SANDI)
        ->and($audit)->toContain('setup.admin_created')->not->toContain(SANDI)->not->toContain('password')
        ->and(User::sole()->password)->not->toBe(SANDI);
});

it('menolak db:seed di production', function () {
    ($this->production)();

    expect(fn () => $this->artisan('db:seed', ['--force' => true])->run())->toThrow(RuntimeException::class, 'production');
    expect(Role::count())->toBe(0)->and(User::count())->toBe(0)->and(Asset::count())->toBe(0);
});

it('menolak pikat:demo-reset di production tanpa mengubah data', function () {
    $this->seed();
    Asset::firstWhere('inventory_number', 'DEMO-015')->update(['notes' => 'data asli']);
    ($this->production)();

    $this->artisan('pikat:demo-reset --force')->assertFailed();
    expect(Asset::firstWhere('inventory_number', 'DEMO-015')->notes)->toBe('data asli');
});

it('menolak penanaman aset demo di production, dari jalur mana pun', function () {
    ($this->production)();

    expect(fn () => app(DemoAssetSource::class)->sync())->toThrow(RuntimeException::class, 'production');
    expect(Asset::count())->toBe(0)->and(Category::count())->toBe(0);
});

it('tidak menanam data apa pun saat migrasi dan boot', function () {
    foreach ([Role::class, User::class, Category::class, Location::class, Manufacturer::class, CatalogItem::class, Asset::class] as $model) {
        expect($model::count())->toBe(0);
    }

    expect(file_get_contents(base_path('docker/entrypoint.sh')))->not->toContain('seed')->not->toContain('demo-reset');
});

it('memakai https hanya bila proxy-nya dipercaya', function (string $ip, string $skema) {
    config(['trustedproxy.proxies' => '172.30.80.0/24']);

    $isi = $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->get('http://localhost/admin/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'jahat.contoh'])
        ->assertOk()->getContent();

    expect($isi)->toContain("{$skema}://localhost/css/filament/filament/app.css")->not->toContain('jahat.contoh');
})->with(['cloudflared' => ['172.30.80.1', 'https'], 'bukan proxy' => ['192.168.10.50', 'http']]);

it('tidak memercayai proxy mana pun secara bawaan', function () {
    config(['trustedproxy.proxies' => null]);

    expect($this->get('http://localhost/admin/login', ['X-Forwarded-Proto' => 'https'])->getContent())
        ->toContain('http://localhost/css/filament/filament/app.css');
});

// Demo lewat tunnel memakai "*". Batas login dan audit log bergantung pada IP ini, jadi alamat yang ditulis pengunjung sendiri
// (paling kiri) tidak boleh dipakai.
it('membaca IP dari penyambung terakhir bila TRUSTED_PROXIES berisi bintang', function () {
    config(['trustedproxy.proxies' => '*']);
    Route::get('/uji-ip', fn () => request()->ip());

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
        ->get('http://localhost/uji-ip', ['X-Forwarded-For' => '1.2.3.4, 203.0.113.9'])
        ->assertOk()->assertSeeText('203.0.113.9')->assertDontSeeText('1.2.3.4');
});

it('mengunci contoh konfigurasi production', function () {
    $env = file_get_contents(base_path('.env.production.example'));

    foreach (['APP_ENV=production', 'APP_DEBUG=false', 'SESSION_SECURE_COOKIE=true', 'SESSION_LIFETIME=30', 'SESSION_EXPIRE_ON_CLOSE=true',
        'LOG_LEVEL=warning', 'LOG_STACK=daily', 'SESSION_ENCRYPT=true', 'COMPOSE_PROJECT_NAME=pikat-prod',
        'COMPOSE_FILE=docker-compose.prod.yml:docker-compose.tunnel.yml', 'APP_PORT=127.0.0.1:8081',
        'PIKAT_SUBNET=172.30.80.0/24', 'TRUSTED_PROXIES=172.30.80.0/24', 'APP_URL=', 'CLOUDFLARE_TUNNEL_TOKEN='] as $baris) {
        expect($env)->toMatch('/^'.preg_quote($baris, '/').'$/m');
    }
    expect($env)->not->toContain('PIKAT_PASSWORD_')->toMatch('/^APP_KEY=$/m')->toMatch('/^DB_PASSWORD=$/m');

    $compose = file_get_contents(base_path('docker-compose.prod.yml'));
    expect($compose)->not->toContain('10-test-database')->not->toContain('5432:')
        ->toContain('INSTALL_DEV: "false"')->toContain('max-size')->toContain('${APP_PORT');
    // app, scheduler, reverb, db.
    expect(substr_count($compose, 'restart: unless-stopped'))->toBe(5);
    expect($compose)->toContain('APP_ENV: production')->toContain('APP_DEBUG: "false"');
});
