<?php

use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Events\QrScannerDiterima;
use App\Events\QrScannerStatus;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\ScannerSession;
use App\Models\User;
use App\Services\LabelAsetService;
use App\Services\ScannerPairingService;
use App\Support\Realtime;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Cookie;

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->toolman2 = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman 2']);
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin TKJ']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Pak Kaprog']);
    $this->siswa = User::factory()->role(RoleName::Student)->create(['name' => 'Raka Pratama', 'class_name' => 'XI TKJ 1']);
    $this->guru = User::factory()->role(RoleName::Teacher)->create(['name' => 'Bu Guru']);

    $this->lokasi = Location::factory()->create(['name' => 'R. Toolman']);
    $this->kategori = Category::factory()->create(['name' => 'Jaringan']);
    $this->tipe = AssetType::create(['category_id' => $this->kategori->id, 'name' => 'Router']);
    $this->barang = CatalogItem::create([
        'category_id' => $this->kategori->id,
        'type_id' => $this->tipe->id,
        'model' => 'hEX RB750Gr3',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);

    $this->buatAset = fn (string $nomor, array $atribut = []): Asset => Asset::factory()
        ->for($this->barang, 'catalogItem')
        ->for($this->lokasi, 'location')
        ->create([
            'inventory_number' => $nomor,
            'condition_status' => ConditionStatus::Good,
            ...$atribut,
        ]);

    $this->cariCookieScanner = function ($respons): ?Cookie {
        foreach ($respons->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'pikat_scanner_hp') {
                return $cookie;
            }
        }

        return null;
    };
});

/* 1. Pembuatan & pencabutan sesi pairing di PC Toolman */

it('menolak tamu, siswa, guru, akun arsip, dan wajib ganti sandi saat membuat sesi pairing HP', function () {
    $this->postJson('/admin/scanner-hp/sesi')->assertUnauthorized();

    $arsip = User::factory()->role(RoleName::Toolman)->inactive()->create();
    $wajibGanti = User::factory()->role(RoleName::Toolman)->create();
    $wajibGanti->forceFill(['must_change_password' => true])->save();

    foreach ([$this->siswa, $this->guru, $arsip, $wajibGanti] as $ditolak) {
        $this->flushSession();
        $this->actingAs($ditolak)
            ->postJson('/admin/scanner-hp/sesi')
            ->assertForbidden();
    }

    expect(ScannerSession::count())->toBe(0);
});

it('mengizinkan Toolman, Admin, dan Kaprog membuat sesi pairing dan menyimpan token dalam bentuk hash SHA-256', function () {
    foreach ([$this->toolman, $this->admin, $this->kaprog] as $staf) {
        $this->flushSession();
        $respons = $this->actingAs($staf)
            ->postJson('/admin/scanner-hp/sesi')
            ->assertOk()
            ->assertJsonStructure(['channel_key', 'expires_at', 'expires_at_label', 'qr_svg']);

        expect((string) $respons->headers->get('Cache-Control'))->toContain('no-store')
            ->and($respons->json('qr_svg'))->toContain('<svg');

        $sesi = ScannerSession::where('user_id', $staf->id)->firstOrFail();

        expect(strlen($sesi->token_hash))->toBe(64)
            ->and(strlen($sesi->channel_key))->toBeGreaterThanOrEqual(48)
            ->and($sesi->channel_key)->toBe($respons->json('channel_key'))
            ->and($sesi->revoked_at)->toBeNull()
            ->and($sesi->expires_at->isFuture())->toBeTrue()
            ->and(array_key_exists('token_hash', $sesi->toArray()))->toBeFalse();
    }
});

it('mencabut sesi aktif lama milik staf yang sama saat membuat sesi pairing baru', function () {
    $layanan = app(ScannerPairingService::class);
    $pertama = $layanan->buatSesi($this->toolman);
    $kedua = $layanan->buatSesi($this->toolman);

    expect($pertama['session']->fresh()->revoked_at)->not->toBeNull()
        ->and($kedua['session']->fresh()->revoked_at)->toBeNull()
        ->and($layanan->validasiToken($pertama['token']))->toBeNull()
        ->and($layanan->validasiToken($kedua['token'])?->id)->toBe($kedua['session']->id);
});

it('mencabut sesi aktif lewat DELETE /admin/scanner-hp/sesi, menyiarkan status terputus, dan menjaga izin cabutSesi', function () {
    Event::fake([QrScannerStatus::class]);

    $layanan = app(ScannerPairingService::class);
    $hasil = $layanan->buatSesi($this->toolman);

    // Staf lain yang bukan Admin tidak boleh mencabut sesi milik toolman.
    expect(fn () => $layanan->cabutSesi($hasil['session'], $this->toolman2))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $this->actingAs($this->toolman)
        ->deleteJson('/admin/scanner-hp/sesi')
        ->assertOk()
        ->assertJson(['ok' => true]);

    expect($hasil['session']->fresh()->revoked_at)->not->toBeNull();

    Event::assertDispatched(QrScannerStatus::class, function (QrScannerStatus $event) use ($hasil): bool {
        return $event->broadcastOn()[0]->name === 'private-'.Realtime::kanalScanner($hasil['session']->channel_key)
            && $event->broadcastWith()['status'] === 'terputus';
    });

    // Admin boleh mencabut sesi milik staf lain.
    $baru = $layanan->buatSesi($this->toolman);
    $layanan->cabutSesi($baru['session'], $this->admin);
    expect($baru['session']->fresh()->revoked_at)->not->toBeNull();
});

it('otomatis mencabut sesi pairing aktif saat pemilik sesi logout', function () {
    $layanan = app(ScannerPairingService::class);
    $hasil = $layanan->buatSesi($this->toolman);

    event(new Logout('web', $this->toolman));

    expect($hasil['session']->fresh()->revoked_at)->not->toBeNull()
        ->and($layanan->validasiToken($hasil['token']))->toBeNull();
});

/* 2. Alur pairing PRG, cookie terisolasi, CSP ketat, dan halaman pemindai HP */

it('memasang cookie terisolasi saat pairing PRG, merender halaman pemindai HP dengan CSP ketat, dan tidak memberi akses panel Admin', function () {
    Event::fake([QrScannerStatus::class]);

    $hasil = app(ScannerPairingService::class)->buatSesi($this->toolman);
    $sesi = $hasil['session'];
    $token = $hasil['token'];

    $responsMasuk = $this->get("/admin/scanner-hp/masuk/{$token}");
    $responsMasuk->assertRedirect('/admin/scanner-hp');

    $cookie = ($this->cariCookieScanner)($responsMasuk);

    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and(strtolower((string) $cookie->getSameSite()))->toBe('lax')
        ->and($cookie->getPath())->toBe('/admin/scanner-hp')
        ->and($sesi->fresh()->last_seen_at)->not->toBeNull();

    Event::assertDispatched(QrScannerStatus::class, function (QrScannerStatus $event) use ($sesi): bool {
        return $event->broadcastOn()[0]->name === 'private-'.Realtime::kanalScanner($sesi->channel_key)
            && $event->broadcastWith()['status'] === 'terhubung';
    });

    // Halaman pemindai HP dapat diakses memakai cookie pairing tanpa login Admin.
    $responsScanner = $this->withCookie('pikat_scanner_hp', $token)
        ->get('/admin/scanner-hp')
        ->assertOk();

    $csp = (string) $responsScanner->headers->get('Content-Security-Policy');
    $html = $responsScanner->getContent();

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("script-src 'self'")
        ->toContain("style-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->not->toContain("'unsafe-inline'")
        ->not->toContain('unpkg.com')
        ->not->toContain('jsdelivr.net');

    expect((string) $responsScanner->headers->get('Cache-Control'))->toContain('no-store');

    expect($html)
        ->toContain('Pemindai HP')
        ->toContain('Terhubung ke PC')
        ->toContain('Keluar')
        ->toContain('adb reverse tcp:8080 tcp:8080')
        ->not->toContain('fi-sidebar')
        ->not->toContain('—');

    // Cookie sesi HP tidak pernah membuat autentikasi panel Admin.
    $this->assertGuest();

    $this->withCookie('pikat_scanner_hp', $token)
        ->get('/admin/meja')
        ->assertRedirect('/admin/login');

    $this->withCookie('pikat_scanner_hp', $token)
        ->get('/admin/aset')
        ->assertRedirect('/admin/login');
});

it('mencabut sesi saat menekan tombol Keluar dari HP', function () {
    Event::fake([QrScannerStatus::class]);

    $hasil = app(ScannerPairingService::class)->buatSesi($this->toolman);

    $this->withCookie('pikat_scanner_hp', $hasil['token'])
        ->post('/admin/scanner-hp/keluar')
        ->assertRedirect('/admin/scanner-hp');

    expect($hasil['session']->fresh()->revoked_at)->not->toBeNull();

    Event::assertDispatched(QrScannerStatus::class, fn (QrScannerStatus $event): bool => $event->broadcastWith()['status'] === 'terputus');

    $this->withCookie('pikat_scanner_hp', $hasil['token'])
        ->get('/admin/scanner-hp')
        ->assertUnauthorized()
        ->assertSee('Sesi pemindai berakhir, pindai ulang QR dari PC Toolman');
});

/* 3. Pengiriman QR dari HP (POST /admin/scanner-hp/kirim) */

it('mem-broadcast QrScannerDiterima dan menandai labeled_at secara idempoten saat HP mengirim kode QR', function () {
    Event::fake([QrScannerDiterima::class]);

    $aset = ($this->buatAset)('PIKAT-PER-39');
    app(LabelAsetService::class)->masukkanAntrean($aset, $this->toolman);

    $hasil = app(ScannerPairingService::class)->buatSesi($this->toolman);
    $sesi = $hasil['session'];
    $token = $hasil['token'];

    // Scan pertama menandai labeled_at dan mengosongkan antrean cetak.
    $this->withCredentials()
        ->withCookie('pikat_scanner_hp', $token)
        ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => '  pikat-per-39  '])
        ->assertOk()
        ->assertExactJson([
            'ok' => true,
            'inventory_number' => 'PIKAT-PER-39',
            'ditemukan' => true,
            'baru_ditandai' => true,
        ]);

    $asetSegar = $aset->fresh();
    $waktuLabel = $asetSegar->labeled_at;

    expect($waktuLabel)->not->toBeNull()
        ->and($asetSegar->label_queued_at)->toBeNull()
        ->and(AuditLog::where('action', 'asset.labeled')->where('subject_id', $aset->id)->where('user_id', $this->toolman->id)->count())->toBe(1);

    Event::assertDispatched(QrScannerDiterima::class, function (QrScannerDiterima $event) use ($sesi): bool {
        $payload = $event->broadcastWith();

        return $event->broadcastOn()[0]->name === 'private-'.Realtime::kanalScanner($sesi->channel_key)
            && $event->broadcastAs() === 'scanner.diterima'
            && $payload['inventory_number'] === 'PIKAT-PER-39'
            && $payload['baru_ditandai'] === true
            && is_string($payload['scanned_at']) && $payload['scanned_at'] !== '';
    });

    // Scan kedua bersifat idempoten: tidak mengubah labeled_at maupun menambah audit baru.
    $this->travel(5)->seconds();

    $this->withCredentials()
        ->withCookie('pikat_scanner_hp', $token)
        ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => 'PIKAT-PER-39'])
        ->assertOk()
        ->assertExactJson([
            'ok' => true,
            'inventory_number' => 'PIKAT-PER-39',
            'ditemukan' => true,
            'baru_ditandai' => false,
        ]);

    expect($aset->fresh()->labeled_at->equalTo($waktuLabel))->toBeTrue()
        ->and(AuditLog::where('action', 'asset.labeled')->where('subject_id', $aset->id)->count())->toBe(1);
});

it('tetap menyiarkan kode tidak dikenal dan menolak kode tidak valid pada POST /admin/scanner-hp/kirim', function () {
    Event::fake([QrScannerDiterima::class]);

    $hasil = app(ScannerPairingService::class)->buatSesi($this->toolman);

    $this->withCredentials()
        ->withCookie('pikat_scanner_hp', $hasil['token'])
        ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => 'pikat-kosong-99'])
        ->assertOk()
        ->assertExactJson([
            'ok' => true,
            'inventory_number' => 'PIKAT-KOSONG-99',
            'ditemukan' => false,
            'baru_ditandai' => false,
        ]);

    Event::assertDispatched(QrScannerDiterima::class, fn (QrScannerDiterima $event): bool => $event->broadcastWith()['inventory_number'] === 'PIKAT-KOSONG-99'
        && $event->broadcastWith()['baru_ditandai'] === false);

    foreach (['', '   ', "PIKAT-01\nDROP", 'https://contoh.id/aset?x=1'] as $tidakValid) {
        $this->withCredentials()
            ->withCookie('pikat_scanner_hp', $hasil['token'])
            ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => $tidakValid])
            ->assertUnprocessable();
    }
});

/* 4. Penolakan token kedaluwarsa, dicabut, palsu, dan pemilik diarsipkan */

it('menolak token kedaluwarsa, sesi dicabut, token palsu, dan pemilik diarsipkan di semua endpoint HP', function () {
    Event::fake([QrScannerDiterima::class, QrScannerStatus::class]);

    $layanan = app(ScannerPairingService::class);
    $kedaluwarsa = $layanan->buatSesi($this->toolman);
    $kedaluwarsa['session']->forceFill(['expires_at' => now()->subMinute()])->save();

    $dicabut = $layanan->buatSesi($this->toolman2);
    $layanan->cabutSesi($dicabut['session'], $this->toolman2);

    $arsip = User::factory()->role(RoleName::Toolman)->create();
    $milikArsip = $layanan->buatSesi($arsip);
    $arsip->forceFill(['archived_at' => now()])->save();

    foreach ([$kedaluwarsa['token'], $dicabut['token'], $milikArsip['token'], 'token-palsu-tidak-ada'] as $tokenBuruk) {
        $this->get("/admin/scanner-hp/masuk/{$tokenBuruk}")
            ->assertUnauthorized()
            ->assertSee('Sesi pemindai berakhir, pindai ulang QR dari PC Toolman');

        $this->withCookie('pikat_scanner_hp', $tokenBuruk)
            ->get('/admin/scanner-hp')
            ->assertUnauthorized()
            ->assertSee('Sesi pemindai berakhir, pindai ulang QR dari PC Toolman');

        $this->withCredentials()
            ->withCookie('pikat_scanner_hp', $tokenBuruk)
            ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => 'PIKAT-PER-39'])
            ->assertUnauthorized();
    }

    // Tanpa cookie sama sekali juga ditolak.
    $this->get('/admin/scanner-hp')->assertUnauthorized();
    $this->postJson('/admin/scanner-hp/kirim', ['inventory_number' => 'PIKAT-PER-39'])->assertUnauthorized();

    Event::assertNotDispatched(QrScannerDiterima::class);
});

/* 5. Otorisasi private channel Reverb scanner.{channel_key} */

it('mengizinkan hanya pemilik sesi aktif berlangganan private channel scanner.{channel_key}', function () {
    $layanan = app(ScannerPairingService::class);
    $hasil = $layanan->buatSesi($this->toolman);
    $kanal = 'private-'.Realtime::kanalScanner($hasil['session']->channel_key);

    // Pemilik sesi aktif diizinkan.
    $this->actingAs($this->toolman)
        ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $kanal])
        ->assertOk()
        ->assertJsonStructure(['auth']);

    // Tamu ditolak.
    $this->flushSession();
    auth()->logout();
    $this->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $kanal])
        ->assertForbidden();

    // Staf lain (termasuk Admin) dan siswa ditolak.
    foreach ([$this->toolman2, $this->admin, $this->siswa] as $orangLain) {
        $this->flushSession();
        $this->actingAs($orangLain)
            ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $kanal])
            ->assertForbidden();
    }

    // Sesi yang dicabut ditolak walau oleh pemiliknya sendiri.
    $layanan->cabutSesi($hasil['session'], $this->toolman);
    $this->flushSession();
    $this->actingAs($this->toolman)
        ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $kanal])
        ->assertForbidden();

    // Sesi yang kedaluwarsa juga ditolak.
    $baru = $layanan->buatSesi($this->toolman);
    $baru['session']->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->actingAs($this->toolman)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-'.Realtime::kanalScanner($baru['session']->channel_key),
        ])
        ->assertForbidden();
})->group('realtime-aktif');

/* 6. Integrasi tombol Hubungkan HP, modal pairing, dan bundling Vite */

it('menampilkan tombol Hubungkan HP dan modal pairing di MejaToolman serta ManageAssets, dan tidak di panel Siswa', function () {
    $htmlMeja = $this->actingAs($this->toolman)->get('/admin/meja')->assertOk()->getContent();

    expect($htmlMeja)
        ->toContain('Hubungkan HP')
        ->toContain('data-pikat-hp-trigger')
        ->toContain('data-pikat-hp-modal')
        ->toContain('name="pikat-scanner-hp"')
        ->not->toContain('—');

    Filament::setCurrentPanel('admin');
    Livewire::test(ManageAssets::class)
        ->assertActionVisible('hubungkanHp')
        ->assertSee('Hubungkan HP')
        ->assertSeeHtml('data-pikat-hp-trigger');

    $this->flushSession();
    $htmlSiswa = $this->actingAs($this->siswa)->get('/siswa/katalog')->assertOk()->getContent();

    expect($htmlSiswa)
        ->not->toContain('data-pikat-hp-modal')
        ->not->toContain('name="pikat-scanner-hp"');
});

it('membundel pikat-scanner-hp secara lokal via Vite dengan lazy import ke pikat-qr-scan tanpa CDN', function () {
    $manifestPath = public_path('build/manifest.json');
    expect(is_file($manifestPath))->toBeTrue();

    $manifest = json_decode(file_get_contents($manifestPath), true);
    $entry = $manifest['resources/js/pikat-scanner-hp.js'] ?? null;

    expect($entry)->not->toBeNull()
        ->and($entry['dynamicImports'] ?? [])->toContain('resources/js/pikat-qr-scan.js')
        ->and($entry['imports'] ?? [])->not->toContain('resources/js/pikat-qr-scan.js')
        ->and(is_file(public_path('build/'.$entry['file'])))->toBeTrue();

    $sumber = file_get_contents(resource_path('js/pikat-scanner-hp.js'))
        .file_get_contents(public_path('css/pikat-scanner-hp.css'));

    expect($sumber)
        ->not->toContain('unpkg.com')
        ->not->toContain('jsdelivr.net')
        ->not->toContain('cdnjs.cloudflare.com')
        ->not->toContain('—')
        ->not->toContain('height: 100% !important');

    expect(file_get_contents(resource_path('js/pikat-qr-scan.js')))
        ->toContain('useBarCodeDetectorIfSupported: true')
        ->not->toContain('aspectRatio: 1.333');
});

it('menyediakan endpoint status cadangan sesi HP yang mengembalikan urutan scan terakhir secara aman', function () {
    Event::fake([QrScannerDiterima::class, QrScannerStatus::class]);

    $this->getJson('/admin/scanner-hp/sesi/status')->assertUnauthorized();
    $this->actingAs($this->siswa)->getJson('/admin/scanner-hp/sesi/status')->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->toolman)
        ->getJson('/admin/scanner-hp/sesi/status')
        ->assertOk()
        ->assertJson(['aktif' => false, 'terhubung' => false, 'last_scan_seq' => 0]);

    $hasil = app(ScannerPairingService::class)->buatSesi($this->toolman);
    app(ScannerPairingService::class)->catatTerhubung($hasil['session']);

    $this->withCredentials()
        ->withCookie('pikat_scanner_hp', $hasil['token'])
        ->postJson('/admin/scanner-hp/kirim', ['inventory_number' => 'PIKAT-PER-39'])
        ->assertOk();

    $this->actingAs($this->toolman)
        ->getJson('/admin/scanner-hp/sesi/status')
        ->assertOk()
        ->assertJson([
            'aktif' => true,
            'terhubung' => true,
            'channel_key' => $hasil['session']->channel_key,
            'last_scan_seq' => 1,
            'last_scan_code' => 'PIKAT-PER-39',
        ]);
});

it('mengizinkan origin localhost pada Reverb saat APP_URL HTTP lokal dan tetap ketat saat HTTPS', function () {
    $lama = $_ENV['APP_URL'] ?? null;

    try {
        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'http://192.168.10.2:8080';
        $lokal = (require config_path('reverb.php'))['apps']['apps'][0]['allowed_origins'];
        expect($lokal)->toBe(['192.168.10.2', 'localhost', '127.0.0.1']);

        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://pikat.sekolah.sch.id';
        $https = (require config_path('reverb.php'))['apps']['apps'][0]['allowed_origins'];
        expect($https)->toBe(['pikat.sekolah.sch.id']);
    } finally {
        if ($lama === null) {
            unset($_ENV['APP_URL'], $_SERVER['APP_URL']);
        } else {
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $lama;
        }
    }
});
