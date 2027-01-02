<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Support\FotoBarang;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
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
    $this->student = User::factory()->create([
        'name' => 'Raka Pratama',
        'class_name' => 'XI TKJ 2',
        'pengenalan_dilihat_at' => now(),
    ]);

    $this->jaringan = Category::factory()->create(['name' => 'Jaringan']);
    $this->alatUkur = Category::factory()->create(['name' => 'Alat Ukur']);
    $this->tipeRouter = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Router']);
    $this->tipeSwitch = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Switch']);
    $this->tipeTester = AssetType::create(['category_id' => $this->alatUkur->id, 'name' => 'LAN Tester']);

    $this->router = CatalogItem::create([
        'category_id' => $this->jaringan->id,
        'type_id' => $this->tipeRouter->id,
        'model' => 'hEX RB750Gr3',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);
    Asset::factory()->count(3)->for($this->router, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $this->switch = CatalogItem::create([
        'category_id' => $this->jaringan->id,
        'type_id' => $this->tipeSwitch->id,
        'model' => 'SG108',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);
    Asset::factory()->count(2)->for($this->switch, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $this->tester = CatalogItem::create([
        'category_id' => $this->alatUkur->id,
        'type_id' => $this->tipeTester->id,
        'model' => 'NF-468',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);
    Asset::factory()->count(2)->for($this->tester, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $this->bahan = CatalogItem::factory()->create([
        'category_id' => $this->jaringan->id,
        'type_id' => $this->tipeRouter->id,
        'name' => 'Konektor RJ45 Cat6',
        'tracking_mode' => TrackingMode::Quantity,
        'unit' => 'buah',
        'is_consumable' => true,
        'is_returnable' => false,
        'max_per_request' => 10,
        'low_stock_threshold' => 5,
    ]);
    StockBalance::create(['catalog_item_id' => $this->bahan->id, 'unit' => 'buah']);
    DB::transaction(fn () => app(StockService::class)->post(
        app(StockService::class)->lock([$this->bahan->id])->first(),
        StockMovementType::Initial,
        20,
        null,
        ['source_reference' => 'AWAL-P4-RJ45'],
    ));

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

    $this->sampaiPeriksa = function (array $isi, array $catatanTerima = []): Borrowing {
        $pinjaman = $this->flow->request($this->student, 'Praktik P4', now()->addHours(3), $isi);
        ($this->setujuiAlat)($pinjaman);
        $this->flow->checkout($pinjaman, $this->toolman);
        $itemIds = $pinjaman->items()->orderBy('id')->pluck('id')->all();
        $this->flow->receive($pinjaman->fresh(), $this->toolman, $itemIds, [], $catatanTerima);

        return $pinjaman->fresh();
    };
});

/* 1. Konsistensi Istilah: "loket" -> "meja Toolman" */

it('mengganti seluruh istilah loket menjadi meja Toolman di Login, Katalog, ATM, Pinjaman Saya, dan Meja Toolman', function () {
    foreach (['/siswa/login', '/admin/login'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect(strtolower($html))->not->toContain('loket')
            ->and($html)->toContain('ambil alat di meja Toolman')
            ->and($html)->toContain('Siap diambil di meja Toolman')
            ->and($html)->toContain('Sesi PC meja Toolman otomatis aman');
    }

    $pinjaman = $this->flow->request($this->student, 'Praktik', now()->addHours(3), [$this->router->id => 1]);
    ($this->setujuiAlat)($pinjaman);

    foreach (['/siswa/katalog', '/siswa/pinjaman'] as $url) {
        $html = $this->actingAs($this->student)->get($url)->assertOk()->getContent();
        expect(strtolower($html))->not->toContain('loket');
    }

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    $atmHtml = Livewire::test(Katalog::class)
        ->call('tambah', $this->switch->id)
        ->callAction('ajukan', [
            'purpose' => 'Praktik jaringan',
            'requested_due_at' => now('Asia/Jakarta')->addDay()->format('Y-m-d H:i'),
        ])
        ->assertHasNoFormErrors()
        ->assertSee('Silakan menuju meja Toolman')
        ->html();
    expect(strtolower($atmHtml))->not->toContain('loket');

    $this->flushSession();
    $mejaHtml = $this->actingAs($this->toolman)->get('/admin/meja')->assertOk()->getContent();
    expect(strtolower($mejaHtml))->not->toContain('loket');
});

/* 2. Filter Tipe di Katalog Siswa Kondisional Terhadap Kategori */

it('menyembunyikan baris chip Tipe saat kategori Semua dan menampilkannya hanya saat kategori spesifik dipilih', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    // Default Semua (tab Pinjam Alat): baris Tipe tidak tampil.
    $layar = Livewire::test(Katalog::class)
        ->assertSet('kategori', '')
        ->assertSet('tipe', '')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe')
        ->assertDontSee('Semua tipe');

    // Pilih kategori Jaringan -> baris Tipe tampil hanya dengan tipe milik Jaringan (tanpa LAN Tester, tanpa akhiran kategori).
    $layar->call('pilihKategori', (string) $this->jaringan->id)
        ->assertSeeHtml('pikat-chip-bar is-tipe')
        ->assertSee('Semua tipe')
        ->assertSee('Router')
        ->assertSee('Switch')
        ->assertDontSee('LAN Tester')
        ->assertDontSee('Router (Jaringan)');

    // Pilih tipe spesifik di dalam kategori Jaringan.
    $layar->call('pilihTipe', (string) $this->tipeSwitch->id)
        ->assertSet('tipe', (string) $this->tipeSwitch->id)
        ->assertSee('SG108')
        ->assertDontSee('hEX RB750Gr3');

    // Kembali ke Semua -> tipe otomatis reset dan baris chip Tipe kembali tersembunyi.
    $layar->call('pilihKategori', '')
        ->assertSet('kategori', '')
        ->assertSet('tipe', '')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe')
        ->assertDontSee('Semua tipe');

    // Berlaku konsisten di tab Minta Bahan.
    $layar->call('pilihTab', 'minta')
        ->assertSet('kategori', '')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe')
        ->call('pilihKategori', (string) $this->jaringan->id)
        ->assertSeeHtml('pikat-chip-bar is-tipe')
        ->assertSee('Router')
        ->call('pilihKategori', '')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe');
});

/* 3. Counter Toolbar Meja Toolman Real-Time & Status Pill Badges */

it('memasang penanda polling dan real-time di MejaToolman serta menyegarkan counter saat pengajuan baru masuk', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $meja = Livewire::test(MejaToolman::class)
        ->assertSeeHtml('data-pikat-segar')
        ->assertSeeHtml('wire:poll.10s')
        ->assertSeeHtml('pikat-ringkas-pil')
        ->assertSeeInOrder(['0', 'Menunggu', '0', 'Siap Ambil', '0', 'Dipinjam', '0', 'Periksa']);

    // Pengajuan baru masuk dari siswa di luar halaman Meja Toolman.
    $this->flow->request($this->student, 'Praktik baru', now()->addHours(2), [$this->router->id => 1]);

    // Setelah polling / sinyal AdaKabarBaru memicu $refresh, counter langsung sinkron tanpa hard reload.
    $meja->call('$refresh')
        ->assertSeeInOrder(['1', 'Menunggu', '0', 'Siap Ambil', '0', 'Dipinjam', '0', 'Periksa'])
        ->assertSeeHtml('pikat-ringkas-pil is-tunggu');

    // Interval polling mengikuti config pikat.poll_detik.
    config(['pikat.poll_detik' => 15]);
    Livewire::test(MejaToolman::class)
        ->assertSeeHtml('wire:poll.15s')
        ->assertDontSeeHtml('wire:poll.10s');
});

it('menampilkan status pill badges semantik saat bernilai > 0, tenang saat 0, dan menjaga jumlah kueri tetap konstan saat polling', function () {
    $menunggu = $this->flow->request($this->student, 'Praktik 1', now()->addHours(2), [$this->router->id => 1]);
    $siap = ($this->setujuiAlat)($this->flow->request(User::factory()->create(), 'Praktik 2', now()->addHours(2), [$this->switch->id => 1]));
    $dipinjam = ($this->setujuiAlat)($this->flow->request(User::factory()->create(), 'Praktik 3', now()->addHours(2), [$this->tester->id => 1]));
    $this->flow->checkout($dipinjam, $this->toolman);
    $dipinjam->update(['approved_due_at' => now()->subMinutes(10)]);
    $periksa = ($this->sampaiPeriksa)([$this->router->id => 1]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $meja = Livewire::test(MejaToolman::class)
        ->assertSeeHtml('pikat-ringkas-pil is-tunggu')
        ->assertSeeHtml('pikat-ringkas-pil is-siap')
        ->assertSeeHtml('pikat-ringkas-pil is-pinjam')
        ->assertSeeHtml('pikat-ringkas-pil is-periksa')
        ->assertSeeInOrder(['1', 'Menunggu', '1', 'Siap Ambil', '1', 'Dipinjam', '(1 Terlambat)', '1', 'Periksa']);

    // Ukur jumlah kueri per $refresh tetap konstan ketika baris bertambah.
    $ukur = function () use ($meja): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $meja->call('$refresh');
        $jumlah = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $jumlah;
    };

    $awal = $ukur();
    $this->flow->request(User::factory()->create(), 'Praktik 4', now()->addHours(2), [$this->switch->id => 1]);
    $this->consumables->request(User::factory()->create(), 'Praktik 5', [$this->bahan->id => 2]);
    expect($ukur())->toBe($awal);

    expect($menunggu->exists && $siap->exists && $periksa->exists)->toBeTrue();
});

/* 4. Input Catatan di Modal Periksa Barang & Periksa Sekaligus Menggunakan Pola Tambah Catatan */

it('menyembunyikan textarea catatan di modal Periksa barang secara default dan membukanya lewat tombol Tambah catatan atau saat hasil Rusak', function () {
    $pinjaman = ($this->sampaiPeriksa)([$this->router->id => 1]);
    $item = $pinjaman->items()->sole();

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Default (Layak, tanpa catatan diterima): textarea notes tersembunyi, tombol Tambah catatan rata kiri tampil.
    $layar = Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->assertMountedActionModalSee('Tambah catatan')
        ->assertMountedActionModalSeeHtml('fi-align-start')
        ->assertMountedActionModalDontSeeHtml('<textarea');

    // Klik Tambah catatan -> textarea notes muncul, tombol Tambah catatan hilang.
    $layar->callAction(TestAction::make('tambahCatatan')->schemaComponent('catatan_periksa'))
        ->assertMountedActionModalSeeHtml('<textarea')
        ->assertMountedActionModalDontSee('Tambah catatan');

    // Klik Tutup catatan -> notes dikosongkan dan kembali ke tombol Tambah catatan.
    $layar->fillForm(['notes' => 'Coba isi'])
        ->callAction(TestAction::make('tutupCatatan')->schemaComponent('notes'))
        ->assertMountedActionModalSee('Tambah catatan')
        ->assertMountedActionModalDontSeeHtml('<textarea');

    // Submit tanpa membuka catatan -> nilai null dikirim ke BorrowingWorkflow::inspect().
    $layar->callMountedAction()->assertHasNoFormErrors();
    expect($item->fresh()->returnInspection->notes)->toBeNull()
        ->and($item->fresh()->returnInspection->completed_at)->not->toBeNull();
});

it('membuka textarea catatan otomatis pada modal Periksa barang saat hasil Rusak atau saat sudah ada catatan dari Terima kembali', function () {
    // Kasus A: memilih hasil Rusak langsung membuka textarea Catatan kerusakan wajib.
    $pinjamanRusak = ($this->sampaiPeriksa)([$this->router->id => 1]);
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjamanRusak))
        ->assertMountedActionModalSee('Tambah catatan')
        ->assertMountedActionModalDontSeeHtml('<textarea')
        ->setActionData(['result' => 'damaged'])
        ->assertMountedActionModalSee('Catatan kerusakan')
        ->assertMountedActionModalSeeHtml('<textarea')
        ->assertMountedActionModalDontSee('Tambah catatan')
        ->fillForm(['condition' => 'damaged', 'notes' => 'Port LAN patah'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($pinjamanRusak->items()->sole()->returnInspection->notes)->toBe('Port LAN patah');

    // Kasus B: unit sudah punya catatan saat diterima -> textarea langsung terbuka dengan catatan terisi.
    $pinjamanCatatan = $this->flow->request($this->student, 'Praktik catat', now()->addHours(3), [$this->switch->id => 1]);
    ($this->setujuiAlat)($pinjamanCatatan);
    $this->flow->checkout($pinjamanCatatan, $this->toolman);
    $itemCatatan = $pinjamanCatatan->items()->sole();
    $this->flow->receive($pinjamanCatatan->fresh(), $this->toolman, [$itemCatatan->id], [], [$itemCatatan->id => 'Casing lecet']);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjamanCatatan->fresh()))
        ->assertSchemaStateSet(['notes' => 'Casing lecet'])
        ->assertMountedActionModalSeeHtml('<textarea')
        ->assertMountedActionModalDontSee('Tambah catatan')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($itemCatatan->fresh()->returnInspection->notes)->toBe('Casing lecet');
});

it('menerapkan pola Tambah catatan rata kiri pada modal Periksa sekaligus', function () {
    $pinjaman = ($this->sampaiPeriksa)([$this->router->id => 2]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $layar = Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksaSekaligus')->table($pinjaman))
        ->assertMountedActionModalSee('Tambah catatan')
        ->assertMountedActionModalSeeHtml('fi-align-start')
        ->assertMountedActionModalDontSeeHtml('<textarea');

    $layar->callAction(TestAction::make('tambahCatatan')->schemaComponent('catatan_periksa'))
        ->assertMountedActionModalSeeHtml('<textarea')
        ->fillForm(['condition' => 'good', 'notes' => 'Semua port normal'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    foreach ($pinjaman->items as $item) {
        expect($item->fresh()->returnInspection->notes)->toBe('Semua port normal');
    }
});

/* 5. Rata Kiri Tombol Tambah Catatan & Tambah Kelengkapan */

it('meratakan ke kiri tombol Tambah kelengkapan di Serahkan barang dan Tambah catatan di Terima kembali', function () {
    $pinjaman = $this->flow->request($this->student, 'Praktik P4 align', now()->addHours(3), [$this->router->id => 1]);
    ($this->setujuiAlat)($pinjaman);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Serahkan barang -> Repeater Tambah kelengkapan rata kiri.
    Livewire::test(AntreanSiapDiambil::class)
        ->mountAction(TestAction::make('serahkan')->table($pinjaman))
        ->assertMountedActionModalSee('Tambah kelengkapan')
        ->assertMountedActionModalSeeHtml('fi-fo-repeater-add fi-align-start');

    $this->flow->checkout($pinjaman, $this->toolman);

    // Terima kembali -> Repeater Tambah catatan rata kiri.
    Livewire::test(AntreanDipinjam::class)
        ->mountAction(TestAction::make('terima')->table($pinjaman->fresh()))
        ->assertMountedActionModalSee('Tambah catatan')
        ->assertMountedActionModalSeeHtml('fi-fo-repeater-add fi-align-start');
});

it('memuat aturan CSS status pill counter Meja Toolman, alignment rata kiri, proyeksi stok Tinjau, dan kontrol cepat bahan di public/css/pikat.css', function () {
    $css = file_get_contents(public_path('css/pikat.css'));

    expect($css)
        ->toContain('.pikat-ringkas-pil')
        ->toContain('.fi-fo-repeater-add.fi-align-start')
        ->toContain('.pikat-tinjau-kartu')
        ->toContain('.pikat-tinjau-proyeksi')
        ->toContain('.pikat-tinjau-lencana')
        ->toContain('#EFF6FB')
        ->toContain('.pikat-bahan-cepat')
        ->toContain('.pikat-bahan-stok')
        ->not->toContain('.pikat-tinjau-ringkasan')
        ->not->toContain('.pikat-tinjau-slot')
        ->not->toContain('[data-alokasi=');
});

/* 6. Modal Tinjau Ringkas: Live Stock Projection + 1 Badge Kuota + Highlight Unit */

it('menampilkan proyeksi sisa stok live dan 1 badge kuota ringkas di modal Tinjau tanpa banner bawah maupun slot bar', function () {
    $pinjaman = $this->flow->request($this->student, 'Praktik konfigurasi', now()->addHours(3), [$this->router->id => 2]);
    $itemId = $pinjaman->items()->orderBy('id')->value('id');
    [$u1, $u2] = $this->router->assets()->orderBy('inventory_number')->take(2)->pluck('id')->all();

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // State 0/2: thumbnail 36x36, "3 unit siap", 1 badge amber "0 / 2 · Kurang 2", tanpa banner bawah / slot bar / 3px border data-alokasi.
    $layar = Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($pinjaman))
        ->assertMountedActionModalSeeHtml('pikat-tinjau-kartu')
        ->assertMountedActionModalSeeHtml('width="36" height="36"')
        ->assertMountedActionModalSeeHtml(FotoBarang::url(null, $this->router))
        ->assertMountedActionModalSee('3 unit siap')
        ->assertMountedActionModalSee('0 / 2')
        ->assertMountedActionModalSee('Kurang 2')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-lencana is-kurang')
        ->assertMountedActionModalDontSeeHtml('pikat-tinjau-ringkasan')
        ->assertMountedActionModalDontSeeHtml('pikat-tinjau-slot')
        ->assertMountedActionModalDontSeeHtml('data-alokasi=');

    // State 1/2 (parsial): "3 siap → sisa 2 unit" (amber menipis karena sisa <= 2) + badge "1 / 2 · Kurang 1".
    $layar->fillForm(["unit_{$itemId}" => [$u1]])
        ->assertMountedActionModalSee('3 siap → sisa 2 unit')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-proyeksi is-menipis is-aktif')
        ->assertMountedActionModalSee('1 / 2')
        ->assertMountedActionModalSee('Kurang 1')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-lencana is-kurang');

    // State 2/2 (lengkap): "3 siap → sisa 1 unit" + badge hijau "2 / 2 · Lengkap".
    $layar->fillForm(["unit_{$itemId}" => [$u1, $u2]])
        ->assertMountedActionModalSee('3 siap → sisa 1 unit')
        ->assertMountedActionModalSee('2 / 2')
        ->assertMountedActionModalSee('Lengkap')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-lencana is-lengkap');

    // State Tidak diberikan: kembali "3 unit siap" + badge slate "Dilewati".
    $layar->fillForm(["unit_{$itemId}" => [], "tanpa_{$itemId}" => true])
        ->assertMountedActionModalSee('3 unit siap')
        ->assertMountedActionModalSee('Dilewati')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-lencana is-dilewati');

    // Kasus stok habis (2 dari 2 unit siap dipilih -> sisa 0 unit, nada merah is-habis).
    $pinjamHabis = $this->flow->request(User::factory()->create(), 'Praktik habis', now()->addHours(3), [$this->switch->id => 2]);
    $switchId = $pinjamHabis->items()->orderBy('id')->value('id');
    $switchUnits = $this->switch->assets()->orderBy('inventory_number')->pluck('id')->all();

    Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($pinjamHabis))
        ->fillForm(["unit_{$switchId}" => $switchUnits])
        ->assertMountedActionModalSee('2 siap → sisa 0 unit')
        ->assertMountedActionModalSeeHtml('pikat-tinjau-proyeksi is-habis is-aktif')
        ->assertMountedActionModalSee('Lengkap')
        ->callMountedAction()
        ->assertHasNoFormErrors();
});

/* 7. Modal Ajukan Permintaan & Tinjau Permintaan Bahan: Tombol Cepat & Prediksi Sisa Stok Live */

it('menampilkan tombol cepat dan prediksi sisa stok live di modal Ajukan permintaan siswa serta tetap patuh validasi server', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    // Sebelum diisi: menampilkan tombol cepat (-1, +1, +5, +10) & "Tersedia 20 buah · Maks. 10 buah".
    $layar = Livewire::test(Katalog::class)
        ->call('pilihTab', 'minta')
        ->call('tambahMinta', $this->bahan->id)
        ->mountAction('ajukanMinta')
        ->assertMountedActionModalSeeHtml('pikat-bahan-cepat')
        ->assertMountedActionModalSee('+1')
        ->assertMountedActionModalSee('+5')
        ->assertMountedActionModalSee('+10')
        ->assertMountedActionModalSee('Tersedia 20 buah');

    // Diisi 5 -> "Stok 20 → sisa 15 buah".
    $layar->fillForm(["jumlah_{$this->bahan->id}" => 5])
        ->assertMountedActionModalSee('Stok 20 → sisa 15 buah');

    // Diisi melebihi stok (25) -> peringatan merah & validasi server menolak saat disubmit.
    $layar->fillForm(["jumlah_{$this->bahan->id}" => 25, 'purpose' => 'Praktik berlebih'])
        ->assertMountedActionModalSee('Melebihi stok tersedia (20 buah)')
        ->assertMountedActionModalSeeHtml('pikat-bahan-stok is-bahaya is-aktif')
        ->callMountedAction()
        ->assertHasFormErrors(["jumlah_{$this->bahan->id}"]);

    // Diisi valid (6) -> tersimpan ke ConsumableWorkflow.
    $layar->fillForm(["jumlah_{$this->bahan->id}" => 6, 'purpose' => 'Praktik krimping'])
        ->assertMountedActionModalSee('Stok 20 → sisa 14 buah')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect((int) Borrowing::latest('id')->firstOrFail()->items()->sole()->quantity_requested)->toBe(6);
});

it('menampilkan tombol cepat dan prediksi sisa stok live di modal Tinjau permintaan bahan Toolman', function () {
    $permintaan = $this->consumables->request($this->student, 'Praktik konektor', [$this->bahan->id => 8]);
    $itemId = $permintaan->items()->sole()->id;

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Awal terisi 8 dari stok 20 -> "Diminta 8 buah · Stok 20 → sisa 12 buah".
    $layar = Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($permintaan))
        ->assertMountedActionModalSeeHtml('pikat-bahan-cepat')
        ->assertMountedActionModalSee('+1')
        ->assertMountedActionModalSee('+5')
        ->assertMountedActionModalSee('Diminta 8 buah · Stok 20 → sisa 12 buah');

    // Diubah ke 0 -> keterangan tidak diberikan.
    $layar->fillForm(["jumlah_{$itemId}" => 0])
        ->assertMountedActionModalSee('Diminta 8 buah · Stok 20 buah (tidak diberikan)');

    // Disetujui 5 -> sukses lewat ConsumableWorkflow.
    $layar->fillForm(["jumlah_{$itemId}" => 5])
        ->assertMountedActionModalSee('Diminta 8 buah · Stok 20 → sisa 15 buah')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect((int) $permintaan->fresh()->items()->sole()->quantity_approved)->toBe(5);
});
