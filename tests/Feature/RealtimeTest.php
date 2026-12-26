<?php

use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Events\AdaKabarBaru;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ListFollowUps;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Filament\Support\LoncengPikat;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\PengajuanDisetujui;
use App\Services\BorrowingWorkflow;
use App\Services\SinyalRealtime;
use App\Support\Realtime;
use Filament\Facades\Filament;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/** Pengganti Reverb: mencatat siaran, atau gagal bila diminta. */
class PenyiarRekaman extends NullBroadcaster
{
    /** @var list<array{kanal: list<string>, event: string, isi: array<mixed>}> */
    public array $siaran = [];

    public int $percobaan = 0;

    public bool $mati = false;

    public function broadcast(array $channels, $event, array $payload = []): void
    {
        $this->percobaan++;

        if ($this->mati) {
            throw new RuntimeException('cURL error 7: Failed to connect (see https://curl.se) for http://reverb:8080/apps/id-tes/events rahasia-tes');
        }

        unset($payload['socket']);
        $this->siaran[] = ['kanal' => array_map('strval', $channels), 'event' => $event, 'isi' => $payload];
    }
}

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->toolman2 = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->siswa = User::factory()->create();
    $this->barang = CatalogItem::factory()->create(['name' => 'Router']);
    $this->unit = Asset::factory()->for($this->barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $this->rekam = function (): PenyiarRekaman {
        $penyiar = new PenyiarRekaman;
        Broadcast::extend('rekaman', fn () => $penyiar);
        Broadcast::purge('reverb');
        config(['broadcasting.connections.reverb.driver' => 'rekaman']);

        return $penyiar;
    };
    $this->ajukan = fn (): Borrowing => $this->flow->request($this->siswa, 'Praktik', now()->addDays(2), [$this->barang->id => 1]);
    $this->setujui = fn (Borrowing $pinjaman): Borrowing => $this->flow
        ->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $this->unit->id], now()->addDays(2));
    $this->kanal = fn (User ...$user): array => array_map(fn (User $u): string => 'private-App.Models.User.'.$u->id, $user);
    $this->otorisasi = fn (User $pemilik) => $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678', 'channel_name' => 'private-'.Realtime::kanal($pemilik->id),
    ]);
});

// Saklar mati (bawaan).

it('tidak menyiarkan apa pun dan tidak memasang apa pun bila saklarnya mati', function () {
    Event::fake([AdaKabarBaru::class]);
    ($this->setujui)(($this->ajukan)());

    Event::assertNotDispatched(AdaKabarBaru::class);
    expect(config('filament.broadcasting.echo'))->toBeNull()
        ->and(config('broadcasting.default'))->not->toBe('reverb')
        ->and(collect(Route::getRoutes()->getRoutes())->contains(fn ($rute) => str_starts_with($rute->uri(), 'broadcasting')))->toBeFalse();

    $this->actingAs($this->toolman)->get('/admin/meja')->assertOk()
        ->assertDontSee('new window.EchoFactory', false)->assertDontSee('pikat-realtime.js', false);
});

it('mati bila PIKAT_REALTIME kosong atau tidak diisi', function (?string $nilai) {
    $lama = $_ENV['PIKAT_REALTIME'];
    unset($_ENV['PIKAT_REALTIME'], $_SERVER['PIKAT_REALTIME']);
    putenv('PIKAT_REALTIME');
    if ($nilai !== null) {
        $_ENV['PIKAT_REALTIME'] = $_SERVER['PIKAT_REALTIME'] = $nilai;
    }

    try {
        expect((require config_path('pikat.php'))['realtime']['aktif'])->toBeFalse();
    } finally {
        $_ENV['PIKAT_REALTIME'] = $_SERVER['PIKAT_REALTIME'] = $lama;
    }
})->with(['tidak diisi' => [null], 'kosong' => [''], 'false' => ['false']]);

// Sinyal dari server.

it('menyiarkan pengajuan baru ke tiap Toolman aktif saja, dalam satu kiriman', function () {
    $this->toolman2->forceFill(['archived_at' => now()])->save();
    $toolman3 = User::factory()->role(RoleName::Toolman)->create();
    $penyiar = ($this->rekam)();
    ($this->ajukan)();

    expect($penyiar->siaran)->toBe([
        ['kanal' => ($this->kanal)($this->toolman, $toolman3), 'event' => 'database-notifications.sent', 'isi' => []],
    ]);
})->group('realtime-aktif');

it('menyiarkan persetujuan hanya ke siswanya, tanpa data apa pun', function () {
    $penyiar = ($this->rekam)();
    $pinjaman = ($this->ajukan)();
    $penyiar->siaran = [];
    ($this->setujui)($pinjaman);

    expect($penyiar->siaran)->toBe([
        ['kanal' => ($this->kanal)($this->siswa), 'event' => 'database-notifications.sent', 'isi' => []],
    ]);
})->group('realtime-aktif');

it('menyiarkan setelah transaksi tersimpan, dan tidak sama sekali bila dibatalkan', function () {
    $penyiar = ($this->rekam)();

    DB::transaction(function () use ($penyiar) {
        ($this->ajukan)();
        expect($penyiar->percobaan)->toBe(0);
    });
    expect($penyiar->percobaan)->toBe(1);

    $pinjaman = Borrowing::sole();
    expect(fn () => DB::transaction(function () use ($pinjaman) {
        ($this->setujui)($pinjaman);
        throw new RuntimeException('gagal sesudahnya');
    }))->toThrow(RuntimeException::class, 'gagal sesudahnya');

    expect($penyiar->percobaan)->toBe(1);
})->group('realtime-aktif');

it('tetap menyimpan pengajuan, persetujuan, dan penerimaan beserta notifikasinya saat Reverb tidak bisa dihubungi', function () {
    // Driver Reverb sungguhan ke port yang tertutup.
    config(['broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 9]);
    Broadcast::purge('reverb');
    Log::spy();

    $pinjaman = ($this->setujui)(($this->ajukan)());
    $this->flow->checkout($pinjaman, $this->toolman);
    $this->flow->receive($pinjaman->fresh(), $this->toolman, $pinjaman->items()->pluck('id')->all());

    expect($pinjaman->fresh()->status)->not->toBe(BorrowingStatus::Active)
        ->and(DB::table('inspections')->whereNotNull('received_at')->count())->toBe(1)
        ->and($this->toolman->notifications()->count())->toBe(1)
        ->and($this->siswa->notifications()->where('type', PengajuanDisetujui::class)->count())->toBe(1);
    Log::shouldHaveReceived('warning')->once();
})->group('realtime-aktif');

it('mencatat satu baris log tanpa rahasia lalu melewati sinyal selama 30 detik', function () {
    $penyiar = ($this->rekam)();
    $penyiar->mati = true;
    Log::spy();

    foreach (range(1, 5) as $_) {
        app(SinyalRealtime::class)->kirim([$this->siswa->id]);
    }

    expect($penyiar->percobaan)->toBe(1);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $pesan): bool => str_contains($pesan, 'dilewati 30 detik')
        && str_contains($pesan, 'Failed to connect')
        && ! str_contains($pesan, 'http') && ! str_contains($pesan, 'id-tes') && ! str_contains($pesan, 'rahasia-tes'));
    Log::shouldNotHaveReceived('error');
})->group('realtime-aktif');

it('menyiarkan lagi setelah Reverb pulih', function () {
    $penyiar = ($this->rekam)();
    $penyiar->mati = true;
    Log::spy();
    $kirim = fn () => app(SinyalRealtime::class)->kirim([$this->siswa->id]);

    $kirim();
    $penyiar->mati = false;
    $kirim();
    expect($penyiar->siaran)->toBe([]);

    $this->travel(SinyalRealtime::JEDA_DETIK + 1)->seconds();
    $kirim();
    $kirim();

    expect($penyiar->siaran)->toHaveCount(2);
    Log::shouldHaveReceived('warning')->once();
})->group('realtime-aktif');

it('tidak menggagalkan transaksi bila cache ikut bermasalah', function () {
    ($this->rekam)();
    Cache::shouldReceive('has')->andThrow(new RuntimeException('cache mati'));
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache mati'));
    Log::spy();

    DB::transaction(fn () => app(SinyalRealtime::class)->kirim([$this->siswa->id]));

    Log::shouldHaveReceived('warning')->once();
})->group('realtime-aktif');

it('membatasi waktu kirim ke Reverb satu detik di pengaturan yang benar-benar dipakai pustakanya', function () {
    $pusher = Broadcast::connection('reverb')->getPusher();

    expect($pusher->getSettings()['timeout'])->toBe(1)
        ->and(config('broadcasting.connections.reverb.client_options.connect_timeout'))->toBe(1);
})->group('realtime-aktif');

// Otorisasi kanal.

it('mengizinkan pemilik mendengar kanalnya sendiri', function () {
    $this->actingAs($this->siswa);

    ($this->otorisasi)($this->siswa)->assertOk()->assertJsonStructure(['auth']);
})->group('realtime-aktif');

it('menolak pengguna lain, akun arsip, dan tamu', function () {
    ($this->otorisasi)($this->siswa)->assertForbidden();

    $this->actingAs($this->toolman);
    ($this->otorisasi)($this->siswa)->assertForbidden();

    $this->siswa->forceFill(['archived_at' => now()])->save();
    $this->actingAs($this->siswa);
    ($this->otorisasi)($this->siswa)->assertForbidden();
})->group('realtime-aktif');

it('membatasi asal koneksi ke host APP_URL dan menolak event dari klien', function () {
    $lama = $_ENV['APP_URL'] ?? null;
    $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://pikat.sekolah.test:8443';

    try {
        $app = (require config_path('reverb.php'))['apps']['apps'][0];
        $alamat = (require config_path('pikat.php'))['realtime'];
    } finally {
        if ($lama === null) {
            unset($_ENV['APP_URL'], $_SERVER['APP_URL']);
        } else {
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $lama;
        }
    }

    expect($app['allowed_origins'])->toBe(['pikat.sekolah.test'])
        ->and($app['accept_client_events_from'])->toBe('none')
        ->and($alamat)->toBe(['aktif' => true, 'host' => 'pikat.sekolah.test', 'skema' => 'https', 'port' => 443]);
})->group('realtime-aktif');

// Browser.

it('memasang Echo dan pendengar di kedua panel tanpa membocorkan rahasia', function (string $peran, string $alamat) {
    $pengguna = $this->{$peran};

    $this->actingAs($pengguna)->get($alamat)->assertOk()
        ->assertSee('new window.EchoFactory', false)
        ->assertSee('kunci-publik-tes', false)
        ->assertSee('js/pikat-realtime.js', false)
        ->assertSee('data-kanal="App.Models.User.'.$pengguna->id.'"', false)
        ->assertDontSee('rahasia-tes', false)->assertDontSee('id-tes', false);
})->with([
    'siswa' => ['siswa', '/siswa/pinjaman'],
    'toolman' => ['toolman', '/admin/meja'],
])->group('realtime-aktif');

it('tidak menyambung dari halaman login', function (string $alamat) {
    $this->get($alamat)->assertOk()->assertDontSee('new window.EchoFactory', false)->assertDontSee('pikat-realtime.js', false);
})->with(['/siswa/login', '/admin/login'])->group('realtime-aktif');

it('hanya memakai WebSocket, tidak pernah server pusher.com', function () {
    expect(Realtime::echo())->toMatchArray(['broadcaster' => 'reverb', 'enabledTransports' => ['ws', 'wss']])
        ->not->toHaveKey('secret');
})->group('realtime-aktif');

it('menandai layar yang ikut disegarkan, juga saat aksinya terpasang', function (string $kelas, string $peran, string $panel) {
    Filament::setCurrentPanel($panel);
    $this->actingAs($this->{$peran});
    $layar = Livewire::test($kelas);
    if (method_exists($layar->instance(), 'loadTable')) {
        $layar->call('loadTable');
    }

    $layar->assertSeeHtml('data-pikat-segar');
})->with([
    'antrean' => [AntreanPersetujuan::class, 'toolman', 'admin'],
    'tindak lanjut' => [ListFollowUps::class, 'kaprog', 'admin'],
    'pinjaman saya' => [PinjamanSaya::class, 'siswa', 'student'],
    'katalog' => [Katalog::class, 'siswa', 'student'],
]);

it('menyegarkan lonceng yang masih kosong saat ada sinyal', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->siswa);
    $lonceng = Livewire::test(LoncengPikat::class)->assertDispatched('pikat-lonceng', fn (string $n, array $isi) => $isi['belum'] === 0);

    ($this->setujui)(($this->ajukan)());
    expect(DatabaseNotification::query()->whereMorphedTo('notifiable', $this->siswa)->count())->toBe(1);

    $lonceng->dispatch('databaseNotificationsSent')->assertDispatched('pikat-lonceng', fn (string $n, array $isi) => $isi['belum'] === 1);
    // Pendengar Filament mati, jadi satu sinyal tidak memuat lonceng dua kali.
    expect($lonceng->instance()->getBroadcastChannel())->toBeNull();
});

it('menunda penyegaran dengan penahan polling dan menyegarkan sekali setelah tersambung lagi', function () {
    $skrip = file_get_contents(public_path('js/pikat-realtime.js'));

    expect($skrip)->toContain('pikatPolling?.ditahan(')->toContain('databaseNotificationsSent')
        ->toContain('.subscribed(')->toContain('pernahTersambung')
        ->and(file_get_contents(public_path('js/pikat-polling.js')))->toContain('window.pikatPolling = { ditahan }');
});

// bin/siapkan-env realtime.

it('mengisi kunci acak tanpa mencetaknya dan tanpa mengubah nilai lain', function (string $url, string $port, string $portBrowser, string $bind) {
    $folder = sys_get_temp_dir().'/siapkan-env-'.bin2hex(random_bytes(4));
    mkdir("{$folder}/bin", recursive: true);
    copy(base_path('bin/siapkan-env'), "{$folder}/bin/siapkan-env");
    $awal = "# komentar\nAPP_URL={$url}\nAPP_PORT={$port}\nAPP_KEY=base64:rahasia/lama+==\nAPP_NAME=\"a b&c \\\\ \$x\"\nPIKAT_REALTIME=false\nCOMPOSE_PROFILES=lain\n";
    file_put_contents("{$folder}/.env", $awal);
    $jalankan = fn (string $mode) => Process::path($folder)->run(['bash', 'bin/siapkan-env', $mode]);
    $baca = function () use ($folder): array {
        preg_match_all('/^([A-Z_]+)=(.*)$/m', file_get_contents("{$folder}/.env"), $cocok);

        return array_combine($cocok[1], $cocok[2]);
    };

    try {
        $hasil = $jalankan('realtime');
        $env = $baca();
        expect($hasil->exitCode())->toBe(0, $hasil->errorOutput())
            ->and($env)->toMatchArray(['PIKAT_REALTIME' => 'true', 'COMPOSE_PROFILES' => 'lain,realtime',
                'PIKAT_REALTIME_PORT' => $portBrowser, 'REVERB_PORT_HOST' => $bind, 'APP_KEY' => 'base64:rahasia/lama+==', 'APP_NAME' => '"a b&c \\\\ $x"'])
            ->and(strlen($env['REVERB_APP_SECRET']))->toBe(48)
            ->and($hasil->output().$hasil->errorOutput())->not->toContain($env['REVERB_APP_SECRET'])->not->toContain($env['REVERB_APP_KEY'])
            ->and(file_get_contents(glob("{$folder}/.env.bak-*")[0]))->toBe($awal);

        $jalankan('realtime');
        expect($baca())->toBe($env);

        $jalankan('realtime-mati');
        expect($baca())->toMatchArray(['PIKAT_REALTIME' => 'false', 'COMPOSE_PROFILES' => 'lain', 'REVERB_APP_SECRET' => $env['REVERB_APP_SECRET']]);
    } finally {
        Process::run(['rm', '-rf', $folder]);
    }
})->with([
    'lokal' => ['http://192.168.10.5:8080', '8080', '8090', '8090'],
    'lokal terikat IP' => ['http://192.168.10.5:8081', '192.168.10.5:8081', '8090', '192.168.10.5:8090'],
    'lewat https' => ['https://pikat.sekolah.test', '127.0.0.1:8081', '', '127.0.0.1:8090'],
]);

it('menyalakan container reverb hanya lewat profil realtime, tanpa database', function (string $berkas) {
    preg_match('/^  reverb:\n(.*?)\n\n/ms', file_get_contents(base_path($berkas)), $cocok);

    expect($cocok[1] ?? '')->toContain('profiles: ["realtime"]')->toContain('user: www-data')->toContain('CACHE_STORE: array')
        ->toContain('http://localhost:8080/up')->toContain('logging: *logging')->not->toContain('db-data')->not->toContain('app-storage');
})->with(['docker-compose.yml', 'docker-compose.prod.yml']);
