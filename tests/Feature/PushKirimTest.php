<?php

use App\Enums\BorrowingStatus;
use App\Enums\ComponentStatus;
use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Jobs\KirimPush;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\DemoRoom;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\PushSubscription;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\BarangTerlambat;
use App\Notifications\KelengkapanBelumKembali;
use App\Notifications\KelengkapanSelesai;
use App\Notifications\KerusakanDiteruskan;
use App\Notifications\MasukanBaru;
use App\Notifications\PemberitahuanPikat;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PengajuanDitolak;
use App\Notifications\PermintaanDiserahkan;
use App\Notifications\PesanBaru;
use App\Notifications\SanksiDicabut;
use App\Notifications\SanksiDijatuhkan;
use App\Notifications\TambahWaktuDiminta;
use App\Notifications\TambahWaktuDisetujui;
use App\Notifications\TambahWaktuDitolak;
use App\Notifications\WaktuKembaliLewat;
use App\Services\BorrowingWorkflow;
use App\Services\LanggananPush;
use App\Services\LayananPush;
use App\Services\Pemberitahuan;
use App\Services\PengirimPush;
use App\Support\IsiPush;
use App\Support\Push;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

const RAHASIA_PUSH = ['Zulaikha', 'Karangan', 'TKJ', 'XII', 'ALASAN-RAHASIA', 'PESAN-RAHASIA', 'sanksi'];

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->toolman2 = User::factory()->role(RoleName::Toolman)->create();
    $this->siswa = User::factory()->create(['name' => 'Zulaikha Karangan', 'class_name' => 'XII TKJ 3']);
    $this->barang = CatalogItem::factory()->create(['name' => 'Router']);
    $this->unit = Asset::factory()->for($this->barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $this->daftar = function (User ...$semua): void {
        foreach ($semua as $user) {
            $perangkat = (string) Str::uuid();
            app(LanggananPush::class)->daftar($user, $perangkat, [
                'endpoint' => "https://fcm.googleapis.com/fcm/send/ALAMAT-{$perangkat}", 'p256dh' => TestCase::pasanganKunci()[0],
                'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            ], 'Android, Chrome');
        }
    };
    /** Layanan push tiruan. Permintaannya dicatat di $this->terkirim. */
    $this->terkirim = [];
    $this->layanan = function (mixed ...$jawaban): void {
        $tumpukan = HandlerStack::create(new MockHandler($jawaban));
        $tumpukan->push(Middleware::history($this->terkirim));
        $this->app->instance(LayananPush::class, new LayananPush(new Client(['handler' => $tumpukan, 'http_errors' => false, 'allow_redirects' => false])));
    };
    $this->kerjakan = fn () => $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'push', '--stop-when-empty' => true, '--memory' => 2048, '--tries' => 3, '--sleep' => 0])->run();
    $this->titip = fn (?User $user = null) => app(Pemberitahuan::class)->ke($user ?? $this->siswa, new SanksiDicabut(collect()));
    $this->ajukan = fn (): Borrowing => $this->flow->request($this->siswa, 'Praktik', now()->addDays(2), [$this->barang->id => 1]);
    $this->setujui = fn (Borrowing $pinjaman): Borrowing => $this->flow
        ->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $this->unit->id], now()->addDays(2));
});

// Menitipkan ke antrean.

it('menitipkan ke penerima yang sama persis dengan lonceng', function () {
    Queue::fake();
    $ruang = DemoRoom::query()->forceCreate(['kode' => 'TES', 'created_at' => now(), 'last_active_at' => now()]);
    $arsip = User::factory()->role(RoleName::Toolman)->create();
    $demo = User::factory()->role(RoleName::Toolman)->create();
    $kaprog = User::factory()->role(RoleName::Kaprog)->create();
    ($this->daftar)($this->toolman, $this->toolman, $this->toolman2, $this->siswa, $arsip, $demo, $kaprog);
    $arsip->forceFill(['archived_at' => now()])->save();
    $demo->forceFill(['demo_room_id' => $ruang->id])->save();

    $pinjaman = ($this->ajukan)();
    $penerima = Queue::pushed(KirimPush::class)->pluck('idPengguna');
    $lonceng = DB::table('notifications')->where('type', PengajuanBaru::class)->pluck('notifiable_id');

    // Toolman pertama punya dua perangkat.
    expect($penerima->sort()->values()->all())->toBe([$this->toolman->id, $this->toolman->id, $this->toolman2->id])
        ->and($penerima->unique()->values()->all())->toEqualCanonicalizing($lonceng->all());

    ($this->setujui)($pinjaman);
    expect(Queue::pushed(KirimPush::class)->slice(3)->pluck('idPengguna')->all())->toBe([$this->siswa->id]);
    Queue::assertPushedOn('push', KirimPush::class);
    expect(Queue::pushed(KirimPush::class)->every(fn (KirimPush $satu): bool => $satu->connection === 'database'))->toBeTrue();
})->group('push-aktif');

it('tidak mengirimi pelaku, akun arsip, dan akun ruang demo', function () {
    Queue::fake();
    ($this->daftar)($this->siswa);

    app(Pemberitahuan::class)->ke($this->siswa, new SanksiDicabut(collect()), pelaku: $this->siswa);
    $ruang = DemoRoom::query()->forceCreate(['kode' => 'TES', 'created_at' => now(), 'last_active_at' => now()]);
    foreach ([['demo_room_id' => $ruang->id], ['archived_at' => now()]] as $keadaan) {
        $this->siswa->forceFill($keadaan)->save();
        ($this->titip)();
    }

    Queue::assertNothingPushed();
})->group('push-aktif');

it('tidak membuat pekerjaan tanpa perangkat terdaftar atau bila transaksinya batal', function () {
    Queue::fake();
    ($this->ajukan)();
    Queue::assertNothingPushed();

    ($this->daftar)($this->siswa);
    expect(fn () => DB::transaction(function () {
        ($this->setujui)(Borrowing::sole());
        Queue::assertNothingPushed();
        throw new RuntimeException('gagal sesudahnya');
    }))->toThrow(RuntimeException::class);
    Queue::assertNothingPushed();

    DB::transaction(fn () => ($this->setujui)(Borrowing::sole()));
    Queue::assertPushed(KirimPush::class, 1);
})->group('push-aktif');

it('tidak membuat pekerjaan bila saklarnya mati', function () {
    Queue::fake();
    config(['pikat.push.aktif' => true]);
    ($this->daftar)($this->siswa, $this->toolman);
    config(['pikat.push.aktif' => false]);
    ($this->setujui)(($this->ajukan)());

    Queue::assertNothingPushed();
});

it('menggabungkan kabar petugas dan memisahkan kabar peminjam', function () {
    Queue::fake();
    ($this->daftar)($this->siswa, $this->toolman);
    $lain = User::factory()->create();
    $this->flow->request($lain, 'Praktik', now()->addDays(2), [CatalogItem::factory()->has(Asset::factory())->create()->id => 1]);
    ($this->setujui)(($this->ajukan)());
    ($this->titip)();
    ($this->titip)();

    $isi = Queue::pushed(KirimPush::class)->groupBy('idPengguna')->map(fn ($satu) => $satu->pluck('isi'));
    expect($isi[$this->toolman->id])->toHaveCount(2)->and($isi[$this->toolman->id]->pluck('tag')->unique())->toHaveCount(1)
        ->and($isi[$this->toolman->id]->every(fn (IsiPush $satu): bool => $satu->gabung && $satu->penting))->toBeTrue()
        ->and($isi[$this->siswa->id])->toHaveCount(3)
        ->and($isi[$this->siswa->id]->pluck('tag')->unique())->toHaveCount(3)
        ->and($isi[$this->siswa->id]->contains(fn (IsiPush $satu): bool => $satu->gabung || $satu->penting))->toBeFalse();
})->group('push-aktif');

it('tetap menyimpan pengajuan, persetujuan, dan penerimaan bila antreannya galat', function () {
    ($this->daftar)($this->siswa, $this->toolman);
    $antrean = Mockery::mock(app(Dispatcher::class));
    $antrean->shouldReceive('dispatch')->andThrow(new RuntimeException('insert into jobs ISI-BARIS'));
    $this->app->instance(Dispatcher::class, $antrean);
    Log::spy();

    $pinjaman = ($this->setujui)(($this->ajukan)());
    $this->flow->checkout($pinjaman, $this->toolman);
    $this->flow->receive($pinjaman->fresh(), $this->toolman, $pinjaman->items()->pluck('id')->all());

    expect($pinjaman->fresh()->status)->not->toBe(BorrowingStatus::Active)
        ->and(DB::table('inspections')->whereNotNull('received_at')->count())->toBe(1)
        ->and($this->toolman->notifications()->count())->toBe(1)
        ->and($this->siswa->notifications()->where('type', PengajuanDisetujui::class)->count())->toBe(1);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan): bool => str_contains($pesan, 'gagal dititipkan') && ! str_contains($pesan, 'ISI-BARIS'));
})->group('push-aktif');

// Isi di layar HP.

it('tidak menyebut nama siswa, kelas, alasan, isi pesan, atau sanksi di notifikasi jenis apa pun', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)())->load('items.asset', 'items.components', 'user');
    $pinjaman->forceFill(['rejection_reason' => 'ALASAN-RAHASIA', 'approved_due_at' => now()->addDay()]);
    $permintaan = (clone $pinjaman)->forceFill(['type' => 'request']);
    $item = $pinjaman->items->sole();
    $kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $tambah = (new DueExtension)->forceFill(['requested_due_at' => now()->addDays(3), 'granted_due_at' => now()->addDays(3), 'reason' => 'ALASAN-RAHASIA', 'decision_note' => 'ALASAN-RAHASIA'])
        ->setRelation('borrowing', $pinjaman);
    $kasus = (new FollowUp)->forceFill(['id' => 7, 'notes' => 'ALASAN-RAHASIA'])->setRelation('asset', $this->unit)->setRelation('student', $this->siswa)->setRelation('borrowingItem', $item);
    $pesan = (new FollowUpMessage)->forceFill(['body' => 'PESAN-RAHASIA'])->setRelation('sender', $kaprog)->setRelation('followUp', $kasus);
    $sanksi = (new BorrowingSanction)->forceFill(['reason' => 'late_return'])->setRelation('borrowing', $pinjaman);
    $bagian = BorrowingComponent::query()->create(['borrowing_item_id' => $item->id, 'component_name_snapshot' => 'Adaptor', 'required_quantity' => 1, 'issued_quantity' => 1]);
    $kelengkapan = fn (ComponentStatus $status) => $bagian->newCollection([(clone $bagian)->forceFill(['verification_status' => $status])->setRelation('borrowingItem', $item->setRelation('borrowing', $pinjaman))]);

    $contoh = [
        BarangTerlambat::class => [new BarangTerlambat($pinjaman)],
        KelengkapanBelumKembali::class => [new KelengkapanBelumKembali($pinjaman, $kelengkapan(ComponentStatus::PendingVerification))],
        KelengkapanSelesai::class => array_map(fn (ComponentStatus $status) => new KelengkapanSelesai($pinjaman, $kelengkapan($status), true), ComponentStatus::cases()),
        KerusakanDiteruskan::class => [new KerusakanDiteruskan($kasus)],
        MasukanBaru::class => [new MasukanBaru((new SurveyResponse)->forceFill(['id' => 3, 'peran_akun' => 'student']))],
        PengajuanBaru::class => [new PengajuanBaru($pinjaman), new PengajuanBaru($permintaan)],
        PengajuanDisetujui::class => [new PengajuanDisetujui($pinjaman), new PengajuanDisetujui($permintaan)],
        PengajuanDitolak::class => [new PengajuanDitolak($pinjaman), new PengajuanDitolak($permintaan)],
        PermintaanDiserahkan::class => [new PermintaanDiserahkan($permintaan)],
        PesanBaru::class => [new PesanBaru($pesan)],
        SanksiDicabut::class => [new SanksiDicabut(collect([$sanksi]))],
        SanksiDijatuhkan::class => [new SanksiDijatuhkan($sanksi)],
        TambahWaktuDiminta::class => [new TambahWaktuDiminta($tambah)],
        TambahWaktuDisetujui::class => [new TambahWaktuDisetujui($tambah)],
        TambahWaktuDitolak::class => [new TambahWaktuDitolak($tambah)],
        WaktuKembaliLewat::class => [new WaktuKembaliLewat($pinjaman)],
    ];

    // Dari foldernya, supaya kelas baru yang belum diberi contoh di atas menggagalkan tes ini.
    $kelas = collect(glob(app_path('Notifications/*.php')))->map(fn (string $berkas): string => 'App\\Notifications\\'.basename($berkas, '.php'))
        ->reject(fn (string $satu): bool => (new ReflectionClass($satu))->isAbstract())->values()->all();
    expect(array_keys($contoh))->toEqualCanonicalizing($kelas);

    $tabel = [];
    foreach ($contoh as $jenis => $semua) {
        foreach ($semua as $notifikasi) {
            expect($notifikasi)->toBeInstanceOf(PemberitahuanPikat::class);
            foreach ([true, false] as $gabung) {
                $isi = IsiPush::dari($notifikasi, $gabung);
                foreach (RAHASIA_PUSH as $rahasia) {
                    expect(Str::contains($isi->json(), $rahasia, ignoreCase: true))->toBeFalse("{$jenis} menyebut {$rahasia}: {$isi->json()}");
                }
                expect($isi->alamat)->toStartWith('/')->not->toStartWith('//')->not->toContain('http')
                    ->and(strlen($isi->json()))->toBeLessThan(1000)
                    ->and($isi->judul)->not->toBe('')->and($isi->isi)->not->toBe('');
                if ($gabung) {
                    expect($isi->tag)->toMatch('/\A[a-z0-9]{1,32}\z/');
                }
            }
            $tabel[] = class_basename($jenis).' | '.$isi->judul.' | '.$isi->isi.' | '.$isi->alamat;
        }
    }

    if (getenv('TABEL_PUSH')) {
        file_put_contents(getenv('TABEL_PUSH'), implode("\n", array_unique($tabel)));
    }
})->group('survei-aktif');

it('memakai isi umum untuk jenis yang belum mengatur isinya', function () {
    $baru = new class extends PemberitahuanPikat
    {
        public function judul(): string
        {
            return 'Jenis baru';
        }

        public function isi(): string
        {
            return 'Zulaikha Karangan (XII TKJ 3)';
        }

        public function tautan(): string
        {
            return 'https://pikat.sekolah.test/admin/masukan?tableAction=lihat&tableActionRecord=3#atas';
        }

        protected function ikon(): string
        {
            return '';
        }

        protected function warna(): string
        {
            return '';
        }
    };

    expect(IsiPush::dari($baru, false))->isi->toBe('Buka PIKAT untuk melihat rinciannya.')
        ->alamat->toBe('/admin/masukan?tableAction=lihat&tableActionRecord=3#atas');
});

// Mengirim.

it('mengirim terenkripsi dengan TTL, urgency, dan topic yang benar', function () {
    ($this->daftar)($this->siswa, $this->toolman);
    ($this->layanan)(new Response(201), new Response(201));
    ($this->setujui)(($this->ajukan)());
    ($this->kerjakan)();

    [$petugas, $peminjam] = array_column($this->terkirim, 'request');
    expect($petugas->getHeaderLine('Urgency'))->toBe('high')->and($petugas->getHeaderLine('Topic'))->toMatch('/\A[a-f0-9]{24}\z/')
        ->and($peminjam->getHeaderLine('Urgency'))->toBe('normal')->and($peminjam->hasHeader('Topic'))->toBeFalse();
    foreach ([$petugas, $peminjam] as $satu) {
        expect($satu->getMethod())->toBe('POST')->and($satu->getUri()->getHost())->toBe('fcm.googleapis.com')
            ->and($satu->getHeaderLine('TTL'))->toBe('14400')
            ->and($satu->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
            ->and($satu->getHeaderLine('Authorization'))->toStartWith('vapid t=')
            ->and((string) $satu->getBody())->not->toContain('Router')->not->toContain('lab');
    }
    expect(DB::table('jobs')->count())->toBe(0)
        ->and(PushSubscription::whereNull('last_success_at')->count())->toBe(0);
})->group('push-aktif');

it('menyimpan isi dan alamat terenkripsi di antrean', function () {
    ($this->daftar)($this->siswa);
    ($this->setujui)(($this->ajukan)());

    expect(DB::table('jobs')->sole()->payload)->not->toContain('ALAMAT-')->not->toContain('disetujui')->not->toContain('siap diambil');
})->group('push-aktif');

it('menghapus langganan yang dijawab 404 atau 410 saja', function (int $kode) {
    ($this->daftar)($this->siswa, $this->siswa);
    [$mati, $hidup] = PushSubscription::orderBy('id')->pluck('id')->all();
    ($this->layanan)(new Response($kode), new Response(201));
    ($this->titip)();
    ($this->kerjakan)();

    expect(PushSubscription::pluck('id')->all())->toBe([$hidup])->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([404, 410])->group('push-aktif');

it('mencoba lagi hanya perangkat yang gagal, dengan jeda', function (mixed $gagal) {
    ($this->daftar)($this->siswa, $this->siswa);
    $alamat = PushSubscription::orderBy('id')->pluck('endpoint')->all();
    ($this->layanan)($gagal instanceof Closure ? $gagal() : new Response($gagal), new Response(201), new Response(201));
    ($this->titip)();

    ($this->kerjakan)();
    expect($this->terkirim)->toHaveCount(2)->and(DB::table('jobs')->count())->toBe(1);

    $this->travel(61)->seconds();
    ($this->kerjakan)();

    expect(array_map(fn (array $satu): string => (string) $satu['request']->getUri(), $this->terkirim))->toBe([$alamat[0], $alamat[1], $alamat[0]])
        ->and(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([
    '429' => 429, '500' => 500, '503' => 503,
    'tidak terhubung' => fn () => fn () => new ConnectException('cURL error 28 for https://fcm.googleapis.com/fcm/send/ALAMAT', new Request('POST', 'x')),
])->group('push-aktif');

it('menghormati Retry-After dari layanannya', function () {
    ($this->daftar)($this->siswa);
    ($this->layanan)(new Response(429, ['Retry-After' => '120']), new Response(201));
    ($this->titip)();
    ($this->kerjakan)();

    expect(DB::table('jobs')->sole()->available_at)->toBeGreaterThanOrEqual(now()->addSeconds(118)->getTimestamp());
})->group('push-aktif');

it('menyerah setelah tiga kali tanpa membocorkan apa pun ke log dan failed_jobs', function () {
    Log::spy();
    ($this->daftar)($this->siswa);
    $langganan = PushSubscription::sole();
    ($this->layanan)(...array_fill(0, 3, new ConnectException("gagal ke {$langganan->endpoint}", new Request('POST', $langganan->endpoint))));
    ($this->setujui)(($this->ajukan)());

    foreach (range(1, 4) as $_) {
        ($this->kerjakan)();
        $this->travel(61)->seconds();
    }

    $gagal = DB::table('failed_jobs')->sole();
    expect($this->terkirim)->toHaveCount(3)
        ->and($gagal->exception)->toContain('fcm.googleapis.com tidak bisa dihubungi');
    foreach (['ALAMAT-', $langganan->p256dh, $langganan->auth, 'siap diambil', 'Pengajuan disetujui'] as $rahasia) {
        expect($gagal->payload.$gagal->exception)->not->toContain($rahasia);
        Log::shouldNotHaveReceived('warning', [Mockery::on(fn ($pesan): bool => str_contains((string) $pesan, $rahasia))]);
    }
})->group('push-aktif');

it('mencatat 401 dan 403 sebagai masalah kunci VAPID tanpa mencoba lagi', function (int $kode) {
    Log::spy();
    ($this->daftar)($this->siswa);
    ($this->layanan)(new Response($kode));
    ($this->titip)();
    ($this->kerjakan)();

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $pesan): bool => str_contains($pesan, 'kunci VAPID') && ! str_contains($pesan, 'ALAMAT-'));
    expect(DB::table('jobs')->count())->toBe(0)->and(PushSubscription::count())->toBe(1);
})->with([401, 403])->group('push-aktif');

it('tidak mengikuti redirect', function () {
    ($this->daftar)($this->siswa);
    ($this->layanan)(new Response(302, ['Location' => 'http://db:5432/']), new Response(201));
    ($this->titip)();
    ($this->kerjakan)();

    expect($this->terkirim)->toHaveCount(1);
})->group('push-aktif');

it('memeriksa ulang sebelum mengirim', function (Closure $sesudahDititipkan, bool $langgananTetap) {
    ($this->daftar)($this->siswa);
    ($this->titip)();
    $sesudahDititipkan->call($this);
    ($this->layanan)();
    ($this->kerjakan)();

    expect($this->terkirim)->toBe([])->and(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(PushSubscription::count())->toBe($langgananTetap ? 1 : 0);
})->with([
    'lebih dari 15 menit' => [function () {
        $this->travel(16)->minutes();
    }, true],
    'akun diarsipkan' => [function () {
        $this->siswa->forceFill(['archived_at' => now()])->save();
    }, true],
    'pindah pemilik' => [function () {
        PushSubscription::query()->update(['user_id' => $this->toolman->id]);
    }, true],
    'dimatikan' => [function () {
        PushSubscription::query()->delete();
    }, false],
    'saklar mati' => [function () {
        config(['pikat.push.aktif' => false]);
    }, true],
    'alamat di database diubah ke jaringan dalam' => [function () {
        PushSubscription::query()->update(['endpoint' => 'https://reverb/apps/1/events']);
    }, false],
])->group('push-aktif');

it('mengirim percobaan lewat antrean yang sama, hanya ke perangkat ini', function () {
    ($this->daftar)($this->siswa, $this->siswa);
    $ini = PushSubscription::orderBy('id')->first();

    $this->actingAs($this->siswa)->postJson('/push/coba')->assertConflict();
    $this->withCredentials()->withCookie(Push::COOKIE, $ini->perangkat)->postJson('/push/coba')->assertNoContent();
    expect(DB::table('jobs')->sole()->queue)->toBe('push');

    ($this->layanan)(new Response(201));
    ($this->kerjakan)();
    expect((string) $this->terkirim[0]['request']->getUri())->toBe($ini->endpoint);

    foreach (range(1, 3) as $_) {
        $this->postJson('/push/coba')->assertNoContent();
    }
    $this->postJson('/push/coba')->assertTooManyRequests();
})->group('push-aktif');

it('membuang pekerjaan basi dan memperingatkan soal worker', function () {
    Log::spy();
    ($this->daftar)($this->siswa);
    ($this->titip)();
    expect(PengirimPush::buangBasi())->toBe(0);
    $this->travel(61)->minutes();

    expect(PengirimPush::buangBasi())->toBe(1)->and(DB::table('jobs')->count())->toBe(0);
    Log::shouldHaveReceived('warning')->once();
})->group('push-aktif');

it('memakai alamat https sebagai subjek VAPID, bukan alamat lokal atau email', function (string $url, string $subjek) {
    config(['app.url' => $url]);

    expect(Push::subjek())->toBe($subjek);
})->with([
    ['https://pikat.sekolah.test/', 'https://pikat.sekolah.test'],
    ['http://192.168.10.5:8080', 'https://github.com/reezakim/pikat'],
    ['https://localhost', 'https://github.com/reezakim/pikat'],
]);

it('punya tabel antrean yang disebut config/queue.php', function () {
    expect(Schema::hasTable(config('queue.connections.database.table')))->toBeTrue()
        ->and(Schema::hasTable(config('queue.failed.table')))->toBeTrue();
});

// Pemasangan.

it('membuat kunci VAPID sekali dan tidak pernah menggantinya', function () {
    $folder = sys_get_temp_dir().'/siapkan-env-'.bin2hex(random_bytes(4));
    mkdir("{$folder}/bin", recursive: true);
    copy(base_path('bin/siapkan-env'), "{$folder}/bin/siapkan-env");
    $awal = "# komentar\nAPP_URL=https://pikat.sekolah.test\nAPP_PORT=8080\nAPP_KEY=base64:rahasia/lama+==\nPIKAT_PUSH=false\nCOMPOSE_PROFILES=lain\n";
    file_put_contents("{$folder}/.env", $awal);
    $jalankan = fn (string $mode) => Process::path($folder)->run(['bash', 'bin/siapkan-env', $mode]);
    $baca = function () use ($folder): array {
        preg_match_all('/^([A-Z_]+)=(.*)$/m', file_get_contents("{$folder}/.env"), $cocok);

        return array_combine($cocok[1], $cocok[2]);
    };
    $byte = fn (string $isi): string => base64_decode(strtr($isi, '-_', '+/'));

    try {
        $hasil = $jalankan('push');
        $env = $baca();
        expect($hasil->exitCode())->toBe(0, $hasil->errorOutput())
            ->and($env)->toMatchArray(['PIKAT_PUSH' => 'true', 'COMPOSE_PROFILES' => 'lain,push', 'APP_KEY' => 'base64:rahasia/lama+=='])
            ->and([strlen($env['VAPID_PUBLIC_KEY']), strlen($env['VAPID_PRIVATE_KEY'])])->toBe([87, 43])
            ->and($hasil->output().$hasil->errorOutput())->not->toContain($env['VAPID_PRIVATE_KEY'])->not->toContain($env['VAPID_PUBLIC_KEY'])
            ->and(file_get_contents(glob("{$folder}/.env.bak-*")[0]))->toBe($awal);

        // Keduanya benar-benar sepasang: kunci publik yang dihitung ulang dari kunci privatnya sama.
        $der = "\x30\x31\x02\x01\x01\x04\x20".$byte($env['VAPID_PRIVATE_KEY'])."\xA0\x0A\x06\x08\x2A\x86\x48\xCE\x3D\x03\x01\x07";
        $titik = openssl_pkey_get_details(openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".base64_encode($der)."\n-----END EC PRIVATE KEY-----"))['ec'];
        expect("\x04".str_pad($titik['x'], 32, "\0", STR_PAD_LEFT).str_pad($titik['y'], 32, "\0", STR_PAD_LEFT))->toBe($byte($env['VAPID_PUBLIC_KEY']));

        $jalankan('push');
        expect($baca())->toBe($env);

        // Bersama real time, dalam urutan apa pun.
        $jalankan('realtime');
        expect($baca())->toMatchArray(['COMPOSE_PROFILES' => 'lain,push,realtime', 'PIKAT_PUSH' => 'true', 'PIKAT_REALTIME' => 'true', 'VAPID_PRIVATE_KEY' => $env['VAPID_PRIVATE_KEY']]);
        $jalankan('push');
        expect($baca()['COMPOSE_PROFILES'])->toBe('lain,realtime,push');
        $jalankan('push-mati');
        expect($baca())->toMatchArray(['PIKAT_PUSH' => 'false', 'COMPOSE_PROFILES' => 'lain,realtime', 'PIKAT_REALTIME' => 'true',
            'VAPID_PUBLIC_KEY' => $env['VAPID_PUBLIC_KEY'], 'VAPID_PRIVATE_KEY' => $env['VAPID_PRIVATE_KEY']]);

        // Pasangan yang tidak lengkap tidak ditimpa diam-diam.
        $separuh = str_replace("VAPID_PRIVATE_KEY={$env['VAPID_PRIVATE_KEY']}", 'VAPID_PRIVATE_KEY=', file_get_contents("{$folder}/.env"));
        file_put_contents("{$folder}/.env", $separuh);
        expect($jalankan('push')->exitCode())->toBe(1)->and(file_get_contents("{$folder}/.env"))->toBe($separuh);
    } finally {
        Process::run(['rm', '-rf', $folder]);
    }
});

it('membawa kunci VAPID lama saat .env ditulis ulang', function () {
    $folder = sys_get_temp_dir().'/siapkan-env-'.bin2hex(random_bytes(4));
    mkdir("{$folder}/bin", recursive: true);
    copy(base_path('bin/siapkan-env'), "{$folder}/bin/siapkan-env");
    copy(base_path('.env.example'), "{$folder}/.env.example");
    copy(base_path('docker-compose.yml'), "{$folder}/docker-compose.yml");
    file_put_contents("{$folder}/.env", "COMPOSE_PROJECT_NAME=pikat\nAPP_KEY=base64:lama\nDB_PASSWORD=lama\nPIKAT_PUSH=true\nVAPID_PUBLIC_KEY=publik-lama\nVAPID_PRIVATE_KEY=privat-lama\n");

    try {
        Process::path($folder)->input("t\nya\n")->run(['bash', 'bin/siapkan-env', 'demo']);

        expect(file_get_contents("{$folder}/.env"))->toContain("\nVAPID_PUBLIC_KEY=publik-lama\n")->toContain("\nVAPID_PRIVATE_KEY=privat-lama\n")->toContain("\nPIKAT_PUSH=false\n");
    } finally {
        Process::run(['rm', '-rf', $folder]);
    }
});

it('menjalankan worker hanya lewat profil push, sebagai www-data dan tanpa port', function (string $berkas) {
    preg_match('/^  worker:\n(.*?)\n\n/ms', file_get_contents(base_path($berkas)), $cocok);

    expect($cocok[1] ?? '')->toContain('profiles: ["push"]')->toContain('user: www-data')->toContain('restart: unless-stopped')->toContain('logging: *logging')
        ->toContain('"queue:work", "database", "--queue=push", "--sleep=2", "--tries=3", "--timeout=30", "--max-time=3600"')
        ->not->toContain('ports:')->not->toContain('db-data');
})->with(['docker-compose.yml', 'docker-compose.prod.yml']);

it('menghentikan container bila push menyala tanpa kunci VAPID', function () {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://pikat.sekolah.test', 'app.debug' => false,
        'pikat.push.aktif' => true, 'pikat.push.kunci_publik' => 'ada', 'pikat.push.kunci_privat' => '']);

    $this->artisan('pikat:periksa-env')->expectsOutputToContain('PIKAT_PUSH=true tetapi VAPID_PRIVATE_KEY kosong. Jalankan bin/siapkan-env push')->assertExitCode(1);
});

it('hanya memperingatkan APP_URL tanpa https dan profil compose yang kurang', function (string $url, string $profil, bool $https, bool $kurang) {
    $folder = sys_get_temp_dir().'/periksa-env-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("{$folder}/.env", "COMPOSE_PROFILES={$profil}\n");
    $this->app->useEnvironmentPath($folder);
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => $url, 'app.debug' => false, 'pikat.push.aktif' => true]);

    try {
        $hasil = $this->artisan('pikat:periksa-env')->doesntExpectOutputToContain(TestCase::kunciVapid()[1]);
        foreach ([['APP_URL tanpa https', $https], ['tidak memuat push', $kurang]] as [$pesan, $tampil]) {
            $tampil ? $hasil->expectsOutputToContain($pesan) : $hasil->doesntExpectOutputToContain($pesan);
        }
        $hasil->assertSuccessful()->run();
    } finally {
        unlink("{$folder}/.env");
        rmdir($folder);
    }
})->with([
    'lengkap' => ['https://pikat.sekolah.test', 'realtime,push', false, false],
    'http' => ['http://192.168.10.5:8080', 'push', true, false],
    'localhost' => ['http://localhost:8080', 'push', false, false],
    'tanpa profil' => ['https://pikat.sekolah.test', 'realtime', false, true],
]);
