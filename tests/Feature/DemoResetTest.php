<?php

use App\Enums\BorrowingStatus;
use App\Enums\ExtensionStatus;
use App\Enums\FollowUpStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\AssetImport;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\DemoAssetSource;
use App\Services\DemoScenario;
use App\Services\DemoStockSource;
use App\Services\StockImport;
use App\Services\StockService;
use App\Support\CsvBerkas;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed();
    $this->siswa = User::firstWhere('username', 'siswa');
    $this->toolman = User::firstWhere('username', 'toolman');
    $this->kaprog = User::firstWhere('username', 'kaprog');
    $this->reset = fn () => $this->artisan('pikat:demo-reset --force');
    $this->unit = fn (string $nomor): Asset => Asset::firstWhere('inventory_number', $nomor);
    $this->pinjaman = fn (string $peran): Borrowing => Borrowing::whereRelation(
        'items.asset', 'inventory_number', app(DemoAssetSource::class)->numberFor($peran),
    )->sole();

    /** Keadaan tanpa id transaksi, nomor transaksi, dan waktu. */
    $this->keadaan = fn (): array => [
        'aset' => Asset::orderBy('id')->get()->map(fn (Asset $a) => $a->only([
            'id', 'catalog_item_id', 'location_id', 'inventory_number', 'condition_status', 'operational_status',
            'notes', 'acquired_period', 'source_reference', 'source_unit', 'needs_verification', 'khusus_guru', 'is_active',
        ]))->toJson(),
        'katalog' => DB::table('catalog_items')->orderBy('id')->get()->map(fn ($k) => collect((array) $k)->except(['updated_at', 'created_at']))->toJson(),
        'saldo' => DB::table('stock_balances')->orderBy('id')->get(['id', 'catalog_item_id', 'location_id', 'quantity', 'unit', 'unit_note'])->toJson(),
        'gerak' => DB::table('stock_movements')->orderBy('id')->get(['catalog_item_id', 'type', 'quantity', 'note', 'source_reference', 'acquired_period'])->toJson(),
        'transaksi' => DB::table('borrowings')->orderBy('id')->get(['type', 'status', 'user_id', 'purpose', 'approved_due_at', 'requested_at'])->toJson(),
        'item' => DB::table('borrowing_items')->orderBy('id')->get(['catalog_item_id', 'asset_id', 'item_status', 'quantity_requested', 'quantity_approved'])->toJson(),
        'lain' => [DueExtension::count(), BorrowingSanction::count(), FollowUp::count(), DB::table('inspections')->count(), DB::table('approvals')->count()],
        'master' => array_map(fn (string $tabel) => DB::table($tabel)->orderBy('id')->pluck('id')->all(), ['categories', 'locations', 'manufacturers', 'asset_types']),
    ];
    // Akun seeder wajib ganti kata sandi saat pertama masuk. Di sini dianggap sudah diganti.
    $this->masuk = function (User $user, string $panel = 'admin'): void {
        $user->forceFill(['must_change_password' => false])->save();
        Filament::setCurrentPanel($panel);
        $this->actingAs($user);
    };
});

it('menghasilkan data yang sama di dua kali jalan, juga setelah dipakai', function () {
    ($this->reset)()->assertSuccessful();
    $pertama = ($this->keadaan)();

    ($this->reset)()->assertSuccessful();
    expect(($this->keadaan)())->toBe($pertama);

    ($this->unit)('DEMO-015')->forceFill(['notes' => 'diubah', 'needs_verification' => true, 'is_active' => false, 'operational_status' => 'maintenance'])->save();
    ($this->unit)('DEMO-015')->catalogItem->update(['is_active' => false]);
    ($this->reset)()->assertSuccessful();
    expect(($this->keadaan)())->toBe($pertama);
});

it('memuat 22 aset dan 6 jenis stok bertanda demo, dan tidak menyimpan peran_demo', function () {
    ($this->reset)()->assertSuccessful();

    expect(Asset::count())->toBe(22)->and(Asset::where('notes', 'not like', 'DATA DEMO. %')->count())->toBe(0)
        ->and(Asset::whereNotNull('serial_number')->orWhereNotNull('source_unit')->count())->toBe(0)
        ->and(StockBalance::count())->toBe(6)
        ->and(DB::table('stock_movements')->where('note', '<>', 'DATA DEMO')->count())->toBe(0)
        ->and(Location::whereRelation('parent', 'name', 'Area TKJ')->where('name', 'R.Bahan')->exists())->toBeTrue()
        ->and(User::count())->toBe(5);

    $peran = array_unique([
        ...array_column(app(DemoAssetSource::class)->rows(), 'peran_demo'), ...array_column(app(DemoStockSource::class)->rows(), 'peran_demo'),
    ]);
    foreach (['assets', 'catalog_items', 'stock_balances', 'stock_movements', 'borrowings', 'borrowing_items'] as $tabel) {
        expect(Schema::hasColumn($tabel, 'peran_demo'))->toBeFalse();
        $isi = DB::table($tabel)->get()->toJson(JSON_UNESCAPED_UNICODE);
        foreach (array_diff($peran, ['Tambah waktu']) as $satu) {
            expect(str_contains($isi, $satu))->toBeFalse("{$tabel}: {$satu}");
        }
    }
});

it('membentuk pinjaman normal, terlambat dengan sanksi berjalan, tambah waktu, dan kerusakan di Kaprog', function () {
    ($this->reset)()->assertSuccessful();

    $normal = ($this->pinjaman)(DemoScenario::NORMAL);
    expect($normal->status)->toBe(BorrowingStatus::Active)->and($normal->approved_due_at->isFuture())->toBeTrue()
        ->and($normal->items()->sole()->catalogItem->name)->toBe('Router - 951 hAP - Mikrotik');

    $terlambat = ($this->pinjaman)(DemoScenario::LATE);
    $sanksi = BorrowingSanction::sole();
    expect($terlambat->status)->toBe(BorrowingStatus::Completed)->and($terlambat->items()->sole()->catalogItem->name)->toBe('Access Point - EAF110 - TP-Link')
        ->and($sanksi->borrowing_id)->toBe($terlambat->id)->and($sanksi->isRunning())->toBeTrue();

    $tambah = DueExtension::sole();
    expect($tambah->status)->toBe(ExtensionStatus::Pending)
        ->and($tambah->borrowing_id)->toBe(($this->pinjaman)(DemoScenario::EXTENSION)->id)
        ->and($tambah->borrowing->items()->sole()->catalogItem->name)->toBe('Multitester - MF-124 - Winner')
        ->and($tambah->borrowing->approved_due_at->isFuture())->toBeTrue();

    $kasus = FollowUp::sole();
    expect($kasus->status)->toBe(FollowUpStatus::Forwarded)->and($kasus->asset->catalogItem->name)->toBe('Tang Crimping - Tanpa model - Commscope')
        ->and($kasus->asset->operational_status)->toBe(OperationalStatus::Maintenance);

    $minta = Borrowing::where('type', 'request')->orderBy('id')->get();
    expect($minta->pluck('status')->all())->toBe([BorrowingStatus::PendingApproval, BorrowingStatus::Completed])
        ->and($minta[0]->items()->sole()->catalogItem->name)->toBe('Connector RJ45 Commscope')
        ->and($minta[1]->items()->sole()->catalogItem->name)->toBe('Kabel UTP BELDEN')
        ->and(Borrowing::where('purpose', 'not like', 'DATA DEMO: %')->count())->toBe(0)
        ->and(Borrowing::where('user_id', '<>', $this->siswa->id)->count())->toBe(0);

    ($this->masuk)($this->toolman);
    Livewire::test(AntreanSanksi::class)->assertSee('Siswa Demo');
    Livewire::test(AntreanTambahWaktu::class)->assertSee('Tambah waktu menunggu (1)')->assertSee('Multitester');
    ($this->masuk)($this->kaprog);
    $this->get('/admin/ringkasan')->assertOk();
    $this->get('/admin/tindak-lanjut')->assertOk()->assertSee('Tang Crimping');
});

it('mengembalikan jam setelah membuat transaksi contoh', function () {
    $sebelum = now()->toIso8601String();
    ($this->reset)()->assertSuccessful();
    expect(now()->toIso8601String())->toBe($sebelum);
});

it('menaruh 6 unit di antrean verifikasi dan tidak menampilkannya ke siswa', function () {
    ($this->reset)()->assertSuccessful();
    expect(Asset::where('needs_verification', true)->orderBy('id')->pluck('inventory_number')->all())
        ->toBe(['DEMO-009', 'DEMO-010', 'DEMO-013', 'DEMO-014', 'DEMO-021', 'DEMO-022']);

    ($this->masuk)($this->toolman);
    Livewire::test(AntreanVerifikasi::class)->assertSee('Perlu verifikasi (6)');

    ($this->masuk)($this->siswa, 'student');
    Livewire::test(Katalog::class)->assertSee(['951 hAP', 'EAF110', 'MF-124', 'Commscope', 'ONE 14.Z1402-3563'])
        ->assertDontSee('VX866TR')->assertDontSee('Printer')->assertDontSee('ONT')->assertDontSee('PC Desktop')->assertDontSee('Papan Tulis');
});

it('menampilkan unit terpasang tetap dan rusak berat di Aset tetapi tidak bisa dipinjam', function () {
    ($this->reset)()->assertSuccessful();

    foreach (['DEMO-011', 'DEMO-012', 'DEMO-017', 'DEMO-018', 'DEMO-019', 'DEMO-020'] as $nomor) {
        $aset = ($this->unit)($nomor);
        expect($aset->is_active)->toBeTrue()->and($aset->allocationBlockReason())->not->toBeNull();
    }
    ($this->masuk)($this->toolman);
    $this->get('/admin/aset?tableSearch=DEMO-0')->assertOk();
    expect(Asset::where('operational_status', 'permanent_placement')->count())->toBe(6)
        ->and(Asset::where('condition_status', 'damaged')->where('operational_status', 'unusable')->count())->toBe(4);
});

it('menampilkan stok habis dan menipis di widget', function () {
    ($this->reset)()->assertSuccessful();
    ($this->masuk)($this->toolman);

    Livewire::test(AntreanStokMenipis::class)->assertSee('Stok menipis (2)')
        ->assertSeeInOrder(['Kabel FO LC to LC 10 meter', 'Habis', 'Kabel Consol USB', 'Menipis'])
        ->assertDontSee('Connector RJ45');
});

it('tidak menyentuh aset, stok, dan transaksi hasil impor nyata dari baris KIR yang sama', function () {
    $baca = fn (string $berkas, array $kolom): array => CsvBerkas::baca(file_get_contents(base_path($berkas)), [...$kolom, 'peran_demo']);

    // Impor nyata lebih dulu, di sistem yang belum berisi data demo.
    Asset::query()->delete();
    $baris = $baca(DemoAssetSource::FILE, AssetImport::COLUMNS);
    expect(app(AssetImport::class)->commit($baris, true, true, 'tes')['created'])->toBe(22);
    foreach (['CCTV', 'Fiber Optik', 'Perangkat Jaringan'] as $nama) {
        Category::firstOrCreate(['name' => $nama]);
    }
    DemoAssetSource::location('Area TKJ > R.Bahan');
    $impor = app(StockImport::class);
    $impor->commit($impor->plan($baca(DemoStockSource::FILE, StockImport::COLUMNS)), 'tes');
    CatalogItem::query()->update(['is_borrowable' => true]);

    // Transaksi nyata yang sudah selesai, atas unit dan stok nyata.
    $siswaNyata = User::factory()->create();
    $unit = Asset::where('needs_verification', false)->where('operational_status', 'ready')->whereNotNull('source_unit')->orderBy('id')->firstOrFail();
    $flow = app(BorrowingWorkflow::class);
    $ditolak = $flow->request($siswaNyata, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);
    $flow->reject($ditolak, $this->toolman, 'penuh');
    $saldo = StockBalance::where('quantity', '>=', 5)->orderBy('id')->firstOrFail();
    $minta = app(ConsumableWorkflow::class);
    $permintaan = $minta->request($siswaNyata, 'Praktik', [$saldo->catalog_item_id => 3]);
    $minta->approve($permintaan, $this->toolman, [$permintaan->items()->sole()->id => 3]);
    $minta->handover($permintaan, $this->toolman);
    app(StockService::class)->correct($saldo, $this->toolman, $saldo->fresh()->quantity, 1, 'hitung');

    $nyata = function (): array {
        $stok = DB::table('stock_movements')->where('type', StockMovementType::Initial->value)->where('source_reference', 'not like', 'DATA DEMO%')->pluck('catalog_item_id');
        $jenis = DB::table('assets')->whereNotNull('source_unit')->pluck('catalog_item_id')->merge($stok)->unique();

        return [
            DB::table('assets')->whereNotNull('source_unit')->orderBy('id')->get()->toJson(),
            DB::table('catalog_items')->whereIn('id', $jenis)->orderBy('id')->get()->toJson(),
            DB::table('stock_balances')->whereIn('catalog_item_id', $stok)->orderBy('id')->get()->toJson(),
            DB::table('stock_movements')->whereIn('catalog_item_id', $stok)->orderBy('id')->get()->toJson(),
            DB::table('borrowings')->whereNot('user_id', $this->siswa->id)->orderBy('id')->get()->toJson(),
            DB::table('borrowing_items')->whereNot('borrower_id', $this->siswa->id)->orderBy('id')->get()->toJson(),
        ];
    };
    $sebelum = $nyata();
    expect($sebelum[4])->not->toBe('[]');

    foreach ([1, 2] as $ignored) {
        ($this->reset)()->assertSuccessful();
        expect($nyata())->toBe($sebelum)
            ->and(Asset::whereNull('source_unit')->count())->toBe(22)->and(StockBalance::count())->toBe(12);
    }
    expect(($this->pinjaman)(DemoScenario::NORMAL)->user_id)->toBe($this->siswa->id);
});

it('menolak transaksi yang mencampur data demo dan nyata tanpa mengubah apa pun', function () {
    $nyata = Asset::factory()->create();
    $flow = app(BorrowingWorkflow::class);
    $campur = $flow->request(User::factory()->create(), 'x', now()->addDay(), [$nyata->catalog_item_id => 1, ($this->unit)('DEMO-015')->catalog_item_id => 1]);
    $flow->reject($campur, $this->toolman, 'tes');
    $sebelum = ($this->keadaan)();

    ($this->reset)()->expectsOutputToContain('mencampur data demo dan data nyata')->assertFailed();
    expect(($this->keadaan)())->toBe($sebelum);
});

it('mengarsipkan aset dan stok demo lama tanpa menghapusnya', function () {
    $lama = Asset::factory()->create(['inventory_number' => 'PIKAT-CMP-201', 'notes' => 'DATA DEMO. KIR lama', 'operational_status' => 'borrowed']);
    $nyata = Asset::factory()->create(['notes' => 'catatan biasa']);
    $jenis = CatalogItem::factory()->create(['tracking_mode' => 'quantity', 'unit' => 'pcs', 'is_consumable' => true, 'is_returnable' => false]);
    StockBalance::create(['catalog_item_id' => $jenis->id, 'unit' => 'pcs']);
    $stok = app(StockService::class);
    DB::transaction(fn () => $stok->post($stok->lock([$jenis->id])->first(), StockMovementType::Initial, 4, null, ['source_reference' => 'DEMO-STOK-1', 'note' => 'DATA DEMO']));

    ($this->reset)()->expectsOutputToContain('1 aset dari data demo lama diarsipkan')->assertSuccessful();

    expect($lama->fresh())->is_active->toBeFalse()->operational_status->toBe(OperationalStatus::Ready)
        ->and($lama->catalogItem->fresh()->is_active)->toBeFalse()
        ->and($nyata->fresh())->is_active->toBeTrue()->and($nyata->catalogItem->fresh()->is_active)->toBeTrue()
        ->and($jenis->fresh()->is_active)->toBeFalse()->and(StockBalance::firstWhere('catalog_item_id', $jenis->id)->quantity)->toBe(4);
});

it('membatalkan semuanya bila skenario tidak bisa dibentuk', function () {
    // Siswa demo masih memegang barang nyata yang lewat tenggat di waktu skenario: pengajuannya ditolak aturan biasa.
    $transaksi = DB::table('borrowings')->insertGetId([
        'transaction_number' => 'NYATA-1', 'user_id' => $this->siswa->id, 'purpose' => 'x', 'status' => 'completed',
        'requested_at' => now()->subWeek(), 'requested_due_at' => now()->subWeek(), 'approved_due_at' => now()->subWeek(),
    ]);
    DB::table('borrowing_sanctions')->insert([
        'user_id' => $this->siswa->id, 'borrowing_id' => $transaksi, 'reason' => 'late', 'triggered_at' => now()->subDays(4),
        'starts_at' => now()->subDays(4), 'ends_at' => now()->addDay(),
    ]);
    $sebelum = ($this->keadaan)();

    ($this->reset)()->expectsOutputToContain('Skenario demo gagal dan semuanya dibatalkan')->assertFailed();
    expect(($this->keadaan)())->toBe($sebelum);
});

it('menolak skenario di production dari jalur mana pun', function () {
    $this->app['env'] = 'production';
    $jumlah = Borrowing::count();

    ($this->reset)()->assertFailed();
    expect(fn () => app(DemoScenario::class)->run([]))->toThrow(RuntimeException::class, 'production')
        ->and(fn () => app(DemoStockSource::class)->sync())->toThrow(RuntimeException::class, 'production')
        ->and(Borrowing::count())->toBe($jumlah)->and(RoleName::cases())->toHaveCount(5);
});
