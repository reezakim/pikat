<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\SanctionService;
use App\Support\BlokirPinjam;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
    $this->flow = app(BorrowingWorkflow::class);
    $this->sanctions = app(SanctionService::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi', 'class_name' => 'XI TKJ 1']);
    $this->other = User::factory()->create(['class_name' => 'XI TKJ 2']);
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->router = CatalogItem::factory()->create(['name' => 'Router']);
    $this->kabel = CatalogItem::factory()->create(['name' => 'Tang Krimping']);

    foreach ([$this->laptop, $this->router, $this->kabel] as $item) {
        Asset::factory()->count(2)->for($item, 'catalogItem')->create();
    }

    $this->pinjam = function (CatalogItem $item, ?User $student = null): Borrowing {
        $borrowing = $this->flow->request($student ?? $this->student, 'Praktik', now()->addHour(), [$item->id => 1]);
        $asset = Asset::query()->allocatable()->where('catalog_item_id', $item->id)->firstOrFail();
        $this->flow->approve($borrowing, $this->toolman, [$borrowing->items()->first()->id => $asset->id], now()->addHour());

        return $this->flow->checkout($borrowing, $this->toolman);
    };
    $this->terima = fn (Borrowing $borrowing) => $this->flow->receive($borrowing, $this->toolman, $borrowing->items()->pluck('id')->all());

    // Dipinjam 1 jam, dikembalikan 2 jam kemudian.
    $this->terlambat = function (CatalogItem $item): Borrowing {
        $borrowing = ($this->pinjam)($item);
        $this->travel(2)->hours();
        ($this->terima)($borrowing);

        return $borrowing;
    };

    $this->katalog = function (?User $student = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($student ?? $this->student);

        return Livewire::test(Katalog::class);
    };
    $this->ajukan = fn (?User $student = null, ?CatalogItem $item = null) => $this->flow
        ->request($student ?? $this->student, 'Praktik', now()->addHour(), [($item ?? $this->kabel)->id => 1]);
});

it('tidak membuat sanksi bila diterima tepat waktu, juga bila diperiksa belakangan', function () {
    $borrowing = ($this->pinjam)($this->laptop);
    $this->travel(60)->minutes();
    ($this->terima)($borrowing);

    $this->travel(5)->hours();
    $this->flow->inspect($borrowing->items()->first(), $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    expect(BorrowingSanction::count())->toBe(0);
    expect(($this->ajukan)())->toBeInstanceOf(Borrowing::class);
});

it('membuat satu sanksi menunggu bila terlambat, dan tidak menduplikasi', function () {
    $borrowing = ($this->pinjam)($this->laptop);
    $this->travel(3601)->seconds();
    ($this->terima)($borrowing);

    $this->sanctions->registerLateReturn($borrowing->fresh());
    $this->sanctions->registerLateReturn($borrowing->fresh());

    $sanksi = BorrowingSanction::sole();
    expect($sanksi->user_id)->toBe($this->student->id)->and($sanksi->starts_at)->toBeNull()->and($sanksi->ends_at)->toBeNull()
        ->and(AuditLog::where('action', 'sanction.registered')->count())->toBe(1);
});

it('menolak pengajuan pertama DAN tetap menyimpan waktu mulai sanksi', function () {
    ($this->terlambat)($this->laptop);

    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class, 'pernah terlambat mengembalikan Laptop ACER');

    // Dibaca ulang dari database, bukan dari objek di memori.
    $baris = DB::table('borrowing_sanctions')->sole();
    expect($baris->starts_at)->toBe('2026-12-01 05:00:00')
        ->and($baris->ends_at)->toBe('2026-12-02 05:00:00')
        ->and(Borrowing::count())->toBe(1)
        ->and(AuditLog::where('action', 'sanction.started')->count())->toBe(1);

    // Percobaan berikutnya tidak menggeser jendelanya.
    $this->travel(1)->hours();
    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class);
    expect(DB::table('borrowing_sanctions')->sole()->starts_at)->toBe('2026-12-01 05:00:00');
});

it('langsung memberi tahu saat Pinjam ditekan, tidak mengisi keranjang, dan menyimpan waktu mulai', function () {
    $borrowing = ($this->terlambat)($this->laptop);
    $pesan = "Kamu tidak bisa meminjam karena pernah terlambat mengembalikan Laptop ACER ({$borrowing->transaction_number}). "
        .'Tunggu 24:00:00 lagi, sampai Rabu, 2 Des 2026 pukul 12.00 WIB. Hanya Toolman yang bisa mencabutnya.';

    ($this->katalog)()
        ->call('tambah', $this->kabel->id)
        ->assertSet('keranjang', [])
        ->assertNotified('Belum bisa meminjam')
        ->assertSee(['Belum bisa pinjam atau minta', "Pernah terlambat mengembalikan Laptop ACER ({$borrowing->transaction_number}). Berakhir Rabu, 2 Des 2026 pukul 12.00 WIB. Hanya Toolman yang bisa mencabutnya."]);
    expect($this->sanctions->state($this->student)->pesan)->toBe($pesan);

    expect(DB::table('borrowing_sanctions')->sole()->ends_at)->toBe('2026-12-02 05:00:00');
});

it('tidak memulai sanksi hanya karena membuka Katalog atau Pinjaman saya', function () {
    ($this->terlambat)($this->laptop);

    ($this->katalog)()->assertSee('Sanksi 24 jam menunggu')->assertSee('Tang Krimping');
    Livewire::test(PinjamanSaya::class)->assertSee('Sanksi 24 jam menunggu');

    expect(BorrowingSanction::sole()->starts_at)->toBeNull();
});

it('menampilkan sisa waktu yang benar dan tetap memperlihatkan katalog', function () {
    ($this->terlambat)($this->laptop);
    ($this->katalog)()->call('tambah', $this->kabel->id);

    $this->travel(5)->hours();
    $this->travel(10)->minutes();
    $this->travel(7)->seconds();

    ($this->katalog)()->assertSee('18:49:53')->assertSee('sisa: 67793', false)->assertSee('Tang Krimping');
    Livewire::test(PinjamanSaya::class)->assertSee('18:49:53');
    expect($this->sanctions->state($this->student)->sisaDetik())->toBe(67793);
});

it('memblokir sampai jendela selesai, lalu mengizinkan lagi', function () {
    ($this->terlambat)($this->laptop);
    $this->sanctions->startIfPending($this->student);

    $this->travel(24 * 3600 - 1)->seconds();
    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class, 'Tunggu 00:00:01 lagi');

    $this->travel(1)->seconds();
    expect(($this->ajukan)())->toBeInstanceOf(Borrowing::class);
    expect($this->sanctions->state($this->student))->toBeNull();
});

it('memulai dua sanksi menunggu dalam satu jendela', function () {
    [$a, $b] = [($this->pinjam)($this->laptop), ($this->pinjam)($this->router)];
    $this->travel(2)->hours();
    ($this->terima)($a);
    ($this->terima)($b);

    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class);
    $baris = DB::table('borrowing_sanctions')->get();
    expect($baris)->toHaveCount(2)
        ->and($baris->pluck('ends_at')->unique()->all())->toBe(['2026-12-02 05:00:00']);

    $this->travel(24)->hours();
    expect(($this->ajukan)())->toBeInstanceOf(Borrowing::class);
});

it('menunda keterlambatan baru sampai jendela yang berjalan selesai', function () {
    [$a, $b] = [($this->pinjam)($this->laptop), ($this->pinjam)($this->router)];
    $this->travel(2)->hours();
    ($this->terima)($a);
    $this->sanctions->startIfPending($this->student);

    $this->travel(1)->hours();
    ($this->terima)($b);
    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class);
    expect(BorrowingSanction::where('borrowing_id', $b->id)->sole()->starts_at)->toBeNull();

    $this->travel(24)->hours();
    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class, 'Router');
    $kedua = BorrowingSanction::where('borrowing_id', $b->id)->sole();
    expect($kedua->starts_at->equalTo(now()->startOfSecond()))->toBeTrue()
        ->and((int) $kedua->starts_at->diffInHours($kedua->ends_at))->toBe(24);
});

it('memblokir tanpa hitung mundur selama barang terlambat belum kembali', function () {
    ($this->pinjam)($this->laptop);
    $this->travel(61)->minutes();

    ($this->katalog)()
        ->assertSee(['Kembalikan Laptop ACER sekarang', 'Sudah terlambat. Belum bisa pinjam atau minta sampai dikembalikan.'])->assertDontSee('Sisa waktu')
        ->call('tambah', $this->kabel->id)->assertSet('keranjang', [])->assertNotified('Belum bisa meminjam');

    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class, 'Kembalikan Laptop ACER dulu');
    expect(BorrowingSanction::count())->toBe(0)
        ->and($this->sanctions->state($this->student)->jenis)->toBe(BlokirPinjam::LEWAT_TENGGAT);
});

it('tidak memulai sanksi menunggu selama ada barang lain yang terlambat dan belum kembali', function () {
    [$a] = [($this->pinjam)($this->laptop), ($this->pinjam)($this->router)];
    $this->travel(2)->hours();
    ($this->terima)($a);

    expect(fn () => ($this->ajukan)())->toThrow(WorkflowException::class, 'Kembalikan Router dulu');
    expect(BorrowingSanction::sole()->starts_at)->toBeNull();
});

it('ikut memblokir Minta lewat pintu yang sama', function () {
    ($this->terlambat)($this->laptop);

    // Stub sampai permintaan barang habis pakai dibuat: Minta memanggil refuseIfBlocked() sebelum transaksinya sendiri.
    $minta = function (): string {
        $this->sanctions->refuseIfBlocked($this->student);

        return 'terkirim';
    };

    expect($minta)->toThrow(WorkflowException::class);
    expect(BorrowingSanction::sole()->starts_at)->not->toBeNull();

    $this->travel(24)->hours();
    expect($minta())->toBe('terkirim');
});

it('menolak keranjang yang terisi sebelum sanksi dimulai', function () {
    $borrowing = ($this->pinjam)($this->laptop);
    $page = ($this->katalog)()->call('tambah', $this->kabel->id)->assertSet('keranjang', [$this->kabel->id => 1]);

    $this->travel(2)->hours();
    ($this->terima)($borrowing);

    Filament::setCurrentPanel('student');
    $page->callAction('ajukan', ['purpose' => 'Praktik', 'requested_due_at' => now('Asia/Jakarta')->addHours(3)->format('Y-m-d H:i')])
        ->assertNotified('Belum bisa diproses');

    expect(Borrowing::count())->toBe(1)
        ->and(DB::table('borrowing_sanctions')->sole()->starts_at)->toBe('2026-12-01 05:00:00');
});

it('mencabut hanya dengan alasan, lalu siswa langsung bisa meminjam', function (RoleName $role) {
    ($this->terlambat)($this->laptop);
    $this->sanctions->startIfPending($this->student);
    $petugas = User::factory()->role($role)->create();

    foreach ([null, '', '   '] as $kosong) {
        expect(fn () => $this->sanctions->releaseAll($this->student, $petugas, $kosong))->toThrow(WorkflowException::class, 'Alasan pencabutan');
        expect(fn () => $this->sanctions->release(BorrowingSanction::sole(), $petugas, $kosong))->toThrow(WorkflowException::class, 'Alasan pencabutan');
    }
    expect(BorrowingSanction::sole()->released_at)->toBeNull();

    $this->sanctions->releaseAll($this->student, $petugas, 'Surat izin guru');
    $sanksi = BorrowingSanction::sole();
    expect($sanksi->released_by)->toBe($petugas->id)->and($sanksi->release_reason)->toBe('Surat izin guru')
        ->and(AuditLog::firstWhere('action', 'sanction.released')->user_id)->toBe($petugas->id);

    ($this->katalog)()->call('tambah', $this->kabel->id)->assertSet('keranjang', [$this->kabel->id => 1]);
    expect(($this->ajukan)())->toBeInstanceOf(Borrowing::class);

    expect(fn () => $this->sanctions->releaseAll($this->student, $petugas, 'lagi'))->toThrow(WorkflowException::class);
})->with([RoleName::Toolman, RoleName::Admin]);

it('melarang siswa dan Kaprog mencabut', function () {
    ($this->terlambat)($this->laptop);
    $sanksi = BorrowingSanction::sole();

    foreach ([$this->student, $this->other, User::factory()->role(RoleName::Kaprog)->create(), User::factory()->role(RoleName::Toolman)->inactive()->create()] as $actor) {
        expect(fn () => $this->sanctions->release($sanksi, $actor, 'alasan'))->toThrow(AuthorizationException::class);
        expect(fn () => $this->sanctions->releaseAll($this->student, $actor, 'alasan'))->toThrow(AuthorizationException::class);
    }
    expect($sanksi->fresh()->released_at)->toBeNull();
});

it('tidak berlaku dan tidak tampil pada siswa lain', function () {
    ($this->terlambat)($this->laptop);
    $this->sanctions->startIfPending($this->student);

    ($this->katalog)($this->other)
        ->assertDontSee('terlambat mengembalikan')->assertDontSee('Sisa waktu')
        ->call('tambah', $this->kabel->id)->assertSet('keranjang', [$this->kabel->id => 1]);
    expect(($this->ajukan)($this->other))->toBeInstanceOf(Borrowing::class);
});

it('menampilkan widget di Meja Toolman dan mencabut dari sana', function () {
    ($this->terlambat)($this->laptop);
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanSanksi::class)->assertSee('Siswa kena sanksi (1)')->assertSee('Menunggu dimulai');

    $this->sanctions->startIfPending($this->student);
    $this->travel(1)->hours();

    $cabut = TestAction::make('cabutSanksi')->table($this->student);
    Livewire::test(AntreanSanksi::class)
        ->assertSee(['Budi', 'XI TKJ 1', '23:00:00', 'Berjalan', 'Laptop ACER'])
        ->callAction($cabut, ['reason' => ''])->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(AntreanSanksi::class)->callAction($cabut, ['reason' => 'Surat izin'])->assertHasNoFormErrors();

    expect(BorrowingSanction::sole()->release_reason)->toBe('Surat izin');
    Livewire::test(AntreanSanksi::class)->assertSee('Siswa kena sanksi (0)');
    $this->get('/admin/meja')->assertOk()->assertSee('Siswa kena sanksi');
});

it('menampilkan sanksi di profil siswa, dengan tombol cabut hanya untuk Toolman dan Admin', function () {
    ($this->terlambat)($this->laptop);
    $this->sanctions->startIfPending($this->student);
    Filament::setCurrentPanel('admin');

    $this->actingAs(User::factory()->role(RoleName::Kaprog)->create());
    Livewire::test(ViewUser::class, ['record' => $this->student->id])->assertSee('Berjalan')->assertActionHidden('cabutSanksi');

    $this->actingAs($this->toolman);
    Livewire::test(ViewUser::class, ['record' => $this->student->id])
        ->assertActionVisible('cabutSanksi')
        ->callAction('cabutSanksi', ['reason' => 'Surat izin'])
        ->assertHasNoFormErrors()
        ->assertSee('Dicabut')->assertSee('Surat izin');
});

it('menghapus sanksi saat data demo dikembalikan', function () {
    $this->seed();
    $unit = Asset::firstWhere('inventory_number', 'DEMO-015');
    $borrowing = $this->flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $this->flow->approve($borrowing, $this->toolman, [$borrowing->items()->first()->id => $unit->id], now()->addHour());
    $this->flow->checkout($borrowing, $this->toolman);
    $this->travel(2)->hours();
    ($this->terima)($borrowing);
    expect(BorrowingSanction::count())->toBe(1);

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(BorrowingSanction::where('user_id', $this->student->id)->count())->toBe(0)->and(Borrowing::find($borrowing->id))->toBeNull();
});
