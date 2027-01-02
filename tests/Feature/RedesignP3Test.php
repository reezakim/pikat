<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanRusak;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Support\FotoBarang;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\StockService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->consumables = app(ConsumableWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Bu Kaprog']);
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin Lab']);
    $this->siswa = User::factory()->create(['name' => 'Raka Pratama', 'class_name' => 'XI TKJ 2']);

    $this->buatAlat = function (string $nama, int $unit = 3): CatalogItem {
        $item = CatalogItem::factory()->create(['name' => $nama, 'max_per_request' => 10]);
        Asset::factory()->count($unit)->for($item, 'catalogItem')->create();

        return $item;
    };

    $this->buatBahan = function (string $nama, int $stok = 20): CatalogItem {
        $item = CatalogItem::factory()->create([
            'name' => $nama,
            'tracking_mode' => TrackingMode::Quantity,
            'unit' => 'pcs',
            'is_consumable' => true,
            'is_returnable' => false,
            'max_per_request' => 10,
            'low_stock_threshold' => 5,
        ]);
        StockBalance::create(['catalog_item_id' => $item->id, 'unit' => 'pcs']);
        DB::transaction(fn () => app(StockService::class)->post(
            app(StockService::class)->lock([$item->id])->first(),
            StockMovementType::Initial,
            $stok,
            null,
            ['source_reference' => "AWAL-{$item->id}"],
        ));

        return $item;
    };

    $this->pinjam = fn (array $isi, ?User $user = null): Borrowing => $this->flow->request(
        $user ?? $this->siswa,
        'Praktik jaringan',
        now()->addHours(3),
        $isi,
    );

    $this->minta = fn (array $isi, ?User $user = null): Borrowing => $this->consumables->request(
        $user ?? $this->siswa,
        'Praktik kabel',
        $isi,
    );

    $this->setujuiAlat = function (Borrowing $pinjaman): Borrowing {
        $pilihan = [];
        foreach ($pinjaman->items()->orderBy('id')->get() as $item) {
            $pilihan[$item->id] = Asset::query()
                ->allocatable()
                ->where('catalog_item_id', $item->catalog_item_id)
                ->whereNotIn('id', $pilihan)
                ->orderBy('inventory_number')
                ->value('id');
        }

        return $this->flow->approve($pinjaman, $this->toolman, $pilihan, now()->addHours(3));
    };

    $this->layar = function (string $kelas, array $props = [], ?User $user = null) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($user ?? $this->toolman);

        return Livewire::test($kelas, $props);
    };

    $this->hitungKueri = function (Closure $aksi): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $aksi();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $this->router = ($this->buatAlat)('Router MikroTik hEX', 4);
    $this->switch = ($this->buatAlat)('Switch Cisco', 4);
    $this->tester = ($this->buatAlat)('LAN Tester', 4);
    $this->rj45 = ($this->buatBahan)('Konektor RJ45 Cat6', 30);
});

/* 1. Toolbar Meja Toolman: Segmented Filter & Flat Inline Counters */

it('menyediakan filter segmented Semua, Pinjam Alat, dan Minta Bahan serta flat inline counters di MejaToolman', function () {
    $pinjamMenunggu = ($this->pinjam)([$this->router->id => 1]);
    $mintaMenunggu = ($this->minta)([$this->rj45->id => 4], User::factory()->create(['name' => 'Sinta Dewi']));

    $siap = ($this->setujuiAlat)(($this->pinjam)([$this->switch->id => 1], User::factory()->create(['name' => 'Dina'])));

    $dipinjam = ($this->setujuiAlat)(($this->pinjam)([$this->tester->id => 1], User::factory()->create(['name' => 'Fajar'])));
    $this->flow->checkout($dipinjam, $this->toolman);
    $dipinjam->update(['approved_due_at' => now()->subMinutes(15)]);

    $meja = ($this->layar)(MejaToolman::class)
        ->assertSet('jenis', 'semua')
        ->assertSeeHtml('pikat-meja-toolbar')
        ->assertSeeHtml('pikat-meja-filter')
        ->assertSeeHtml('pikat-meja-ringkas')
        ->assertSee('Semua')
        ->assertSee('Pinjam Alat')
        ->assertSee('Minta Bahan')
        ->assertSeeInOrder(['2', 'Menunggu', '1', 'Siap Ambil', '1', 'Dipinjam', '(1 Terlambat)']);

    // Filter Pinjam Alat hanya menghitung transaksi pinjam alat.
    $meja->call('pilihJenis', 'pinjam')
        ->assertSet('jenis', 'pinjam')
        ->assertSeeInOrder(['1', 'Menunggu', '1', 'Siap Ambil', '1', 'Dipinjam']);

    // Filter Minta Bahan hanya menghitung transaksi minta bahan.
    $meja->call('pilihJenis', 'minta')
        ->assertSet('jenis', 'minta')
        ->assertSeeInOrder(['1', 'Menunggu', '0', 'Siap Ambil', '0', 'Dipinjam']);

    // Nilai filter tidak valid diabaikan kembali ke semua.
    $meja->call('pilihJenis', 'acak')
        ->assertSet('jenis', 'semua');

    expect($pinjamMenunggu->exists)->toBeTrue()
        ->and($mintaMenunggu->exists)->toBeTrue()
        ->and($siap->exists)->toBeTrue();
});

it('menyaring antrean secara akurat menurut jenis Semua, Pinjam Alat, dan Minta Bahan', function () {
    $pinjamMenunggu = ($this->pinjam)([$this->router->id => 1]);
    $mintaMenunggu = ($this->minta)([$this->rj45->id => 3], User::factory()->create(['name' => 'Sinta']));

    $pinjamSiap = ($this->setujuiAlat)(($this->pinjam)([$this->switch->id => 1], User::factory()->create(['name' => 'Dina'])));
    $mintaSiap = ($this->minta)([$this->rj45->id => 2], User::factory()->create(['name' => 'Nadia']));
    $this->consumables->approve($mintaSiap, $this->toolman, [$mintaSiap->items()->sole()->id => 2]);

    $pinjamAktif = ($this->setujuiAlat)(($this->pinjam)([$this->tester->id => 1], User::factory()->create(['name' => 'Bima'])));
    $this->flow->checkout($pinjamAktif, $this->toolman);

    // Persetujuan: Semua -> keduanya; Pinjam -> hanya pinjam; Minta -> hanya minta.
    ($this->layar)(AntreanPersetujuan::class, ['jenis' => 'semua'])
        ->assertCanSeeTableRecords([$pinjamMenunggu, $mintaMenunggu]);
    ($this->layar)(AntreanPersetujuan::class, ['jenis' => 'pinjam'])
        ->assertCanSeeTableRecords([$pinjamMenunggu])
        ->assertCanNotSeeTableRecords([$mintaMenunggu]);
    ($this->layar)(AntreanPersetujuan::class, ['jenis' => 'minta'])
        ->assertCanSeeTableRecords([$mintaMenunggu])
        ->assertCanNotSeeTableRecords([$pinjamMenunggu]);

    // Siap diambil: Semua -> keduanya; Pinjam -> hanya pinjam; Minta -> hanya minta.
    ($this->layar)(AntreanSiapDiambil::class, ['jenis' => 'semua'])
        ->assertCanSeeTableRecords([$pinjamSiap, $mintaSiap]);
    ($this->layar)(AntreanSiapDiambil::class, ['jenis' => 'pinjam'])
        ->assertCanSeeTableRecords([$pinjamSiap])
        ->assertCanNotSeeTableRecords([$mintaSiap]);
    ($this->layar)(AntreanSiapDiambil::class, ['jenis' => 'minta'])
        ->assertCanSeeTableRecords([$mintaSiap])
        ->assertCanNotSeeTableRecords([$pinjamSiap]);

    // Antrean khusus pinjaman alat menjadi kosong saat filter Minta Bahan aktif.
    ($this->layar)(AntreanDipinjam::class, ['jenis' => 'pinjam'])
        ->assertCanSeeTableRecords([$pinjamAktif]);
    ($this->layar)(AntreanDipinjam::class, ['jenis' => 'minta'])
        ->assertCanNotSeeTableRecords([$pinjamAktif])
        ->assertSeeHtml('is-kosong');

    // Antrean pemeriksaan, tambah waktu, rusak, dan sanksi juga patuh saat filter Minta Bahan.
    $this->flow->receive($pinjamAktif, $this->toolman, $pinjamAktif->items()->pluck('id')->all());
    ($this->layar)(AntreanPemeriksaan::class, ['jenis' => 'minta'])
        ->assertCanNotSeeTableRecords([$pinjamAktif])
        ->assertSee('Menunggu pemeriksaan (0)');

    $this->flow->inspect($pinjamAktif->items()->sole(), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Layar retak');
    ($this->layar)(AntreanRusak::class, ['jenis' => 'minta'])
        ->assertSeeHtml('is-kosong');
    ($this->layar)(AntreanRusak::class, ['jenis' => 'pinjam'])
        ->assertDontSeeHtml('is-kosong');

    ($this->layar)(AntreanTambahWaktu::class, ['jenis' => 'minta'])->assertSeeHtml('is-kosong');
    ($this->layar)(AntreanSanksi::class, ['jenis' => 'minta'])->assertSeeHtml('is-kosong');

    // Widget yang tidak menerima nilai jenis eksplisit (null saat reactive hydration) tetap aman.
    ($this->layar)(AntreanPersetujuan::class, ['jenis' => null])->assertCanSeeTableRecords([$pinjamMenunggu, $mintaMenunggu]);
});

/* 2. Thumbnail 36x36, Stacked Thumbnails (+N), Tag Pinjam/Minta, dan Bebas N+1 */

it('merender thumbnail barang 36x36, tag Pinjam vs Minta, dan label Habis pakai tanpa em dash', function () {
    ($this->pinjam)([$this->router->id => 1]);
    ($this->minta)([$this->rj45->id => 5], User::factory()->create(['name' => 'Sinta Dewi']));

    $html = ($this->layar)(AntreanPersetujuan::class)
        ->assertSeeHtml('pikat-thumb')
        ->assertSeeHtml('width="36" height="36"')
        ->assertSeeHtml(FotoBarang::url(null, $this->router))
        ->assertSeeHtml(FotoBarang::url(null, $this->rj45))
        ->assertSeeHtml('pikat-tag-jenis is-pinjam')
        ->assertSeeHtml('pikat-tag-jenis is-minta')
        ->assertSee('Pinjam')
        ->assertSee('Minta')
        ->assertSee('Habis pakai')
        ->assertSee('tanpa waktu kembali')
        ->html();

    expect($html)->not->toContain('—');
});

it('merender maksimal 2 thumbnail bertumpuk dan chip +N untuk transaksi lebih dari 2 jenis barang', function () {
    $kabel = ($this->buatAlat)('Tang Crimping', 2);
    ($this->pinjam)([
        $this->router->id => 2,
        $this->switch->id => 1,
        $this->tester->id => 1,
        $kabel->id => 1,
    ]);

    $html = ($this->layar)(AntreanPersetujuan::class)
        ->assertSeeHtml('pikat-thumb-stack')
        ->assertSeeHtml('pikat-thumb-sisa')
        ->assertSee('+2')
        ->html();

    // Tepat 2 elemen img thumbnail barang (bukan 4) meskipun ada 4 jenis barang.
    expect(substr_count($html, 'class="pikat-thumb"'))->toBe(2);
});

it('tidak menimbulkan N+1 query saat merender thumbnail di AntreanPersetujuan maupun AntreanRusak', function () {
    $buatRusak = function (): void {
        $alat = ($this->buatAlat)('Switch '.fake()->unique()->lexify('???'), 1);
        $p = ($this->setujuiAlat)(($this->pinjam)([$alat->id => 1], User::factory()->create()));
        $this->flow->checkout($p, $this->toolman);
        $this->flow->receive($p, $this->toolman, $p->items()->pluck('id')->all());
        $this->flow->inspect($p->items()->sole(), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port rusak');
    };

    $buatRusak();
    $bukaRusak = fn (): int => ($this->hitungKueri)(fn () => ($this->layar)(AntreanRusak::class)->assertSeeHtml('pikat-thumb'));
    $bukaRusak();
    $sedikit = $bukaRusak();

    $buatRusak();
    $buatRusak();
    $buatRusak();

    expect($bukaRusak())->toBe($sedikit);

    // Juga cek AntreanPersetujuan dengan beberapa jenis barang per transaksi.
    $buatMulti = fn () => ($this->pinjam)([$this->router->id => 1, $this->switch->id => 1, $this->tester->id => 1], User::factory()->create());
    $buatMulti();
    $bukaSetuju = fn (): int => ($this->hitungKueri)(fn () => ($this->layar)(AntreanPersetujuan::class)->assertSeeHtml('pikat-thumb-stack'));
    $bukaSetuju();
    $sedikitSetuju = $bukaSetuju();

    $buatMulti();
    $buatMulti();

    expect($bukaSetuju())->toBe($sedikitSetuju);
});

/* 3. Tabel Menu Aset Rapi, Stacked Cell, Filter, & Policy */

it('merender kolom gabungan Aset (thumbnail 36x36, nama model, nomor monospace) dan status terpadu di ManageAssets', function () {
    $lokasi = Location::factory()->create(['name' => 'Rak A - Tingkat 1']);
    $unit = Asset::factory()->for($this->router, 'catalogItem')->for($lokasi)->create([
        'inventory_number' => 'TKJ-RTR-099',
        'condition_status' => ConditionStatus::Good,
        'operational_status' => OperationalStatus::Ready,
    ]);
    $unit->forceFill(['needs_verification' => true, 'khusus_guru' => true])->save();

    $html = ($this->layar)(ManageAssets::class)
        ->set('tableRecordsPerPage', 50)
        ->assertCanSeeTableRecords([$unit])
        ->assertSeeHtml('pikat-aset-identitas')
        ->assertSeeHtml('width="36" height="36"')
        ->assertSeeHtml('pikat-nomor')
        ->assertSee('TKJ-RTR-099')
        ->assertSee('Router MikroTik hEX')
        ->assertSee('Rak A - Tingkat 1')
        ->assertSee('Perlu verifikasi')
        ->assertSee(Asset::MARK_TEACHER)
        ->html();

    expect($html)->not->toContain('—');
});

it('mempertahankan Policy Toolman, Kaprog, dan Admin serta aksi verifikasi dan bulk di ManageAssets', function () {
    $unit = Asset::factory()->for($this->router, 'catalogItem')->create(['inventory_number' => 'TKJ-POL-001']);
    $unit->forceFill(['needs_verification' => true])->save();

    // Kaprog bisa melihat aset & Detail, tidak bisa Verifikasi / Ubah / Bulk.
    ($this->layar)(ManageAssets::class, [], $this->kaprog)
        ->set('tableRecordsPerPage', 50)
        ->assertCanSeeTableRecords([$unit])
        ->assertActionVisible(TestAction::make('detail')->table($unit))
        ->assertActionHidden(TestAction::make('verifikasi')->table($unit))
        ->assertActionHidden(TestAction::make('edit')->table($unit));

    // Admin bisa melihat & mengubah.
    ($this->layar)(ManageAssets::class, [], $this->admin)
        ->set('tableRecordsPerPage', 50)
        ->assertCanSeeTableRecords([$unit])
        ->assertActionVisible(TestAction::make('edit')->table($unit))
        ->assertActionVisible(TestAction::make('verifikasi')->table($unit));

    // Toolman bisa menjalankan aksi verifikasi langsung dari tabel aset.
    ($this->layar)(ManageAssets::class, [], $this->toolman)
        ->set('tableRecordsPerPage', 50)
        ->callAction(TestAction::make('verifikasi')->table($unit), ['condition' => 'good'])
        ->assertHasNoFormErrors();

    expect($unit->fresh()->needs_verification)->toBeFalse();
});

/* 4. Polish CSS P3 & Bebas Selektor Mati */

it('memuat aturan workbench P3 serta tabel aset rapi dan membersihkan selektor mati di public/css/pikat.css', function () {
    $css = file_get_contents(public_path('css/pikat.css'));

    expect($css)
        ->toContain('.pikat-meja-toolbar')
        ->toContain('.pikat-meja-ringkas')
        ->toContain('.pikat-thumb')
        ->toContain('.pikat-thumb-stack')
        ->toContain('.pikat-tag-jenis')
        ->toContain('.pikat-aset-identitas')
        ->not->toContain('.pikat-kategori')
        ->not->toContain('.pikat-peminjam');
});
