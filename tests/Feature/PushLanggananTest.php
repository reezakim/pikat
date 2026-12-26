<?php

use App\Enums\BorrowingStatus;
use App\Enums\RoleName;
use App\Filament\Pages\Auth\Login;
use App\Models\Asset;
use App\Models\DemoRoom;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\AccountArchive;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\LanggananPush;
use App\Support\EndpointPush;
use App\Support\NamaPerangkat;
use App\Support\Push;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

const CHROME_ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36';

beforeEach(function () {
    Storage::fake('local');
    $this->siswa = User::factory()->create(['class_name' => 'XI TKJ 1']);
    $this->siswa2 = User::factory()->create();
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->admin = User::factory()->role(RoleName::Admin)->create();

    $this->data = fn (string $alamat = 'https://fcm.googleapis.com/fcm/send/satu'): array => [
        'endpoint' => $alamat, 'p256dh' => TestCase::pasanganKunci()[0], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
    ];
    /** Daftarkan lewat layanan. Mengembalikan id perangkatnya. */
    $this->punya = function (User $user, ?string $perangkat = null): string {
        $perangkat ??= (string) Str::uuid();
        app(LanggananPush::class)->daftar($user, $perangkat, ($this->data)("https://fcm.googleapis.com/fcm/send/{$perangkat}"), 'Android, Chrome');

        return $perangkat;
    };
    $this->ada = fn (string $perangkat): bool => PushSubscription::query()->where('perangkat', $perangkat)->exists();
    $this->masuk = function (User $user, ?string $perangkat) {
        auth()->logout();
        session()->flush();
        Filament::setCurrentPanel('student');
        $uji = Livewire::withCookies($perangkat === null ? [] : [Push::COOKIE => $perangkat]);

        return $uji->test(Login::class)->fillForm(['username' => $user->username, 'password' => 'kata-sandi-tes'])->call('authenticate');
    };
});

// Saklar mati (bawaan).

it('tidak memasang apa pun bila PIKAT_PUSH mati', function () {
    Route::getRoutes()->refreshNameLookups();
    $uri = collect(Route::getRoutes()->getRoutes())->map->uri();
    expect($uri->contains(fn (string $satu): bool => str_starts_with($satu, 'push/')))->toBeFalse()
        ->and($uri)->not->toContain('sw.js');
    $this->get('/sw.js')->assertNotFound();

    $kueri = [];
    DB::listen(function ($satu) use (&$kueri) {
        $kueri[] = $satu->sql;
    });

    foreach ([[$this->siswa, '/siswa/pinjaman'], [$this->toolman, '/admin/meja']] as [$user, $alamat]) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($user)->get($alamat)->assertOk()->assertDontSee('pikat-push', false)->assertDontSee('Notifikasi di perangkat ini');
    }
    $unit = Asset::factory()->create();
    app(BorrowingWorkflow::class)->request($this->siswa, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);
    app(AccountArchive::class)->archive($this->siswa2, $this->admin);
    auth()->logout();

    expect(collect($kueri)->filter(fn (string $sql): bool => str_contains($sql, 'push_subscriptions') || str_contains($sql, '"jobs"'))->all())->toBe([])
        ->and($this->toolman->notifications()->count())->toBe(1);
});

it('mati bila PIKAT_PUSH kosong atau tidak diisi', function (?string $nilai) {
    $lama = $_ENV['PIKAT_PUSH'];
    unset($_ENV['PIKAT_PUSH'], $_SERVER['PIKAT_PUSH']);
    putenv('PIKAT_PUSH');
    if ($nilai !== null) {
        $_ENV['PIKAT_PUSH'] = $_SERVER['PIKAT_PUSH'] = $nilai;
    }

    try {
        expect((require config_path('pikat.php'))['push']['aktif'])->toBeFalse();
    } finally {
        $_ENV['PIKAT_PUSH'] = $_SERVER['PIKAT_PUSH'] = $lama;
    }
})->with(['tidak diisi' => [null], 'kosong' => [''], 'false' => ['false']]);

// Layar utama.

it('menyajikan manifest tanpa sesi, juga saat push mati', function () {
    $jawaban = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJson(['name' => 'PIKAT', 'short_name' => 'PIKAT', 'id' => '/', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
            'lang' => 'id', 'theme_color' => '#0b6ba8', 'background_color' => '#ffffff']);

    expect($jawaban->headers->getCookies())->toBe([]);

    foreach ($jawaban->json('icons') as $ikon) {
        [$lebar, $tinggi, $jenis] = getimagesize(public_path(ltrim($ikon['src'], '/')));
        expect("{$lebar}x{$tinggi}")->toBe($ikon['sizes'])->and($jenis)->toBe(IMAGETYPE_PNG);
    }
    expect(collect($jawaban->json('icons'))->pluck('purpose')->all())->toBe(['any', 'any', 'maskable'])
        ->and(getimagesize(public_path('brand/badge-96.png')))->toMatchArray([0 => 96, 1 => 96]);
});

it('menautkan manifest dan warna tema di kedua halaman masuk', function (string $alamat) {
    $this->get($alamat)->assertOk()->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<meta name="theme-color" content="#0b6ba8">', false);
})->with(['/siswa/login', '/admin/login']);

it('membuka panel utama pengguna dari alamat /', function () {
    $this->get('/')->assertRedirect('/siswa');

    foreach (['siswa' => '/siswa', 'toolman' => '/admin', 'kaprog' => '/admin', 'admin' => '/admin'] as $siapa => $panel) {
        $this->actingAs($this->{$siapa})->get('/')->assertRedirect($panel);
    }
});

it('menyajikan service worker tanpa sesi, tanpa cache, dan tanpa menyentuh halaman', function () {
    $jawaban = $this->get('/sw.js')->assertOk();
    $isi = $jawaban->getContent();
    preg_match_all("/addEventListener\('([a-z]+)'/", $isi, $cocok);

    expect($jawaban->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($jawaban->headers->get('Cache-Control'))->toContain('no-cache')
        ->and($jawaban->headers->getCookies())->toBe([])
        ->and($cocok[1])->toBe(['install', 'activate', 'push', 'notificationclick'])
        ->and($isi)->not->toContain('caches')->not->toContain('fetch(');
})->group('push-aktif');

// Alamat layanan push.

it('hanya menerima alamat layanan push yang dikenal', function (string $alamat, bool $sah) {
    expect(EndpointPush::sah($alamat))->toBe($sah);

    $jawaban = $this->actingAs($this->siswa)->postJson('/push/langganan', ($this->data)($alamat));
    $sah ? $jawaban->assertNoContent() : $jawaban->assertUnprocessable();
    expect(PushSubscription::count())->toBe($sah ? 1 : 0);
})->with([
    'Google' => ['https://fcm.googleapis.com/fcm/send/abc:def-_', true],
    'Mozilla' => ['https://updates.push.services.mozilla.com/wpush/v2/abc', true],
    'Apple' => ['https://web.push.apple.com/abc', true],
    'Apple lain' => ['https://api.push.apple.com/abc', true],
    'Microsoft' => ['https://wns2-sg2p.notify.windows.com/w/?token=abc%3d', true],
    'http' => ['http://fcm.googleapis.com/fcm/send/abc', false],
    'IP' => ['https://192.168.10.2/abc', false],
    'IP v6' => ['https://[::1]/abc', false],
    'localhost' => ['https://localhost/abc', false],
    'host db' => ['https://db/abc', false],
    'host reverb' => ['https://reverb/apps/1/events', false],
    'port lain' => ['https://fcm.googleapis.com:8443/abc', false],
    'port 443' => ['https://fcm.googleapis.com:443/abc', false],
    'user dan pass' => ['https://a:b@fcm.googleapis.com/abc', false],
    'host di user' => ['https://fcm.googleapis.com@db/abc', false],
    'host tiruan' => ['https://fcm.googleapis.com.contoh.id/abc', false],
    'awalan tiruan' => ['https://xfcm.googleapis.com/abc', false],
    'akhiran tiruan' => ['https://jahatnotify.windows.com/abc', false],
    'akhiran saja' => ['https://.push.apple.com/abc', false],
    'garis miring terbalik' => ['https://db\\.push.apple.com/abc', false],
    'garis miring terbalik di jalur' => ['https://fcm.googleapis.com/\\@db/abc', false],
    'pagar' => ['https://db#.push.apple.com/abc', false],
    'tanda tanya' => ['https://db?.push.apple.com/abc', false],
    'titik di akhir' => ['https://fcm.googleapis.com./abc', false],
    'baris baru' => ["https://fcm.googleapis.com/abc\ndef", false],
    'tanpa jalur' => ['https://fcm.googleapis.com', false],
    'terlalu panjang' => ['https://fcm.googleapis.com/'.str_repeat('a', 2048), false],
])->group('push-aktif');

it('menolak kunci browser yang bentuknya salah', function (string $kolom, string $nilai) {
    $this->actingAs($this->siswa)->postJson('/push/langganan', [...($this->data)(), $kolom => $nilai])->assertUnprocessable()->assertJsonValidationErrors($kolom);
})->with([['p256dh', 'pendek'], ['p256dh', str_repeat('A', 87)], ['auth', '!!'], ['auth', str_repeat('A', 87)]])->group('push-aktif');

// Mendaftar.

it('menyimpan langganan milik pengguna yang login, terenkripsi, dengan cookie httpOnly', function () {
    $data = ($this->data)();
    $jawaban = $this->actingAs($this->siswa)->withHeader('User-Agent', CHROME_ANDROID)
        ->postJson('/push/langganan', [...$data, 'user_id' => $this->siswa2->id, 'perangkat' => (string) Str::uuid()])->assertNoContent();

    $baris = PushSubscription::sole();
    $cookie = $jawaban->getCookie(Push::COOKIE);
    $mentah = DB::table('push_subscriptions')->first();

    expect($baris->user_id)->toBe($this->siswa->id)
        ->and($baris->nama_perangkat)->toBe('Android, Chrome')
        ->and($baris->p256dh)->toBe($data['p256dh'])->and($baris->auth)->toBe($data['auth'])
        ->and($mentah->p256dh)->not->toContain($data['p256dh'])->and($mentah->auth)->not->toContain($data['auth'])
        ->and($cookie->getValue())->toBe($baris->perangkat)
        ->and([$cookie->isHttpOnly(), $cookie->isSecure(), $cookie->getSameSite()])->toBe([true, false, 'lax'])
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(360)->getTimestamp())
        ->and(array_keys($baris->toArray()))->not->toContain('endpoint', 'endpoint_hash', 'p256dh', 'auth', 'perangkat');
})->group('push-aktif');

it('memberi tanda secure pada cookie bila dibuka lewat https', function () {
    $cookie = $this->actingAs($this->siswa)->postJson('https://localhost/push/langganan', ($this->data)())->assertNoContent()->getCookie(Push::COOKIE);

    expect($cookie->isSecure())->toBeTrue();
})->group('push-aktif');

it('memperbarui perangkat yang sama, bukan menambah baris', function () {
    $perangkat = ($this->punya)($this->siswa);

    $this->actingAs($this->siswa)->withCredentials()->withCookie(Push::COOKIE, $perangkat)
        ->postJson('/push/langganan', ($this->data)('https://fcm.googleapis.com/fcm/send/baru'))->assertNoContent();

    expect(PushSubscription::sole())->perangkat->toBe($perangkat)->endpoint->toBe('https://fcm.googleapis.com/fcm/send/baru');
})->group('push-aktif');

it('memindahkan browser yang sama ke akun baru walau cookie-nya hilang', function () {
    ($this->punya)($this->siswa);
    $alamat = PushSubscription::sole()->endpoint;

    $this->actingAs($this->siswa2)->postJson('/push/langganan', ($this->data)($alamat))->assertNoContent();

    expect(PushSubscription::sole()->user_id)->toBe($this->siswa2->id);
})->group('push-aktif');

it('menolak tamu, akun ruang demo, akun arsip, dan akun yang wajib ganti kata sandi', function () {
    $this->postJson('/push/langganan', ($this->data)())->assertUnauthorized();
    $this->postJson('/push/coba')->assertUnauthorized();

    $ruang = DemoRoom::query()->forceCreate(['kode' => 'TES', 'created_at' => now(), 'last_active_at' => now()]);
    foreach ([['demo_room_id' => $ruang->id], ['archived_at' => now()], ['must_change_password' => true]] as $keadaan) {
        $akun = User::factory()->create();
        $akun->forceFill($keadaan)->save();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($akun)->postJson('/push/langganan', ($this->data)())->assertForbidden();
        $this->actingAs($akun)->postJson('/push/coba')->assertForbidden();
    }

    expect(PushSubscription::count())->toBe(0);
})->group('push-aktif');

it('memasang CSRF, throttle, dan pemeriksaan sesi di semua rute langganan', function () {
    foreach (['push.simpan', 'push.hapus', 'push.coba'] as $nama) {
        $pelindung = Route::getRoutes()->getByName($nama)->gatherMiddleware();
        expect($pelindung)->toContain('web', 'auth', 'auth.session', 'throttle:20,1');
    }

    foreach (range(1, 20) as $_) {
        $this->actingAs($this->siswa)->deleteJson('/push/langganan')->assertNoContent();
    }
    $this->actingAs($this->siswa)->deleteJson('/push/langganan')->assertTooManyRequests();
})->group('push-aktif');

it('menyimpan paling banyak 5 perangkat dan mengganti yang paling lama tidak berhasil dikirimi', function () {
    $semua = collect(range(1, 5))->map(function (int $nomor): string {
        $perangkat = ($this->punya)($this->siswa);
        PushSubscription::where('perangkat', $perangkat)->update(['created_at' => now()->subDays(10 - $nomor)]);

        return $perangkat;
    });
    // Yang pertama paling tua, tetapi baru saja berhasil. Yang kedua menjadi yang paling lama diam.
    PushSubscription::where('perangkat', $semua[0])->update(['last_success_at' => now()]);
    $lain = ($this->punya)($this->siswa2);

    $baru = ($this->punya)($this->siswa);

    expect($this->siswa->is($this->siswa2))->toBeFalse()
        ->and(PushSubscription::whereBelongsTo($this->siswa)->pluck('perangkat')->all())->toEqualCanonicalizing([$semua[0], $semua[2], $semua[3], $semua[4], $baru])
        ->and(($this->ada)($lain))->toBeTrue();
})->group('push-aktif');

it('menyebut perangkat dengan singkat', function (string $ua, string $nama) {
    expect(NamaPerangkat::dari($ua))->toBe($nama);
})->with([
    [CHROME_ANDROID, 'Android, Chrome'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'iPhone, Safari'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36 Edg/143.0.0.0', 'Windows, Edge'],
    ['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'Linux, Firefox'],
    ['', 'Perangkat lain, browser lain'],
]);

// Menghapus.

it('mematikan hanya perangkat ini', function () {
    [$ini, $lain, $orang] = [($this->punya)($this->siswa), ($this->punya)($this->siswa), ($this->punya)($this->siswa2)];

    $this->actingAs($this->siswa)->withCredentials()->withCookie(Push::COOKIE, $ini)->deleteJson('/push/langganan')->assertNoContent();

    expect([($this->ada)($ini), ($this->ada)($lain), ($this->ada)($orang)])->toBe([false, true, true]);
})->group('push-aktif');

it('tidak bisa menghapus langganan orang lain', function () {
    $orang = ($this->punya)($this->siswa2);

    $this->actingAs($this->siswa)->withCredentials()->withCookie(Push::COOKIE, $orang)
        ->deleteJson('/push/langganan', ['user_id' => $this->siswa2->id, 'endpoint' => PushSubscription::sole()->endpoint])->assertNoContent();

    expect(($this->ada)($orang))->toBeTrue();
})->group('push-aktif');

it('menghapus perangkat ini saat tombol Keluar ditekan, di kedua panel', function (string $siapa, string $alamat) {
    $user = $this->{$siapa};
    [$ini, $lain] = [($this->punya)($user), ($this->punya)($user)];

    $this->actingAs($user)->withCookie(Push::COOKIE, $ini)->post($alamat)->assertRedirect();

    $this->assertGuest();
    expect([($this->ada)($ini), ($this->ada)($lain)])->toBe([false, true]);
})->with([['siswa', '/siswa/logout'], ['toolman', '/admin/logout']])->group('push-aktif');

it('tetap menyimpan langganan saat sesinya habis sendiri', function () {
    $ini = ($this->punya)($this->siswa);
    $this->actingAs($this->siswa)->withCookie(Push::COOKIE, $ini)->get('/siswa/pinjaman')->assertOk();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->withCookie(Push::COOKIE, $ini)->get('/siswa/pinjaman')->assertRedirect('/siswa/login');

    expect(($this->ada)($ini))->toBeTrue();
})->group('push-aktif');

it('tetap bisa keluar dan masuk walau penghapusannya gagal', function () {
    $this->mock(LanggananPush::class)->shouldReceive('hapusPerangkat', 'gantiPemilik')->andThrow(new RuntimeException('database sibuk'));

    $this->actingAs($this->siswa)->post('/siswa/logout')->assertRedirect();
    $this->assertGuest();
    ($this->masuk)($this->siswa, null)->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($this->siswa);
})->group('push-aktif');

it('menghapus langganan pemilik lama saat akun lain masuk di perangkat yang sama', function () {
    [$ini, $lain] = [($this->punya)($this->siswa), ($this->punya)($this->siswa)];

    ($this->masuk)($this->siswa, $ini)->assertHasNoFormErrors();
    expect(($this->ada)($ini))->toBeTrue();

    ($this->masuk)($this->siswa2, $ini)->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($this->siswa2);
    expect([($this->ada)($ini), ($this->ada)($lain)])->toBe([false, true]);
})->group('push-aktif');

it('menghapus semua perangkat saat akun diarsipkan, dihapus, atau diatur ulang kata sandinya', function (Closure $aksi) {
    [$satu, $dua, $orang] = [($this->punya)($this->siswa), ($this->punya)($this->siswa), ($this->punya)($this->siswa2)];

    $aksi->call($this);

    expect([($this->ada)($satu), ($this->ada)($dua), ($this->ada)($orang)])->toBe([false, false, true]);
})->with([
    'arsip' => [function () {
        app(AccountArchive::class)->archive($this->siswa, $this->admin);
    }],
    'hapus' => [function () {
        app(AccountManager::class)->delete($this->siswa, $this->admin);
    }],
    'atur ulang' => [function () {
        app(AccountManager::class)->update($this->siswa, ['password' => 'sandi-baru-petugas'], $this->toolman);
    }],
])->group('push-aktif');

it('tidak menghapus apa pun saat petugas hanya mengubah nama', function () {
    $ini = ($this->punya)($this->siswa);
    app(AccountManager::class)->update($this->siswa, ['name' => 'Nama Baru'], $this->toolman);

    expect(($this->ada)($ini))->toBeTrue();
})->group('push-aktif');

it('menghapus perangkat lain saja saat pengguna mengganti kata sandinya sendiri', function () {
    [$ini, $lain] = [($this->punya)($this->siswa), ($this->punya)($this->siswa)];
    request()->cookies->set(Push::COOKIE, $ini);

    app(AccountManager::class)->changePassword($this->siswa, 'kata-sandi-tes', 'sandi-baru-sendiri', $this->siswa);

    expect([($this->ada)($ini), ($this->ada)($lain)])->toBe([true, false]);
})->group('push-aktif');

it('menolak sesi lama mendaftar lagi setelah kata sandinya diganti', function () {
    $this->actingAs($this->siswa)->get('/siswa/pinjaman')->assertOk();
    app(AccountManager::class)->changePassword($this->siswa->fresh(), 'kata-sandi-tes', 'sandi-baru-sendiri', $this->siswa);
    $this->app['auth']->forgetGuards();

    $this->postJson('/push/langganan', ($this->data)())->assertUnauthorized();
    expect(PushSubscription::count())->toBe(0);
})->group('push-aktif');

// Tampilan.

it('menampilkan status dari cookie perangkat tanpa membocorkan kunci privat', function (string $siapa, string $alamat) {
    $user = $this->{$siapa};
    $ini = ($this->punya)($user);
    $sidik = PushSubscription::sole()->endpoint_hash;

    $this->actingAs($user)->get($alamat)->assertOk()->assertSee('Notifikasi di perangkat ini')->assertSee('data-aktif="0"', false);
    $this->withCookie(Push::COOKIE, $ini)->get($alamat)->assertOk()
        ->assertSee('data-aktif="1"', false)->assertSee('data-sidik="'.$sidik.'"', false)
        ->assertSee('data-kunci="'.TestCase::kunciVapid()[0].'"', false)
        ->assertDontSee(TestCase::kunciVapid()[1], false)->assertDontSee('fcm.googleapis.com', false);
})->with([['siswa', '/siswa/pinjaman'], ['toolman', '/admin/meja'], ['kaprog', '/siswa/katalog']])->group('push-aktif');

it('tidak menampilkan saklar di halaman masuk dan untuk akun yang wajib ganti kata sandi', function () {
    $this->get('/siswa/login')->assertOk()->assertDontSee('pikat-push.js', false);

    $this->siswa->forceFill(['must_change_password' => true])->save();
    $this->actingAs($this->siswa)->get('/siswa/profil')->assertOk()->assertDontSee('pikat-push.js', false)->assertDontSee('Notifikasi di perangkat ini');
})->group('push-aktif');

it('mengajak hanya bila ada pengajuan yang menunggu, dan tidak selama pengenalan', function () {
    $this->siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();
    $ajakan = 'Mau dikabari saat disetujui?';
    $this->actingAs($this->siswa)->get('/siswa/pinjaman')->assertOk()->assertDontSee($ajakan);

    $unit = Asset::factory()->create();
    $pinjaman = app(BorrowingWorkflow::class)->request($this->siswa, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);
    $this->get('/siswa/pinjaman')->assertSee($ajakan);

    $this->siswa->forceFill(['pengenalan_dilihat_at' => null])->save();
    $this->actingAs($this->siswa->fresh())->get('/siswa/pinjaman')->assertDontSee($ajakan);

    $this->siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();
    $pinjaman->forceFill(['status' => BorrowingStatus::Rejected])->save();
    $this->actingAs($this->siswa->fresh())->get('/siswa/pinjaman')->assertDontSee($ajakan);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->actingAs($this->toolman)->get('/admin/meja')->assertSee('Mau dikabari di HP saat ada pengajuan?');
})->group('push-aktif');

it('meminta izin browser hanya dari ketukan', function () {
    $skrip = file_get_contents(public_path('js/pikat-push.js'));

    expect(substr_count($skrip, 'requestPermission'))->toBe(1)
        ->and(strpos($skrip, 'requestPermission'))->toBeGreaterThan(strpos($skrip, 'nyalakan() {'));
});
