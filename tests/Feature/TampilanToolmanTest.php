<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Enums\TrackingMode;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ListBorrowings;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\RincianBarang;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** P41-B: jendela Tinjau per kelompok dan baris antrean Meja Toolman. */
beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi']);

    $this->jenis = function (string $nama, int $unit, array $data = []): CatalogItem {
        $jenis = CatalogItem::factory()->create(['name' => $nama, 'max_per_request' => 20, ...$data]);
        Asset::factory()->count($unit)->for($jenis, 'catalogItem')->create();

        return $jenis;
    };
    /** @param  array<int, int>  $isi  [id jenis => jumlah] */
    $this->ajukan = fn (array $isi, ?User $siswa = null): Borrowing => $this->flow->request($siswa ?? $this->student, 'Praktik', now()->addDay(), $isi);
    /** Semua unit yang diminta diberikan. */
    $this->setujui = function (Borrowing $pinjaman): Borrowing {
        $pilihan = [];
        foreach ($pinjaman->items()->orderBy('id')->get() as $item) {
            $pilihan[$item->id] = Asset::query()->allocatable()->where('catalog_item_id', $item->catalog_item_id)->whereNotIn('id', $pilihan)->orderBy('inventory_number')->value('id');
        }

        return $this->flow->approve($pinjaman, $this->toolman, $pilihan, now()->addDay());
    };
    $this->diterima = function (Borrowing $pinjaman): Borrowing {
        ($this->setujui)($pinjaman);
        $this->flow->checkout($pinjaman, $this->toolman);
        $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());

        return $pinjaman;
    };
    $this->layar = function (string $layar, array $isi = []) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);

        return Livewire::test($layar, $isi);
    };
    $this->tinjau = fn (Borrowing $pinjaman) => ($this->layar)(AntreanPersetujuan::class)->mountAction(TestAction::make('tinjau')->table($pinjaman));
    $this->isian = fn (Borrowing $pinjaman, CatalogItem $jenis): int => $pinjaman->items()->where('catalog_item_id', $jenis->id)->min('id');
    /** Id unit yang akan dicentang tombol "Pilihkan". */
    $this->pilihkan = function ($layar, int $id): array {
        $halaman = $layar->instance();
        $aksi = collect($halaman->getSchema($halaman->getMountedActionSchemaName())->getFlatComponents())
            ->first(fn ($satu): bool => $satu instanceof Action && $satu->getName() === "pilihkan_{$id}");
        preg_match('/\[[\d",]*\]/', stripcslashes(str_replace('\u0022', '"', $aksi->getAlpineClickHandler())), $cocok);

        return array_map(intval(...), json_decode($cocok[0], true));
    };
    $this->kueri = function (Closure $jalankan): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $jalankan();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $this->switch = ($this->jenis)('Switch', 6);
    $this->tester = ($this->jenis)('LAN Tester', 3);
});

/* Tinjau */

it('menolak kelompok yang belum dipilih, dan lolos bila Tidak diberikan dicentang', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 5, $this->tester->id => 2]);
    [$switch, $tester] = [($this->isian)($pinjaman, $this->switch), ($this->isian)($pinjaman, $this->tester)];
    $tiga = $this->switch->assets()->orderBy('id')->take(3)->pluck('id')->all();

    $layar = ($this->tinjau)($pinjaman)->fillForm(["unit_{$switch}" => $tiga])->callMountedAction()
        ->assertHasFormErrors(["tanpa_{$tester}"])->assertHasNoFormErrors(["tanpa_{$switch}", "unit_{$switch}"])
        ->assertMountedActionModalSee('LAN Tester belum dipilih. Pilih unitnya, atau centang Tidak diberikan.');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval);

    // Sebagian, 3 dari 5, tidak meminta konfirmasi tambahan.
    $layar->fillForm(["tanpa_{$tester}" => true])->callMountedAction()->assertHasNoFormErrors()->assertNotified();
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Approved)
        ->and($pinjaman->items()->where('item_status', BorrowingItemStatus::Approved)->pluck('asset_id')->sort()->values()->all())->toBe($tiga)
        ->and($pinjaman->items()->where('item_status', BorrowingItemStatus::Rejected)->count())->toBe(4);
});

it('tetap menolak bila semua kelompok Tidak diberikan', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 1, $this->tester->id => 1]);

    ($this->tinjau)($pinjaman)
        ->fillForm(['tanpa_'.($this->isian)($pinjaman, $this->switch) => true, 'tanpa_'.($this->isian)($pinjaman, $this->tester) => true])
        ->callMountedAction()->assertNotified('Belum bisa diproses');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval)
        ->and($pinjaman->items()->where('item_status', '!=', BorrowingItemStatus::Requested)->count())->toBe(0);
});

it('menolak id unit yang tidak bisa dipinjamkan walau dikirim paksa', function () {
    $lain = ($this->setujui)(($this->ajukan)([$this->switch->id => 1], User::factory()->create()));
    $pinjaman = ($this->ajukan)([$this->switch->id => 2]);
    $isian = 'unit_'.($this->isian)($pinjaman, $this->switch);
    $bebas = Asset::query()->allocatable()->where('catalog_item_id', $this->switch->id)->value('id');
    $paksa = [
        'dialokasikan' => $lain->items()->value('asset_id'),
        'rusak' => Asset::factory()->create(['catalog_item_id' => $this->switch->id, 'condition_status' => ConditionStatus::Damaged])->id,
        'perawatan' => Asset::factory()->create(['catalog_item_id' => $this->switch->id, 'operational_status' => OperationalStatus::Maintenance])->id,
        'jenis lain' => $this->tester->assets()->value('id'),
    ];

    foreach ($paksa as $id) {
        ($this->tinjau)($pinjaman)->fillForm([$isian => [$bebas, $id]])->callMountedAction()->assertHasFormErrors(["{$isian}.1"]);
    }
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::PendingApproval)->and($pinjaman->items()->whereNotNull('asset_id')->count())->toBe(0);
});

it('memilihkan paling banyak sejumlah yang diminta, tanpa unit yang sudah dialokasikan, dan tidak otomatis', function () {
    $dipakai = ($this->setujui)(($this->ajukan)([$this->switch->id => 2], User::factory()->create()))->items()->pluck('asset_id')->all();
    $pinjaman = ($this->ajukan)([$this->switch->id => 3, $this->tester->id => 3]);
    // Satu LAN Tester rusak setelah diajukan, jadi yang bisa dipilihkan tinggal dua.
    $this->tester->assets()->first()->update(['condition_status' => ConditionStatus::Damaged]);
    [$switch, $tester] = [($this->isian)($pinjaman, $this->switch), ($this->isian)($pinjaman, $this->tester)];

    $layar = ($this->tinjau)($pinjaman)->assertMountedActionModalSee(['Pilihkan 3 unit', 'Pilihkan 2 unit', 'Dialokasikan ke pengajuan lain (2)']);
    $isi = $layar->instance()->mountedActions[0]['data'];
    expect($isi["unit_{$switch}"] ?? [])->toBe([])->and($isi["unit_{$tester}"] ?? [])->toBe([]);

    $pilihan = ($this->pilihkan)($layar, $switch);
    expect($pilihan)->toHaveCount(3)->and(array_intersect($pilihan, $dipakai))->toBe([])
        ->and(($this->pilihkan)($layar, $tester))->toHaveCount(2);

    $layar->fillForm(["unit_{$switch}" => $pilihan, "unit_{$tester}" => ($this->pilihkan)($layar, $tester)])->callMountedAction()->assertHasNoFormErrors();
    expect($pinjaman->items()->where('item_status', BorrowingItemStatus::Approved)->count())->toBe(5);
});

/* Baris antrean */

it('menampilkan paling banyak tiga baris barang, nomor ringkas, dan tanpa bilah halaman', function () {
    $isi = [$this->switch->id => 3];
    foreach (['Kabel HDMI', 'Laptop', 'Proyektor', 'Tablet'] as $nama) {
        $isi[($this->jenis)($nama, 1)->id] = 1;
    }
    foreach ($this->switch->assets()->orderBy('id')->get() as $i => $unit) {
        $unit->update(['inventory_number' => sprintf('TES-SW-%03d', $i + 1)]);
    }
    ($this->setujui)(($this->ajukan)($isi));

    ($this->layar)(AntreanSiapDiambil::class)->assertSeeInOrder(['Budi', '3x Switch', 'TES-SW-001–003', '+2 barang lain'])
        ->assertDontSee('TES-SW-002')->assertDontSeeHtml('fi-pagination');
});

it('menampilkan bilah halaman bila lebih dari satu halaman', function () {
    $banyak = ($this->jenis)('Obeng', 11);
    foreach (range(1, 11) as $ignored) {
        ($this->ajukan)([$banyak->id => 1], User::factory()->create());
    }

    ($this->layar)(AntreanPersetujuan::class)->assertSeeHtml('fi-pagination');
});

it('tidak menulis Tanpa model atau Tanpa pabrikan di antrean, jendela, dan pesan', function () {
    $jenis = CatalogItem::create(['type_id' => AssetType::resolve($this->switch->category_id, 'Tang')->id, 'max_per_request' => 20])->fresh();
    $jenis->update(['is_borrowable' => true]);
    Asset::factory()->count(3)->for($jenis, 'catalogItem')->create();
    expect($jenis->name)->toBe('Tang - Tanpa model - Tanpa pabrikan');

    $pinjaman = ($this->ajukan)([$jenis->id => 2]);
    ($this->tinjau)($pinjaman)->assertSee('2x Tang')->assertDontSee(['Tanpa model', 'Tanpa pabrikan']);
    ($this->setujui)($pinjaman);
    ($this->layar)(AntreanSiapDiambil::class)->mountAction(TestAction::make('serahkan')->table($pinjaman))->assertDontSee(['Tanpa model', 'Tanpa pabrikan']);
    $this->flow->checkout($pinjaman, $this->toolman);
    ($this->layar)(AntreanDipinjam::class)->mountAction(TestAction::make('terima')->table($pinjaman))->assertDontSee(['Tanpa model', 'Tanpa pabrikan']);
    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    ($this->layar)(AntreanPemeriksaan::class)->mountAction(TestAction::make('periksa')->table($pinjaman))->assertDontSee(['Tanpa model', 'Tanpa pabrikan']);

    foreach ([$this->toolman, $this->student] as $penerima) {
        expect($penerima->notifications()->get()->toJson())->toContain('Tang')->not->toContain('Tanpa model');
    }
});

/* Antrean pemeriksaan: satu baris per transaksi */

it('menampilkan transaksi satu unit dengan tombol Periksa saja, langsung ke unitnya', function () {
    $pinjaman = ($this->diterima)(($this->ajukan)([$this->switch->id => 1]));
    $unit = $pinjaman->items()->sole()->asset;

    $layar = ($this->layar)(AntreanPemeriksaan::class)->assertSee(['Menunggu pemeriksaan (1)', '1x Switch', $unit->inventory_number])
        ->assertActionHidden(TestAction::make('periksaSekaligus')->table($pinjaman))
        ->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->assertMountedActionModalSee($unit->inventory_number)->assertMountedActionModalDontSee('Unit yang diperiksa');
    expect($layar->instance()->mountedActions[0]['data']['condition'])->toBe($unit->condition_status->value);

    $layar->callMountedAction()->assertHasNoFormErrors()->call('muatUlang')->assertSee('Menunggu pemeriksaan (0)');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed)->and($unit->fresh()->operational_status)->toBe(OperationalStatus::Ready);
});

it('menampilkan transaksi beberapa unit sebagai satu baris, dan judulnya menghitung unit', function () {
    $pinjaman = ($this->diterima)(($this->ajukan)([$this->switch->id => 3, $this->tester->id => 2]));
    $lain = ($this->diterima)(($this->ajukan)([$this->switch->id => 1], User::factory()->create()));

    $layar = ($this->layar)(AntreanPemeriksaan::class)->assertSee(['Menunggu pemeriksaan (6)', '3x Switch', '2x LAN Tester'])
        ->assertCountTableRecords(2)->assertCanSeeTableRecords([$pinjaman, $lain], inOrder: true)
        ->assertActionVisible(TestAction::make('periksaSekaligus')->table($pinjaman))
        ->assertActionVisible(TestAction::make('periksa')->table($pinjaman));

    $layar->callAction(TestAction::make('periksaSekaligus')->table($pinjaman), ['condition' => 'good'])->assertHasNoFormErrors()
        ->call('muatUlang')->assertSee('Menunggu pemeriksaan (1)')->assertCountTableRecords(1);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('memeriksa campuran unit layak dan rusak dari baris yang sama', function () {
    $pinjaman = ($this->diterima)(($this->ajukan)([$this->switch->id => 3]));
    [$rusak, $satu, $dua] = $pinjaman->items()->with('asset')->orderBy('id')->get()->all();
    $periksa = TestAction::make('periksa')->table($pinjaman);

    $layar = ($this->layar)(AntreanPemeriksaan::class)->mountAction($periksa)
        ->assertMountedActionModalSee(['Unit yang diperiksa', $rusak->asset->inventory_number, $dua->asset->inventory_number])
        // Tidak ada unit yang terpilih sendiri.
        ->callMountedAction()->assertHasFormErrors(['item' => 'required'])
        ->fillForm(['item' => $rusak->id, 'result' => 'damaged', 'condition' => 'damaged', 'notes' => 'Port mati'])->callMountedAction()->assertHasNoFormErrors()
        ->call('muatUlang')->assertSee(['Menunggu pemeriksaan (2)', '2x Switch'])->assertCountTableRecords(1);
    expect($rusak->fresh()->item_status)->toBe(BorrowingItemStatus::FollowUp)
        ->and($rusak->asset->fresh()->operational_status)->toBe(OperationalStatus::Maintenance)
        ->and($satu->fresh()->item_status)->toBe(BorrowingItemStatus::ReturnReceived);

    $layar->callAction(TestAction::make('periksaSekaligus')->table($pinjaman), ['condition' => 'fair'])->assertHasNoFormErrors()
        ->call('muatUlang')->assertSee('Menunggu pemeriksaan (0)');
    expect($pinjaman->items()->where('item_status', BorrowingItemStatus::Completed)->pluck('id')->sort()->values()->all())->toBe([$satu->id, $dua->id])
        ->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::FollowUp);
});

it('menampilkan hanya unit yang sudah diterima bila sebagian masih dipinjam', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)([$this->switch->id => 3]));
    $this->flow->checkout($pinjaman, $this->toolman);
    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->orderBy('id')->take(2)->pluck('id')->all());

    ($this->layar)(AntreanPemeriksaan::class)->assertSee(['Menunggu pemeriksaan (2)', '2x Switch'])
        ->assertDontSee($pinjaman->items()->where('item_status', BorrowingItemStatus::Issued)->sole()->asset->inventory_number);
});

it('memakai gambar barang pertama yang berlaku di baris itu, bukan yang ditolak atau masih dipinjam', function () {
    $gambar = fn (string $nama): string => FotoBarang::url(null, $nama);
    $pinjaman = ($this->ajukan)([$this->switch->id => 1, $this->tester->id => 1]);
    [$switch, $tester] = $pinjaman->items()->orderBy('id')->get()->all();
    ($this->layar)(AntreanPersetujuan::class)->assertSeeHtml($gambar('Switch'));

    // Switch ditolak, jadi yang diambil dari rak hanya LAN Tester.
    $this->flow->approve($pinjaman, $this->toolman, [$tester->id => $this->tester->assets()->value('id')], now()->addDay());
    expect($switch->fresh()->item_status)->toBe(BorrowingItemStatus::Rejected);
    ($this->layar)(AntreanSiapDiambil::class)->assertSeeHtml($gambar('LAN Tester'))->assertDontSeeHtml($gambar('Switch'));

    $lain = ($this->setujui)(($this->ajukan)([$this->switch->id => 1, $this->tester->id => 1], User::factory()->create()));
    $this->flow->checkout($lain, $this->toolman);
    $this->flow->receive($lain, $this->toolman, [$lain->items()->where('catalog_item_id', $this->tester->id)->value('id')]);
    ($this->layar)(AntreanPemeriksaan::class)->assertSeeHtml($gambar('LAN Tester'))->assertDontSeeHtml($gambar('Switch'));
});

it('tidak memindahkan pilihan ke unit lain bila unitnya selesai diperiksa saat jendela terbuka', function () {
    $pinjaman = ($this->diterima)(($this->ajukan)([$this->switch->id => 2]));
    [$satu, $dua] = $pinjaman->items()->orderBy('id')->get()->all();

    $layar = ($this->layar)(AntreanPemeriksaan::class)->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->fillForm(['item' => $satu->id, 'result' => 'damaged', 'condition' => 'damaged', 'notes' => 'Port mati']);
    $this->flow->inspect($satu, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    $layar->callMountedAction()->assertHasFormErrors(['item'])->assertMountedActionModalSee('Unit ini sudah selesai diperiksa. Pilih unit lain.');
    expect($dua->fresh()->item_status)->toBe(BorrowingItemStatus::ReturnReceived);
});

/* Kueri */

it('tidak menambah kueri di Tinjau saat unitnya bertambah', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 2, $this->tester->id => 1]);
    $buka = fn (): int => ($this->kueri)(fn () => ($this->tinjau)($pinjaman));
    $buka();
    $sedikit = $buka();
    Asset::factory()->count(20)->for($this->switch, 'catalogItem')->create();
    Asset::factory()->count(10)->for($this->tester, 'catalogItem')->create(['condition_status' => ConditionStatus::Damaged]);

    expect($buka())->toBe($sedikit);
});

it('tidak menambah kueri di antrean saat unit dan transaksinya bertambah', function (string $layar, BorrowingStatus $sampai) {
    $banyak = ($this->jenis)('Obeng', 60);
    $isi = function (int $jumlah) use ($banyak, $sampai): void {
        $pinjaman = ($this->ajukan)([$banyak->id => $jumlah], User::factory()->create());
        $langkah = [
            BorrowingStatus::Approved->value => fn () => ($this->setujui)($pinjaman),
            BorrowingStatus::Active->value => fn () => $this->flow->checkout($pinjaman, $this->toolman),
            BorrowingStatus::ReturnReceived->value => fn () => $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all()),
        ];
        foreach ($sampai === BorrowingStatus::PendingApproval ? [] : $langkah as $status => $jalankan) {
            $jalankan();
            if ($status === $sampai->value) {
                break;
            }
        }
    };
    $buka = fn (): int => ($this->kueri)(fn () => ($this->layar)($layar)->assertSee('Obeng'));

    $isi(2);
    $buka();
    $sedikit = $buka();
    $isi(7);
    $isi(7);

    expect($buka())->toBe($sedikit);
})->with([
    'persetujuan' => [AntreanPersetujuan::class, BorrowingStatus::PendingApproval],
    'siap diambil' => [AntreanSiapDiambil::class, BorrowingStatus::Approved],
    'dipinjam' => [AntreanDipinjam::class, BorrowingStatus::Active],
    'pemeriksaan' => [AntreanPemeriksaan::class, BorrowingStatus::ReturnReceived],
]);

it('tidak menambah kueri di antrean verifikasi saat unitnya bertambah', function () {
    $perlu = fn (int $jumlah) => Asset::factory()->count($jumlah)->for($this->switch, 'catalogItem')->create(['needs_verification' => true]);
    $buka = fn (): int => ($this->kueri)(fn () => ($this->layar)(AntreanVerifikasi::class)->assertSee('Switch'));
    $perlu(1);
    $buka();
    $sedikit = $buka();
    $perlu(8);

    expect($buka())->toBe($sedikit);
});

/* Tahap 2: susunan Meja, pencarian per kata, tabel, dan rincian Pengajuan */

it('mencari per kata di antrean, termasuk nama ringkas dan gabungan nama siswa dengan barang', function (string $cari, bool $ketemu) {
    $jenis = ($this->jenis)('Switch - DGS-1100-08 - D-Link', 2);
    $pinjaman = ($this->setujui)(($this->ajukan)([$jenis->id => 1]));
    $layar = ($this->layar)(AntreanSiapDiambil::class, ['cari' => $cari]);

    $ketemu ? $layar->assertCanSeeTableRecords([$pinjaman]) : $layar->assertCanNotSeeTableRecords([$pinjaman]);
})->with([
    ['Switch DGS-1100-08', true], ['switch  d-link', true], ['budi switch', true], ['Budi Obeng', false], ['Switch 100%', false],
]);

it('mencari per kata di antrean verifikasi dan stok menipis', function () {
    $jenis = ($this->jenis)('Switch - DGS-1100-08 - D-Link', 0);
    $unit = Asset::factory()->for($jenis, 'catalogItem')->create(['needs_verification' => true]);
    ($this->layar)(AntreanVerifikasi::class, ['cari' => 'Switch DGS-1100-08'])->assertCanSeeTableRecords([$unit]);
    ($this->layar)(AntreanVerifikasi::class, ['cari' => 'Switch Cisco'])->assertCanNotSeeTableRecords([$unit]);

    $kabel = CatalogItem::factory()->create(['name' => 'Kabel - Tanpa model - Belden', 'tracking_mode' => TrackingMode::Quantity, 'unit' => 'meter', 'low_stock_threshold' => 5]);
    $stok = StockBalance::query()->create(['catalog_item_id' => $kabel->id, 'unit' => 'meter']);
    ($this->layar)(AntreanStokMenipis::class, ['cari' => 'kabel belden'])->assertCanSeeTableRecords([$stok]);
    ($this->layar)(AntreanStokMenipis::class, ['cari' => 'kabel obeng'])->assertCanNotSeeTableRecords([$stok]);
});

it('meringkas antrean kosong dengan polling tetap jalan, dan memunculkannya lagi setelah ada pengajuan baru', function () {
    $layar = ($this->layar)(AntreanPersetujuan::class)->assertSeeHtml('is-kosong')->assertSeeHtml('pikat-antre-kosong')->assertSeeHtml('wire:poll');

    $pinjaman = ($this->ajukan)([$this->switch->id => 1]);
    $layar->call('$refresh')->assertDontSeeHtml('is-kosong')->assertDontSeeHtml('pikat-antre-kosong')
        ->assertSee('Menunggu persetujuan (1)')->assertCanSeeTableRecords([$pinjaman]);
});

it('mendahulukan unit yang ditunggu siswa di antrean verifikasi dan menyebut jumlahnya', function () {
    $tutup = ($this->jenis)('Monitor', 0, ['is_borrowable' => false]);
    $perlu = fn (CatalogItem $jenis, string $nomor, array $data = []): Asset => Asset::factory()->for($jenis, 'catalogItem')->create(['needs_verification' => true, 'inventory_number' => $nomor, ...$data]);
    $tertutup = $perlu($tutup, 'A-001');
    $rusak = $perlu($this->switch, 'A-002', ['condition_status' => ConditionStatus::Damaged]);
    $tetap = $perlu($this->switch, 'A-003', ['operational_status' => OperationalStatus::PermanentPlacement]);
    $siswa = $perlu($this->switch, 'Z-009');

    ($this->layar)(AntreanVerifikasi::class)->assertSee('Perlu verifikasi (4), 1 teratas untuk siswa')
        ->assertCanSeeTableRecords([$siswa, $tertutup, $rusak, $tetap], inOrder: true);
    $siswa->forceFill(['needs_verification' => false])->save();
    ($this->layar)(AntreanVerifikasi::class)->assertSee('Perlu verifikasi (3)')->assertDontSee('teratas untuk siswa');
});

it('menyembunyikan kolom yang mengulang, tetapi bisa ditampilkan lagi', function (string $halaman, array $kolom) {
    $layar = ($this->layar)($halaman);
    foreach ($kolom as $satu) {
        $kolomTabel = $layar->instance()->getTable()->getColumn($satu);
        expect($kolomTabel->isToggleable())->toBeTrue()->and($kolomTabel->isToggledHiddenByDefault())->toBeTrue();
    }
})->with([
    'Pengajuan' => [ListBorrowings::class, ['type']],
    'Katalog' => [ManageCatalogItems::class, ['type.name', 'manufacturer.name', 'model']],
    'Aset' => [ManageAssets::class, ['tipe', 'catalogItem.manufacturer.name', 'catalogItem.model', 'catalogItem.specification', 'bisa']],
]);

it('menampilkan rincian per kelompok tanpa kolom yang seluruhnya kosong', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 3, $this->tester->id => 1]);
    $tabel = fn (): array => RincianBarang::tabel($pinjaman->fresh(['items.catalogItem', 'items.asset', 'items.returnInspection', 'items.components', 'items.followUp']));

    expect($tabel())->toHaveCount(2)->and($tabel()[0])->judul->toBe('Switch')->kurang->toBeNull()
        ->and(array_keys($tabel()[0]['kolom']))->toBe(['unit', 'status'])
        ->and(array_column($tabel()[0]['baris'], 'unit'))->toBe(['3 unit belum dipilih']);

    // Dua dari tiga Switch diberikan, LAN Tester tidak. Satu Switch kembali rusak.
    $items = $pinjaman->items()->where('catalog_item_id', $this->switch->id)->orderBy('id')->pluck('id');
    $unit = $this->switch->assets()->orderBy('inventory_number')->take(2)->get();
    $this->flow->approve($pinjaman, $this->toolman, [$items[0] => $unit[0]->id, $items[1] => $unit[1]->id], now()->addDay());
    $this->flow->checkout($pinjaman, $this->toolman);
    $this->flow->receive($pinjaman, $this->toolman, [$items[0]]);
    expect(array_keys($tabel()[0]['kolom']))->toBe(['unit', 'status', 'diterima']);
    $this->flow->inspect($pinjaman->items()->findOrFail($items[0]), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port 3 mati');

    [$switch, $tester] = $tabel();
    expect(array_keys($switch['kolom']))->toBe(['unit', 'status', 'diterima', 'diperiksa', 'catatan'])
        ->and($switch['kurang'])->toBe('diminta 3, disetujui 2')
        ->and(array_column($switch['baris'], 'unit'))->toBe([$unit[0]->inventory_number, $unit[1]->inventory_number, '1 unit tidak diberikan'])
        ->and(array_column($tester['baris'], 'unit'))->toBe(['1 unit tidak diberikan']);

    $this->actingAs($this->toolman)->get("/admin/pengajuan/{$pinjaman->id}")->assertOk()
        ->assertSee(['diminta 3, disetujui 2', $unit[0]->inventory_number, 'Riwayat kerusakan:', 'Port 3 mati', '1 unit tidak diberikan']);
});

it('tidak menambah kueri di rincian Pengajuan saat unitnya bertambah', function () {
    $banyak = ($this->jenis)('Obeng', 20);
    $buka = fn (Borrowing $pinjaman): int => ($this->kueri)(fn () => $this->actingAs($this->toolman)->get("/admin/pengajuan/{$pinjaman->id}")->assertOk()->assertSee('Obeng'));
    $kecil = ($this->diterima)(($this->ajukan)([$banyak->id => 2]));
    $besar = ($this->diterima)(($this->ajukan)([$banyak->id => 12], User::factory()->create()));
    $buka($kecil);

    expect($buka($besar))->toBe($buka($kecil));
});
