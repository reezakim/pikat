<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Filament\Admin\Resources\BorrowingResource;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\StockBalance;
use App\Models\User;
use App\Notifications\BarangTerlambat;
use App\Notifications\KerusakanDiteruskan;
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
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\DueExtensionService;
use App\Services\FollowUps;
use App\Services\Pemberitahuan;
use App\Services\SanctionService;
use App\Services\StockService;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->minta = app(ConsumableWorkflow::class);
    $this->tambahWaktu = app(DueExtensionService::class);
    $this->sanksi = app(SanctionService::class);
    $this->tindakLanjut = app(FollowUps::class);

    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->toolman2 = User::factory()->role(RoleName::Toolman)->create(['name' => 'Bu Toolman']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Bu Kaprog']);
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->siswa = User::factory()->create(['name' => 'Budi', 'class_name' => 'XI TKJ 1']);
    $this->semua = fn (): array => [$this->toolman, $this->toolman2, $this->kaprog, $this->admin, $this->siswa];

    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->unit = Asset::factory()->for($this->laptop, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $katalog = CatalogItem::factory()->create([
        'name' => 'Konektor RJ45', 'tracking_mode' => 'quantity', 'unit' => 'bungkus', 'is_consumable' => true, 'is_returnable' => false,
    ]);
    StockBalance::create(['catalog_item_id' => $katalog->id, 'unit' => 'bungkus']);
    $stok = app(StockService::class);
    DB::transaction(fn () => $stok->post($stok->lock([$katalog->id])->first(), StockMovementType::Initial, 10, null, ['source_reference' => 'AWAL']));
    $this->rj45 = $katalog;

    $this->ajukan = fn (?CarbonInterface $kembali = null): Borrowing => $this->flow
        ->request($this->siswa, 'Praktik jaringan', $kembali ?? now()->addDays(2), [$this->laptop->id => 1]);
    $this->setujui = function (Borrowing $pinjaman, ?CarbonInterface $kembali = null): Borrowing {
        $item = $pinjaman->items()->sole();

        return $this->flow->approve($pinjaman, $this->toolman, [$item->id => $this->unit->id], $kembali ?? now()->addDays(2));
    };
    $this->dipinjam = function (?CarbonInterface $kembali = null): Borrowing {
        $pinjaman = ($this->setujui)(($this->ajukan)($kembali), $kembali);

        return $this->flow->checkout($pinjaman, $this->toolman);
    };

    /** Notifikasi satu jenis untuk satu pengguna. */
    $this->kotak = fn (User $user, string $jenis) => DatabaseNotification::query()
        ->whereMorphedTo('notifiable', $user)->where('type', $jenis)->get();

    /** Tepat satu untuk penerima, tidak ada untuk yang lain. Mengembalikan isinya. */
    $this->tepatSatu = function (string $jenis, array $penerima): array {
        foreach (($this->semua)() as $user) {
            $harap = in_array($user->id, array_map(fn (User $u) => $u->id, $penerima), true) ? 1 : 0;
            expect(($this->kotak)($user, $jenis))->toHaveCount($harap, "{$jenis} untuk {$user->name}");
        }

        return ($this->kotak)($penerima[0], $jenis)->sole()->data;
    };
});

it('memberi tahu semua Toolman saat ada pengajuan baru, bukan siswanya', function () {
    $pinjaman = ($this->ajukan)();

    $data = ($this->tepatSatu)(PengajuanBaru::class, [$this->toolman, $this->toolman2]);

    expect($data['title'])->toBe('Pengajuan baru')
        ->and($data['body'])->toBe('Budi (XI TKJ 1) mengajukan pinjaman Laptop ACER.')
        ->and($data['format'])->toBe('filament')
        ->and($data['actions'][0]['url'])->toBe(BorrowingResource::getUrl('view', ['record' => $pinjaman], panel: 'admin'));
});

it('memberi tahu Toolman saat ada permintaan barang habis pakai', function () {
    $this->minta->request($this->siswa, 'Krimping', [$this->rj45->id => 2]);

    $data = ($this->tepatSatu)(PengajuanBaru::class, [$this->toolman, $this->toolman2]);

    expect($data['title'])->toBe('Permintaan baru')->and($data['body'])->toContain('meminta')->toContain('Konektor RJ45');
});

it('memberi tahu siswa saat pengajuan disetujui dan siap diambil, bukan Toolman yang menyetujui', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)());

    $data = ($this->tepatSatu)(PengajuanDisetujui::class, [$this->siswa]);

    expect($data['title'])->toBe('Pengajuan disetujui')
        ->and($data['body'])->toStartWith('Laptop ACER siap diambil di lab. Waktu kembali: ')
        ->and($data['actions'][0]['url'])->toBe(PinjamanSaya::getUrl(panel: 'student')."#pinjaman-{$pinjaman->id}");
});

it('memberi tahu siswa saat pengajuan ditolak, beserta alasannya', function () {
    $this->flow->reject(($this->ajukan)(), $this->toolman, 'Unit dipakai ujian');

    $data = ($this->tepatSatu)(PengajuanDitolak::class, [$this->siswa]);

    expect($data['title'])->toBe('Pengajuan ditolak')->and($data['body'])->toBe('Laptop ACER ditolak: Unit dipakai ujian');
});

it('memberi tahu siswa saat permintaan disetujui lalu diserahkan', function () {
    $permintaan = $this->minta->request($this->siswa, 'Krimping', [$this->rj45->id => 2]);
    $this->minta->approve($permintaan, $this->toolman, [$permintaan->items()->sole()->id => 2]);

    expect(($this->tepatSatu)(PengajuanDisetujui::class, [$this->siswa])['title'])->toBe('Permintaan disetujui');

    $this->minta->handover($permintaan, $this->toolman);

    $data = ($this->tepatSatu)(PermintaanDiserahkan::class, [$this->siswa]);
    expect($data['body'])->toContain('Konektor RJ45')->toContain('tidak perlu dikembalikan');
});

it('memberi tahu Toolman saat siswa meminta tambah waktu, lalu siswa saat diputuskan', function (bool $setuju) {
    $pinjaman = ($this->dipinjam)();
    $permintaan = $this->tambahWaktu->request($pinjaman, $this->siswa, now()->addDays(3), 'Belum selesai praktik');

    $diminta = ($this->tepatSatu)(TambahWaktuDiminta::class, [$this->toolman, $this->toolman2]);
    expect($diminta['body'])->toStartWith('Budi (XI TKJ 1) meminta waktu kembali Laptop ACER menjadi ')
        ->and($diminta['actions'][0]['url'])->toBe(BorrowingResource::getUrl('view', ['record' => $pinjaman], panel: 'admin'));

    if ($setuju) {
        $this->tambahWaktu->approve($permintaan, $this->toolman, now()->addDays(3));
        $data = ($this->tepatSatu)(TambahWaktuDisetujui::class, [$this->siswa]);
        expect($data['body'])->toStartWith('Waktu kembali Laptop ACER menjadi ');
    } else {
        $this->tambahWaktu->reject($permintaan, $this->toolman, 'Dipakai kelas lain');
        $data = ($this->tepatSatu)(TambahWaktuDitolak::class, [$this->siswa]);
        expect($data['body'])->toStartWith('Waktu kembali Laptop ACER tetap ')->toEndWith(': Dipakai kelas lain');
    }
})->with(['disetujui' => true, 'ditolak' => false]);

it('memberi tahu siswa sekali saat terlambat mengembalikan dan kena sanksi', function () {
    $pinjaman = ($this->dipinjam)(now()->addHour());
    $this->travel(2)->hours();

    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    $this->sanksi->registerLateReturn($pinjaman->fresh());

    $data = ($this->tepatSatu)(SanksiDijatuhkan::class, [$this->siswa]);
    expect($data['title'])->toBe('Kena sanksi')->and($data['body'])->toContain('Laptop ACER')->toContain('24 jam');
});

it('tidak menjatuhkan atau memberi tahu sanksi bila kembali tepat waktu', function () {
    $pinjaman = ($this->dipinjam)();
    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());

    expect(DatabaseNotification::where('type', SanksiDijatuhkan::class)->count())->toBe(0);
});

it('memberi tahu siswa sekali saat sanksi dicabut, juga saat beberapa dicabut sekaligus', function (bool $semua) {
    // Kedua pinjaman dibuat sebelum ada sanksi, karena sanksi aktif menolak pengajuan baru.
    $pinjaman = collect([1, 2])->map(function () {
        $unit = Asset::factory()->for(CatalogItem::factory()->create(['name' => 'Switch Cisco']), 'catalogItem')->create();
        $pinjaman = $this->flow->request($this->siswa, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
        $this->flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $unit->id], now()->addHour());

        return $this->flow->checkout($pinjaman, $this->toolman);
    });
    $this->travel(2)->hours();
    $sanksi = $pinjaman->map(function (Borrowing $pinjaman) {
        $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());

        return BorrowingSanction::where('borrowing_id', $pinjaman->id)->sole();
    });

    $semua ? $this->sanksi->releaseAll($this->siswa, $this->toolman, 'Surat izin guru')
        : $this->sanksi->release($sanksi->first(), $this->toolman, 'Surat izin guru');

    $data = ($this->tepatSatu)(SanksiDicabut::class, [$this->siswa]);
    expect($data['body'])->toContain('Switch Cisco')->toContain('bisa meminjam lagi');
})->with(['satu' => false, 'semua' => true]);

it('memberi tahu Kaprog saat kerusakan diteruskan, dan siswa saat Kaprog mengirim pesan', function () {
    $pinjaman = ($this->dipinjam)();
    $item = $pinjaman->items()->sole();
    $this->flow->receive($pinjaman, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Engsel patah');
    $kasus = $this->tindakLanjut->forward(FollowUp::where('borrowing_item_id', $item->id)->sole(), $this->toolman);

    $diteruskan = ($this->tepatSatu)(KerusakanDiteruskan::class, [$this->kaprog]);
    expect($diteruskan['body'])->toBe("Laptop ACER ({$this->unit->inventory_number}) rusak setelah dipinjam Budi (XI TKJ 1). Menunggu keputusan Kaprog.")
        ->and($diteruskan['actions'][0]['url'])->toBe(FollowUpResource::getUrl('lihat', ['record' => $kasus], panel: 'admin'));

    $this->tindakLanjut->sendMessage($kasus, $this->kaprog, 'Tolong datang ke ruang Kaprog besok.');

    $pesan = ($this->tepatSatu)(PesanBaru::class, [$this->siswa]);
    expect($pesan['title'])->toBe('Pesan dari Kaprog')
        ->and($pesan['body'])->toBe('Tentang Laptop ACER: Tolong datang ke ruang Kaprog besok.')
        ->and($pesan['actions'][0]['url'])->toBe(Pesan::getUrl(panel: 'student'));
});

it('memberi tahu Toolman sekali per transaksi yang lewat waktu kembali', function () {
    $pinjaman = ($this->dipinjam)(now()->addHour());
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    expect(DatabaseNotification::where('type', BarangTerlambat::class)->count())->toBe(0);

    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();

    $data = ($this->tepatSatu)(BarangTerlambat::class, [$this->toolman, $this->toolman2]);
    expect($data['title'])->toBe('Lewat waktu kembali')
        ->and($data['body'])->toStartWith('Laptop ACER yang dipinjam Budi (XI TKJ 1) belum kembali. Waktu kembali: ')
        ->and($data['actions'][0]['url'])->toBe(BorrowingResource::getUrl('view', ['record' => $pinjaman], panel: 'admin'))
        ->and($pinjaman->fresh()->overdue_notified_due_at->equalTo($pinjaman->fresh()->approved_due_at))->toBeTrue();
});

it('memberi tahu lagi bila waktu kembali berubah lalu terlewat lagi, dan tidak setelah barang diterima', function () {
    $pinjaman = ($this->dipinjam)(now()->addHour());
    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat');

    $pinjaman->update(['approved_due_at' => now()->addMinutes(30)]);
    $this->travel(1)->hours();
    $this->artisan('pikat:periksa-terlambat');
    expect(($this->kotak)($this->toolman, BarangTerlambat::class))->toHaveCount(2);

    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    $pinjaman->update(['approved_due_at' => now()->subMinute()]);
    $this->artisan('pikat:periksa-terlambat');
    expect(($this->kotak)($this->toolman, BarangTerlambat::class))->toHaveCount(2);
});

it('tidak mengirim ke pelakunya sendiri atau ke akun yang diarsipkan', function () {
    $kabar = app(Pemberitahuan::class);
    $pinjaman = ($this->ajukan)();
    DatabaseNotification::query()->delete();
    $this->toolman2->forceFill(['archived_at' => now()])->save();

    $kabar->kePeran(RoleName::Toolman, new PengajuanBaru($pinjaman), $this->toolman);
    $kabar->ke($this->siswa, new PengajuanBaru($pinjaman), $this->siswa);
    $kabar->ke($this->toolman2, new PengajuanBaru($pinjaman));

    expect(DatabaseNotification::count())->toBe(0);
});

it('membatalkan notifikasi bila perubahan statusnya dibatalkan', function () {
    $pinjaman = ($this->ajukan)();
    DatabaseNotification::query()->delete();

    expect(fn () => DB::transaction(function () use ($pinjaman) {
        ($this->setujui)($pinjaman);
        throw new RuntimeException('gagal sesudahnya');
    }))->toThrow(RuntimeException::class);

    expect(DatabaseNotification::count())->toBe(0);
});

it('memakai istilah aplikasi dan menautkan ke halaman yang bisa dibuka penerimanya', function () {
    ($this->dipinjam)(now()->addHour());
    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat');

    foreach (DatabaseNotification::with('notifiable')->get() as $notifikasi) {
        expect(strtolower($notifikasi->data['body']))->not->toContain('tenggat');
        $url = $notifikasi->data['actions'][0]['url'];
        // AuthenticateSession menolak pergantian pengguna dalam satu sesi, jadi sesi dikosongkan dulu.
        $this->flushSession();
        auth()->forgetGuards();
        $this->actingAs($notifikasi->notifiable)->get(strtok($url, '#'))->assertOk();
    }
});

it('punya satu kelas notifikasi per jenis peristiwa', function () {
    $kelas = collect(glob(app_path('Notifications/*.php')))->map(fn (string $berkas) => 'App\\Notifications\\'.basename($berkas, '.php'))
        ->reject(fn (string $nama) => $nama === PemberitahuanPikat::class);

    expect($kelas)->toHaveCount(12)->each(fn ($nama) => $nama->toExtend(PemberitahuanPikat::class));
});
