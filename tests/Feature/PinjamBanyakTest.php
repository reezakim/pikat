
                                                         
  The configuration file [/dev/null] is not valid JSON.  
                                                         

<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Services\BorrowingWorkflow;
use App\Services\LoanGroups;
use App\Services\StudentAccess;
use App\Support\LiniMasa;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** P41: siswa memilih kelompok dan jumlah, Toolman memilih unitnya. */
beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi']);
    $this->other = User::factory()->create();

    $this->jenis = function (string $nama, int $unit, ?string $kelompok = null, array $data = []): CatalogItem {
        $jenis = CatalogItem::factory()->create(['name' => $nama, 'kelompok_siswa' => $kelompok, ...$data]);
        Asset::factory()->count($unit)->for($jenis, 'catalogItem')->create();

        return $jenis;
    };
    $this->ajukan = fn (CatalogItem $jenis, int $jumlah = 1, ?User $siswa = null): Borrowing => $this->flow
        ->request($siswa ?? $this->student, 'Praktik', now()->addDay(), [$jenis->id => $jumlah]);
    /** Unit pertama untuk baris pertama, dan seterusnya. Baris tanpa unit tidak diberikan. */
    $this->setujui = function (Borrowing $pinjaman, iterable $unit): Borrowing {
        $id = collect($unit)->pluck('id');

        return $this->flow->approve($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->take($id->count())->combine($id)->all(), now()->addDay());
    };
    $this->siswa = function (string $halaman = Katalog::class, ?User $siswa = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($siswa ?? $this->student);

        return Livewire::test($halaman);
    };
    $this->petugas = function (string $layar) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);

        return Livewire::test($layar);
    };
    $this->besok = fn (): array => ['purpose' => 'Praktik', 'requested_due_at' => now('Asia/Jakarta')->addDay()->format('Y-m-d H:i')];

    $this->dlink = ($this->jenis)('Switch - DGS-1100 - D-Link', 3, 'Switch');
    // Ejaan kelompok yang berbeda huruf dan spasi tetap satu kelompok.
    $this->tplink = ($this->jenis)('Switch - TL-SF1008D - TP-Link', 2, ' switch ');
    $this->laptop = ($this->jenis)('Laptop Acer', 6);
});

/* Alur */

it('menjalankan ajukan 5, setujui 3, serahkan, terima 2, lalu terima 1', function () {
    $pinjaman = ($this->ajukan)($this->laptop, 5);
    $unit = $this->laptop->assets()->orderBy('id')->take(3)->get();

    expect($pinjaman->status)->toBe(BorrowingStatus::PendingApproval)->and($pinjaman->items()->count())->toBe(5)
        ->and($pinjaman->items()->pluck('quantity_requested')->map(fn ($jumlah): int => (int) $jumlah)->unique()->all())->toBe([1]);

    ($this->setujui)($pinjaman, $unit);
    $pinjaman->refresh();
    expect($pinjaman->status)->toBe(BorrowingStatus::Approved)
        ->and($pinjaman->items->countBy(fn ($item) => $item->item_status->value)->all())->toBe(['approved' => 3, 'rejected' => 2])
        ->and($pinjaman->items->where('item_status', BorrowingItemStatus::Rejected)->pluck('asset_id')->filter())->toBeEmpty()
        ->and(AuditLog::where('action', 'borrowing.approved')->sole()->after_data)->toMatchArray(['requested' => 5, 'approved' => 3]);

    $this->flow->checkout($pinjaman, $this->toolman);
    $pinjaman->refresh();
    expect($pinjaman->status)->toBe(BorrowingStatus::Active)
        ->and(Asset::where('operational_status', OperationalStatus::Borrowed)->count())->toBe(3)
        ->and($pinjaman->items->countBy(fn ($item) => $item->item_status->value)->all())->toBe(['issued' => 3, 'rejected' => 2]);

    $keluar = $pinjaman->items()->where('item_status', BorrowingItemStatus::Issued)->pluck('id');
    $this->flow->receive($pinjaman, $this->toolman, $keluar->take(2)->all());
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);

    $this->flow->receive($pinjaman, $this->toolman, [$keluar->last()]);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::ReturnReceived);

    expect($this->flow->inspectMany($pinjaman, $this->toolman, $keluar->all(), ConditionStatus::Good))->toBe(3)
        ->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed)
        ->and(Asset::query()->allocatable()->where('catalog_item_id', $this->laptop->id)->count())->toBe(6);
});

it('tidak menghitung baris yang ditolak sebagai kewajiban kembali atau barang yang dipegang', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)($this->laptop, 5), $this->laptop->assets()->take(1)->get());
    $this->flow->checkout($pinjaman, $this->toolman);

    expect(app(LoanGroups::class)->heldBy($this->student)["jenis:{$this->laptop->id}"]['jumlah'])->toBe(1)
        ->and(($this->ajukan)($this->laptop, 4)->items)->toHaveCount(4);
});

/* Kelompok */

it('menampilkan dua jenis sekelompok sebagai satu kartu dengan jumlah gabungan', function () {
    $halaman = ($this->siswa)()->assertSee('Tersedia 5 dari 5 unit')->assertSee('Switch - DGS-1100 - D-Link: 3 dari 3 unit');
    expect($halaman->viewData('barang')->pluck('nama')->all())->toBe(['Laptop Acer', 'Switch']);

    // Ditemukan lewat model salah satu jenis, dan kartunya tetap utuh.
    $halaman->set('cari', 'TL-SF1008D')->assertSee('Tersedia 5 dari 5 unit')->assertDontSee('Laptop Acer');
    $halaman->set('cari', 'switch d-link')->assertSee('Tersedia 5 dari 5 unit');
});

it('menemukan kelompok lewat namanya walau tipenya berbeda', function () {
    ($this->jenis)('Tang Kombinasi - Keliri', 1, 'Tang Potong');

    expect(($this->siswa)()->set('cari', 'potong')->viewData('barang')->pluck('nama')->all())->toBe(['Tang Potong']);
});

it('menyetujui unit dari dua jenis di kelompok yang sama, dan jenisnya mengikuti unit', function () {
    $pinjaman = ($this->ajukan)($this->tplink, 3);
    // Diisi sementara dari jenis yang unitnya paling banyak.
    expect($pinjaman->items()->pluck('catalog_item_id')->unique()->all())->toBe([$this->dlink->id])
        ->and($pinjaman->items()->pluck('kelompok_snapshot')->unique()->all())->toBe(['Switch']);

    ($this->setujui)($pinjaman, [$this->dlink->assets()->first(), ...$this->tplink->assets()->get()]);

    expect($pinjaman->items()->pluck('catalog_item_id')->countBy()->all())->toBe([$this->dlink->id => 1, $this->tplink->id => 2])
        ->and($pinjaman->fresh('items.catalogItem')->studentSummary())->toBe('3 x Switch')
        ->and($pinjaman->fresh('items.catalogItem')->itemSummary())->toBe('Switch - DGS-1100 - D-Link, 2 x Switch - TL-SF1008D - TP-Link');
});

it('menolak unit dari kelompok lain dan dari jenis tertutup di kelompok yang sama', function () {
    $tertutup = ($this->jenis)('Switch - Lama', 2, 'Switch', ['is_borrowable' => false]);
    $pinjaman = ($this->ajukan)($this->dlink, 2);

    foreach ([$this->laptop, $tertutup] as $jenis) {
        expect(fn () => ($this->setujui)($pinjaman, $jenis->assets()->take(1)->get()))->toThrow(WorkflowException::class, 'tidak sesuai dengan barang yang diminta');
    }
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval)->and($pinjaman->items()->whereNotNull('asset_id')->count())->toBe(0);
});

it('tidak menghitung jenis yang ditutup, tetapi tetap menerima unitnya untuk pengajuan yang sudah mencatatnya', function () {
    $lama = ($this->ajukan)($this->dlink, 2);
    app(StudentAccess::class)->set([$this->dlink->id], false, $this->toolman);

    ($this->siswa)(siswa: $this->other)->assertSee('Tersedia 2 dari 2 unit')->assertDontSee('DGS-1100');
    expect(fn () => ($this->ajukan)($this->tplink, 3, $this->other))->toThrow(WorkflowException::class, 'switch hanya tersedia 2 unit');

    ($this->setujui)($lama, [$this->dlink->assets()->first(), $this->tplink->assets()->first()]);
    expect($lama->fresh()->status)->toBe(BorrowingStatus::Approved);
});

it('menyimpan nama kelompok saat diajukan, jadi riwayat tidak ikut berubah', function () {
    $pinjaman = ($this->ajukan)($this->dlink, 2);
    CatalogItem::query()->update(['kelompok_siswa' => null]);

    expect($pinjaman->fresh('items.catalogItem')->studentSummary())->toBe('2 x Switch');
    ($this->siswa)(PinjamanSaya::class)->assertSee('2 x Switch');
});

it('memakai batas jam paling awal di kelompok', function () {
    $this->dlink->update(['borrow_cutoff_time' => '15:00']);
    $this->tplink->update(['borrow_cutoff_time' => '13:00']);

    $kartu = app(LoanGroups::class)->cards()['kelompok:switch'];
    expect($kartu->labelBatasJam())->toBe('13.00')
        ->and($kartu->lewatBatasJam(now('Asia/Jakarta')->setTime(14, 0)))->toBeTrue()
        ->and($kartu->lewatBatasJam(now('Asia/Jakarta')->setTime(12, 0)))->toBeFalse();
});

/* Batas */

it('memakai batas terkecil di antara jenis yang terisi, dan bawaan hanya bila semuanya kosong', function (?int $a, ?int $b, int $batas) {
    $this->dlink->update(['max_per_request' => $a]);
    $this->tplink->update(['max_per_request' => $b]);

    expect(app(LoanGroups::class)->cards()['kelompok:switch']->batas)->toBe($batas);
})->with([
    'semua kosong' => [null, null, 5],
    'satu terisi lebih besar dari bawaan' => [8, null, 8],
    'satu terisi lebih kecil' => [null, 2, 2],
    'keduanya terisi' => [8, 7, 7],
]);

it('membaca bawaan dari config', function () {
    config(['pikat.maks_unit_per_jenis' => 2]);

    expect(fn () => ($this->ajukan)($this->laptop, 3))->toThrow(WorkflowException::class, 'Maksimal 2 unit Laptop Acer per siswa. Kamu mengajukan 3 unit.');
});

it('menghitung batas lintas transaksi dan lintas jenis dalam kelompok', function () {
    $this->dlink->update(['max_per_request' => 4]);
    $a = ($this->ajukan)($this->dlink, 2);
    ($this->setujui)($a, $this->tplink->assets()->get());
    $b = ($this->ajukan)($this->tplink, 1);

    $pesan = "Maksimal 4 unit Switch per siswa. Kamu sudah mengajukan atau meminjam 3 unit ({$a->transaction_number}, {$b->transaction_number}), jadi paling banyak 1 unit lagi.";
    expect(fn () => ($this->ajukan)($this->dlink, 2))->toThrow(WorkflowException::class, $pesan);
    // Dua id dari satu kelompok dalam satu pengajuan dijumlahkan.
    expect(fn () => $this->flow->request($this->student, 'x', now()->addDay(), [$this->dlink->id => 1, $this->tplink->id => 1]))->toThrow(WorkflowException::class, $pesan);

    expect(($this->ajukan)($this->dlink, 1)->items)->toHaveCount(1)
        ->and(($this->ajukan)($this->laptop, 5)->items)->toHaveCount(5)
        ->and(($this->ajukan)($this->dlink, 2, $this->other)->items)->toHaveCount(2);
});

it('membatasi satu pengajuan 20 unit', function () {
    $a = ($this->jenis)('Kabel A', 15, null, ['max_per_request' => 15]);
    $b = ($this->jenis)('Kabel B', 15, null, ['max_per_request' => 15]);

    expect(fn () => $this->flow->request($this->student, 'x', now()->addDay(), [$a->id => 15, $b->id => 6]))->toThrow(WorkflowException::class, 'Paling banyak 20 unit');
    expect($this->flow->request($this->student, 'x', now()->addDay(), [$a->id => 15, $b->id => 5])->items)->toHaveCount(20);
});

it('menjaga dua siswa yang berebut unit yang sama lewat jenis berbeda di satu kelompok', function () {
    $a = ($this->ajukan)($this->dlink, 2);
    $b = ($this->ajukan)($this->tplink, 2, $this->other);
    $unit = $this->tplink->assets()->get();
    ($this->setujui)($a, $unit);

    expect(fn () => ($this->setujui)($b, $unit))->toThrow(WorkflowException::class, 'baru saja dialokasikan');
    expect($b->fresh()->status)->toBe(BorrowingStatus::PendingApproval)->and($b->items()->where('item_status', 'requested')->count())->toBe(2);
});

it('menyimpan kelompok dan batas dari pikat:izin-siswa, dan tidak mengubah batas bila maks_unit kosong', function () {
    $baris = fn (string $maks): array => [['line' => 2, 'error' => null, 'raw' => [], 'values' => [
        'kelompok' => 'Switch Lab', 'barang' => 'Switch', 'pabrikan' => '', 'model' => '', 'spesifikasi' => '', 'izin' => 'pinjam', 'maks_unit' => $maks, 'kelengkapan' => '',
    ]]];
    $tipe = AssetType::resolve($this->dlink->category_id, 'Switch');
    $jenis = CatalogItem::create(['type_id' => $tipe->id, 'model' => 'X1', 'max_per_request' => 3]);
    $kosong = CatalogItem::create(['type_id' => $tipe->id, 'model' => 'X2']);
    Asset::factory()->create(['catalog_item_id' => $jenis->id]);
    Asset::factory()->create(['catalog_item_id' => $kosong->id]);

    $laporan = app(StudentAccess::class)->run($baris(''), 'tes', false);
    expect($laporan['updated'])->toHaveCount(2)
        ->and($jenis->fresh())->kelompok_siswa->toBe('Switch Lab')->max_per_request->toBe(3)
        ->and($kosong->fresh())->kelompok_siswa->toBe('Switch Lab')->max_per_request->toBeNull();

    app(StudentAccess::class)->run($baris('7'), 'tes', false);
    expect([$jenis->fresh()->max_per_request, $kosong->fresh()->max_per_request])->toBe([7, 7]);

    app(StudentAccess::class)->run($baris(''), 'tes', false);
    expect([$jenis->fresh()->max_per_request, $kosong->fresh()->max_per_request])->toBe([7, 7]);
});

it('menolak berkas izin yang memasukkan satu jenis ke dua kelompok', function () {
    $tipe = AssetType::resolve($this->dlink->category_id, 'Router');
    Asset::factory()->create(['catalog_item_id' => CatalogItem::create(['type_id' => $tipe->id, 'model' => 'R1'])->id]);
    $baris = fn (int $nomor, string $kelompok): array => ['line' => $nomor, 'error' => null, 'raw' => [], 'values' => [
        'kelompok' => $kelompok, 'barang' => 'Router', 'pabrikan' => '', 'model' => '', 'spesifikasi' => '', 'izin' => 'pinjam', 'maks_unit' => '', 'kelengkapan' => '',
    ]];

    $laporan = app(StudentAccess::class)->run([$baris(2, 'Router'), $baris(3, 'Router Lab')], 'tes', false);
    expect($laporan['failed'])->toBeTrue()->and($laporan['rows'][1]['reason'])->toContain('sudah masuk kelompok Router di baris 2')
        ->and(CatalogItem::whereNotNull('kelompok_siswa')->where('type_id', $tipe->id)->count())->toBe(0);
});

/* Layar siswa */

it('menambah dan mengurangi jumlah di keranjang, dibatasi unit tersedia dan sisa jatah', function () {
    $this->laptop->update(['max_per_request' => 4]);
    ($this->ajukan)($this->laptop, 1);
    $id = $this->dlink->id;
    $halaman = ($this->siswa)();

    // Id mana pun dari kelompoknya menunjuk kartu yang sama.
    $halaman->call('tambah', $this->tplink->id)->call('tambah', $id)->assertSet('keranjang', [$id => 2])->assertSee('Keranjang: 2 unit')
        ->call('kurang', $id)->assertSet('keranjang', [$id => 1])->call('kurang', $id)->assertSet('keranjang', []);

    foreach (range(1, 7) as $ignored) {
        $halaman->call('tambah', $id)->call('tambah', $this->laptop->id);
    }
    $halaman->assertSet('keranjang', [$id => 5, $this->laptop->id => 3]);
    // Tombol di batas tidak dimatikan, supaya fokus papan ketik tidak hilang.
    $halaman->assertSeeHtml('aria-disabled="true" aria-label="Tambah Switch"')->assertDontSeeHtml('wire:loading.attr="disabled" aria-label="Tambah');

    $halaman->callAction('ajukan', ($this->besok)())->assertHasNoFormErrors();
    expect(Borrowing::latest('id')->first()->items)->toHaveCount(8);
});

it('membaca isi keranjang lama dan menggabungkan dua jenis sekelompok', function () {
    session()->put('lw'.crc32(Katalog::class.'keranjang'), [$this->dlink->id => 1, $this->tplink->id => 1, 999999 => 1]);

    ($this->siswa)()->assertSee('Keranjang: 2 unit')
        ->callAction('ajukan', ($this->besok)())->assertHasNoFormErrors();
    expect(Borrowing::with('items.catalogItem')->sole()->studentSummary())->toBe('2 x Switch');
});

it('menolak jumlah yang dimanipulasi di layanan', function (int $jumlah, string $pesan) {
    expect(fn () => ($this->ajukan)($this->laptop, $jumlah))->toThrow(WorkflowException::class, $pesan);
    expect(Borrowing::count())->toBe(0);
})->with([[0, 'minimal 1'], [-1, 'minimal 1'], [6, 'Maksimal 5 unit'], [21, 'Paling banyak 20 unit']]);

it('menyebut diminta dan disetujui di pinjaman, lini masa, dan notifikasi', function () {
    $pinjaman = ($this->ajukan)($this->dlink, 5);
    expect($this->toolman->notifications()->where('type', PengajuanBaru::class)->sole()->data['body'])->toContain('5 x Switch');

    ($this->setujui)($pinjaman, $this->tplink->assets()->get());
    $pinjaman->refresh();

    expect($this->student->notifications()->where('type', PengajuanDisetujui::class)->sole()->data['body'])->toContain('2 x Switch (diminta 5, disetujui 2)')
        ->and(LiniMasa::untuk($pinjaman)[1]['label'])->toBe('Disetujui 2 dari 5 unit')
        ->and($pinjaman->shortages())->toBe(['Switch: diminta 5, disetujui 2']);
    ($this->siswa)(PinjamanSaya::class)->assertSee('2 x Switch (diminta 5, disetujui 2)')->assertSee('Disetujui 2 dari 5 unit')
        ->assertDontSee('TL-SF1008D');
    ($this->petugas)(AntreanSiapDiambil::class)->assertSee('2 x Switch - TL-SF1008D - TP-Link (diminta 5, disetujui 2)')
        ->mountAction(TestAction::make('serahkan')->table($pinjaman))->assertMountedActionModalSee('Switch: diminta 5, disetujui 2')
        ->callMountedAction();
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);
});

/* Layar Toolman */

it('menampilkan satu daftar centang per kelompok dengan merek, nomor, dan alasan unit tidak layak', function () {
    $rusak = Asset::factory()->create(['inventory_number' => 'TES-RUSAK', 'catalog_item_id' => $this->tplink->id, 'condition_status' => 'damaged']);
    $pinjaman = $this->flow->request($this->student, 'x', now()->addDay(), [$this->dlink->id => 3, $this->laptop->id => 1]);
    $isian = 'unit_'.$pinjaman->items()->where('kelompok_snapshot', 'Switch')->min('id');
    $isianLaptop = 'unit_'.$pinjaman->items()->whereNull('kelompok_snapshot')->value('id');
    $unit = Asset::query()->allocatable()->whereIn('catalog_item_id', [$this->dlink->id, $this->tplink->id])->orderByDesc('id')->pluck('id');

    $layar = ($this->petugas)(AntreanPersetujuan::class)->mountAction(TestAction::make('tinjau')->table($pinjaman))
        ->assertMountedActionModalSee(['3 x Switch', 'Switch: pilih sampai 3 unit', 'Laptop Acer: pilih 1 unit', 'TES-RUSAK', 'rusak berat', 'Switch - TL-SF1008D - TP-Link']);

    $layar->fillForm([$isian => $unit->take(4)->all()])->callMountedAction()->assertHasFormErrors([$isian])
        ->fillForm([$isian => [$rusak->id]])->callMountedAction()->assertHasFormErrors(["{$isian}.0"]);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval);

    // Laptop tidak dicentang: tidak diberikan.
    $layar->fillForm([$isian => $unit->take(2)->all(), $isianLaptop => []])->callMountedAction()->assertHasNoFormErrors();
    expect($pinjaman->fresh('items.catalogItem')->itemSummary())->toContain('(diminta 3, disetujui 2)')->toContain('Laptop Acer (diminta 1, disetujui 0)')
        ->and($pinjaman->items()->where('item_status', 'approved')->pluck('asset_id')->sort()->values()->all())->toBe($unit->take(2)->sort()->values()->all());
});

it('meminta memakai Tolak bila tidak ada unit yang dipilih', function () {
    $pinjaman = ($this->ajukan)($this->laptop, 2);

    ($this->petugas)(AntreanPersetujuan::class)->callAction(TestAction::make('tinjau')->table($pinjaman), [])->assertNotified('Belum bisa diproses');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval)->and($pinjaman->items()->where('item_status', 'rejected')->count())->toBe(0);
});

it('memeriksa sekaligus hanya unit yang layak dari satu transaksi', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)($this->laptop, 3), $this->laptop->assets()->take(3)->get());
    $this->flow->checkout($pinjaman, $this->toolman);
    $id = $pinjaman->items()->pluck('id');
    $this->flow->receive($pinjaman, $this->toolman, $id->all());
    $lain = ($this->setujui)(($this->ajukan)($this->dlink, 1, $this->other), $this->dlink->assets()->take(1)->get());
    $this->flow->checkout($lain, $this->toolman);
    $this->flow->receive($lain, $this->toolman, $lain->items()->pluck('id')->all());

    ($this->petugas)(AntreanPemeriksaan::class)
        ->assertActionHidden(TestAction::make('periksaSekaligus')->table($lain->items()->sole()))
        ->callAction(TestAction::make('periksaSekaligus')->table(BorrowingItem::find($id[0])), ['items' => [$id[0], $id[1]], 'condition' => 'fair'])
        ->assertHasNoFormErrors();
    expect(BorrowingItem::whereKey($id)->orderBy('id')->pluck('item_status')->map->value->all())->toBe(['completed', 'completed', 'return_received'])
        ->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::ReturnReceived)
        ->and($this->laptop->assets()->where('condition_status', 'fair')->count())->toBe(2);

    // Semua atau tidak sama sekali: unit yang sudah selesai membatalkan sisanya.
    expect(fn () => $this->flow->inspectMany($pinjaman, $this->toolman, [$id[1], $id[2]], ConditionStatus::Good))->toThrow(WorkflowException::class, 'tidak sedang menunggu');
    expect(fn () => $this->flow->inspectMany($pinjaman, $this->toolman, [$id[2], $lain->items()->value('id')], ConditionStatus::Good))->toThrow(WorkflowException::class, 'bukan dari transaksi ini');
    expect(fn () => $this->flow->inspectMany($pinjaman, $this->toolman, [$id[2]], ConditionStatus::Damaged))->toThrow(WorkflowException::class, 'Hasil layak');
    expect(fn () => $this->flow->inspectMany($pinjaman, $this->student, [$id[2]], ConditionStatus::Good))->toThrow(AuthorizationException::class);
    expect(BorrowingItem::find($id[2])->item_status)->toBe(BorrowingItemStatus::ReturnReceived);

    $this->flow->inspect(BorrowingItem::find($id[2]), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'port rusak');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::FollowUp);
});

it('mengatur kelompok dan maksimal unit di menu Katalog', function () {
    ($this->petugas)(ManageCatalogItems::class)
        ->callAction(TestAction::make('edit')->table($this->laptop), ['kelompok_siswa' => '  Laptop   Lab ', 'max_per_request' => 2])->assertHasNoFormErrors();

    expect($this->laptop->fresh())->kelompok_siswa->toBe('Laptop Lab')->max_per_request->toBe(2)
        ->and(app(LoanGroups::class)->cards()['kelompok:laptop lab']->batas)->toBe(2);
});

/* Migrasi */

it('naik dan turun bersih, dan berhenti turun bila siswa memegang dua unit sejenis', function () {
    $migrasi = require database_path('migrations/2026_12_25_000001_allow_many_units_per_borrower.php');
    $indeks = fn (): bool => DB::table('pg_indexes')->where('indexname', 'borrowing_items_one_per_borrower_unique')->exists();
    $pinjaman = ($this->ajukan)($this->laptop, 1);

    expect($indeks())->toBeFalse();
    $migrasi->down();
    expect($indeks())->toBeTrue()->and(DB::getSchemaBuilder()->hasColumn('catalog_items', 'kelompok_siswa'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasColumn('borrowing_items', 'kelompok_snapshot'))->toBeFalse();
    $migrasi->up();
    expect($indeks())->toBeFalse()->and($pinjaman->items()->count())->toBe(1);

    $dua = ($this->ajukan)($this->laptop, 2);
    expect(fn () => $migrasi->down())->toThrow(RuntimeException::class, $dua->transaction_number);
    expect($indeks())->toBeFalse()->and(DB::getSchemaBuilder()->hasColumn('catalog_items', 'kelompok_siswa'))->toBeTrue()
        ->and(BorrowingItem::count())->toBe(3);

    // Baris yang sudah ditolak tidak dihitung.
    $this->flow->reject($dua, $this->toolman, 'x');
    $migrasi->down();
    expect($indeks())->toBeTrue();
});
