<?php

use App\Enums\BulkTarget;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\AssetTypeResource\Pages\ManageAssetTypes;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Admin\Resources\LocationResource\Pages\ManageLocations;
use App\Filament\Admin\Resources\ManufacturerResource\Pages\ManageManufacturers;
use App\Filament\Admin\Resources\StockResource\Pages\ManageStock;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Services\BulkDeletion;
use App\Services\ConsumableWorkflow;
use App\Services\ManufacturerMerge;
use App\Services\StockService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create();
    $this->hapus = app(BulkDeletion::class);
    $this->aksi = fn () => TestAction::make('hapusMassal')->table()->bulk();

    $this->stok = function (string $nama, ?Location $lokasi = null): StockBalance {
        $jenis = CatalogItem::factory()->create([
            'name' => $nama, 'tracking_mode' => 'quantity', 'unit' => 'pcs', 'is_consumable' => true, 'is_returnable' => false,
        ]);
        $saldo = StockBalance::create(['catalog_item_id' => $jenis->id, 'location_id' => $lokasi?->id, 'unit' => 'pcs']);
        $layanan = app(StockService::class);
        DB::transaction(fn () => $layanan->post($layanan->lock([$jenis->id])->first(), StockMovementType::Initial, 10, null, ['source_reference' => "AWAL-{$nama}"]));

        return $saldo->refresh();
    };

    /** Data yang aman dihapus. */
    $this->aman = fn (BulkTarget $target): Model => match ($target) {
        BulkTarget::Manufacturer => Manufacturer::create(['name' => 'Merek kosong']),
        BulkTarget::Location => Location::factory()->create(),
        BulkTarget::Category => Category::factory()->create(),
        BulkTarget::AssetType => AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Tipe kosong']),
        BulkTarget::CatalogItem => CatalogItem::factory()->create(),
        BulkTarget::Asset => Asset::factory()->create(),
        BulkTarget::Stock => ($this->stok)('Bahan salah'),
        BulkTarget::User => User::factory()->create(),
    };

    $this->pinjam = function (Asset $aset): array {
        $flow = app(BorrowingWorkflow::class);
        $pinjam = $flow->request($this->student, 'x', now()->addDay(), [$aset->catalog_item_id => 1]);
        $item = $pinjam->items()->sole();
        $flow->approve($pinjam, $this->toolman, [$item->id => $aset->id], now()->addDay());
        $flow->checkout($pinjam, $this->toolman);

        return [$flow, $pinjam, $item];
    };
    $this->kembali = function (Asset $aset, InspectionResult $hasil, ConditionStatus $kondisi): void {
        [$flow, $pinjam, $item] = ($this->pinjam)($aset);
        $flow->receive($pinjam, $this->toolman, [$item->id]);
        $flow->inspect($item, $this->toolman, $hasil, $kondisi, 'catatan');
    };
    $this->minta = function (StockBalance $saldo, bool $serahkan): void {
        $layanan = app(ConsumableWorkflow::class);
        $pinjam = $layanan->request($this->student, 'x', [$saldo->catalog_item_id => 1]);
        if ($serahkan) {
            $layanan->approve($pinjam, $this->toolman, [$pinjam->items()->sole()->id => 1]);
            $layanan->handover($pinjam, $this->toolman);
        }
    };

    /** Data yang harus ditahan karena satu keadaan. */
    $this->tahan = function (string $keadaan): Model {
        $aset = fn (): Asset => Asset::factory()->create();
        $jenis = fn (): CatalogItem => CatalogItem::factory()->create();

        return match ($keadaan) {
            'pabrikan dipakai' => tap(Manufacturer::create(['name' => 'Merek dipakai']), fn ($m) => CatalogItem::factory()->create(['manufacturer_id' => $m->id])),
            'lokasi aset' => $aset()->location,
            'lokasi stok' => tap(Location::factory()->create(), fn ($l) => ($this->stok)('Bahan', $l)),
            'lokasi induk' => tap(Location::factory()->create(), fn ($l) => Location::factory()->create(['parent_id' => $l->id])),
            'kategori tipe' => tap(Category::factory()->create(), fn ($k) => AssetType::create(['category_id' => $k->id, 'name' => 'T'])),
            'kategori katalog' => $jenis()->category,
            'kategori induk' => tap(Category::factory()->create(), fn ($k) => Category::factory()->create(['parent_id' => $k->id])),
            'tipe dipakai' => tap(AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'T']), fn ($t) => CatalogItem::create(['type_id' => $t->id])),
            'katalog aset' => $aset()->catalogItem,
            'katalog peminjaman' => tap($aset(), function (Asset $a): void {
                app(BorrowingWorkflow::class)->request($this->student, 'x', now()->addDay(), [$a->catalog_item_id => 1]);
            })->catalogItem,
            'katalog permintaan' => tap(($this->stok)('Bahan'), fn ($s) => ($this->minta)($s, false))->catalogItem,
            'katalog stok' => ($this->stok)('Bahan')->catalogItem,
            'aset dipinjam' => tap($aset(), fn (Asset $a) => ($this->pinjam)($a)),
            'aset status dipinjam' => Asset::factory()->create(['operational_status' => 'borrowed']),
            'aset pernah dipinjam' => tap($aset(), fn (Asset $a) => ($this->kembali)($a, InspectionResult::Passed, ConditionStatus::Good)),
            'aset rusak' => tap($aset(), fn (Asset $a) => ($this->kembali)($a, InspectionResult::Damaged, ConditionStatus::Damaged)),
            'aset diubah' => tap($aset(), fn (Asset $a) => app(AssetRegistry::class)->update($a, ['notes' => 'x'], $this->toolman)),
            'aset diverifikasi' => tap($aset(), function (Asset $a): void {
                $a->forceFill(['needs_verification' => true])->save();
                app(AssetRegistry::class)->verify($a, $this->toolman, ConditionStatus::Good);
            }),
            'stok diserahkan' => tap(($this->stok)('Bahan'), fn ($s) => ($this->minta)($s, true)),
            'akun berriwayat' => tap(User::factory()->role(RoleName::Toolman)->create(), fn (User $u) => app(AssetRegistry::class)->update(Asset::factory()->create(), ['notes' => 'x'], $u)),
            'stok diminta' => tap(($this->stok)('Bahan'), fn ($s) => ($this->minta)($s, false)),
        };
    };
});

dataset('semua menu', [
    'pabrikan' => [BulkTarget::Manufacturer, ManageManufacturers::class, 'pabrikan dipakai'],
    'lokasi' => [BulkTarget::Location, ManageLocations::class, 'lokasi aset'],
    'kategori' => [BulkTarget::Category, ManageCategories::class, 'kategori katalog'],
    'tipe' => [BulkTarget::AssetType, ManageAssetTypes::class, 'tipe dipakai'],
    'katalog' => [BulkTarget::CatalogItem, ManageCatalogItems::class, 'katalog aset'],
    'aset' => [BulkTarget::Asset, ManageAssets::class, 'aset diubah'],
    'stok' => [BulkTarget::Stock, ManageStock::class, 'stok diserahkan'],
    'akun' => [BulkTarget::User, ManageUsers::class, 'akun berriwayat'],
]);

it('menghapus yang aman dan melaporkan yang ditahan di tiap menu', function (BulkTarget $target, string $halaman, string $keadaan) {
    $aman = ($this->aman)($target);
    $tahan = ($this->tahan)($keadaan);
    $this->actingAs($this->admin);

    Livewire::test($halaman)
        ->selectTableRecords([$aman->id, $tahan->id])
        ->mountAction(($this->aksi)())
        ->assertMountedActionModalSee(['1 bisa dihapus, 1 ditahan.', 'Ditahan dan tidak dihapus'])
        ->fillForm(['jumlah' => '1'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('1 data dihapus');

    expect($aman->fresh())->toBeNull()->and($tahan->fresh())->not->toBeNull();

    $audit = AuditLog::where('action', BulkDeletion::AUDIT_ACTION)->sole();
    expect($audit->user_id)->toBe($this->admin->id)->and($audit->subject_type)->toBe($target->value)->and($audit->subject_id)->toBeNull()
        ->and($audit->before_data['ids'])->toBe([$aman->id])->and($audit->after_data)->toEqual(['deleted' => 1, 'held' => 1]);
})->with('semua menu');

it('menahan dengan alasan yang benar', function (BulkTarget $target, string $keadaan, string $alasan) {
    $tahan = ($this->tahan)($keadaan);

    $pratinjau = $this->hapus->preview($target, [$tahan->id], $this->admin);
    expect($pratinjau['deletable'])->toBe([])->and($pratinjau['held'][$tahan->id]['reason'])->toContain($alasan);

    expect(fn () => $this->hapus->run($target, [$tahan->id], 1, $this->admin))->toThrow(WorkflowException::class, 'Tidak ada yang bisa dihapus')
        ->and($tahan->fresh())->not->toBeNull();
})->with([
    [BulkTarget::Manufacturer, 'pabrikan dipakai', 'masih dipakai katalog'],
    [BulkTarget::Location, 'lokasi aset', 'masih dipakai aset'],
    [BulkTarget::Location, 'lokasi stok', 'masih dipakai saldo stok'],
    [BulkTarget::Location, 'lokasi induk', 'punya sub-lokasi'],
    [BulkTarget::Category, 'kategori tipe', 'masih punya tipe'],
    [BulkTarget::Category, 'kategori katalog', 'masih punya jenis katalog'],
    [BulkTarget::Category, 'kategori induk', 'punya sub-kategori'],
    [BulkTarget::AssetType, 'tipe dipakai', 'masih dipakai katalog'],
    [BulkTarget::CatalogItem, 'katalog aset', 'masih punya aset'],
    [BulkTarget::CatalogItem, 'katalog peminjaman', 'punya peminjaman'],
    [BulkTarget::CatalogItem, 'katalog permintaan', 'punya permintaan'],
    [BulkTarget::CatalogItem, 'katalog stok', 'punya saldo stok'],
    [BulkTarget::Asset, 'aset dipinjam', 'sedang dipinjam'],
    [BulkTarget::Asset, 'aset status dipinjam', 'sedang dipinjam'],
    [BulkTarget::Asset, 'aset pernah dipinjam', 'pernah dipinjam atau diminta'],
    [BulkTarget::Asset, 'aset rusak', 'punya laporan kerusakan'],
    [BulkTarget::Asset, 'aset diubah', 'pernah diverifikasi atau diubah petugas'],
    [BulkTarget::Asset, 'aset diverifikasi', 'pernah diverifikasi atau diubah petugas'],
    [BulkTarget::Stock, 'stok diserahkan', 'pernah ada serah-terima'],
    [BulkTarget::Stock, 'stok diminta', 'pernah diminta'],
    [BulkTarget::User, 'akun berriwayat', 'punya catatan verifikasi atau pekerjaan lain'],
]);

it('menghapus hanya yang aman dalam satu batch campuran', function () {
    $aman = Asset::factory()->count(3)->create();
    $tahan = [($this->tahan)('aset dipinjam'), ($this->tahan)('aset diubah')];

    $hasil = $this->hapus->run(BulkTarget::Asset, [...$aman->pluck('id'), ...array_column($tahan, 'id')], 3, $this->admin);

    expect($hasil['deleted'])->toBe(3)->and(array_keys($hasil['held']))->toEqualCanonicalizing(array_column($tahan, 'id'))
        ->and(Asset::pluck('id')->all())->toEqualCanonicalizing(array_column($tahan, 'id'));
});

it('membolehkan aset yang hanya punya catatan pembuatan', function () {
    $aset = app(AssetRegistry::class)->create([
        'catalog_item_id' => CatalogItem::factory()->create()->id, 'location_id' => Location::factory()->create()->id,
        'inventory_number' => 'SALAH-1', 'condition_status' => 'good', 'operational_status' => 'ready',
    ], $this->toolman);

    expect($this->hapus->run(BulkTarget::Asset, [$aset->id], 1, $this->admin)['deleted'])->toBe(1);
});

it('menghapus jenis stok bersama stok awal, penambahan, dan koreksinya', function () {
    $saldo = ($this->stok)('Bahan salah');
    $lain = ($this->stok)('Bahan benar');
    app(StockService::class)->add($saldo, $this->toolman, 5);
    app(StockService::class)->correct($saldo, $this->toolman, 15, 12, 'hitung ulang');

    $this->hapus->run(BulkTarget::Stock, [$saldo->id], 1, $this->admin);

    expect(DB::table('stock_movements')->where('catalog_item_id', $saldo->catalog_item_id)->count())->toBe(0)
        ->and(CatalogItem::find($saldo->catalog_item_id))->toBeNull()
        ->and(DB::table('stock_movements')->where('catalog_item_id', $lain->catalog_item_id)->count())->toBe(1)
        ->and(AuditLog::where('action', BulkDeletion::AUDIT_ACTION)->sole()->before_data)
        ->toMatchArray(['movements_deleted' => 3, 'catalog_item_ids' => [$saldo->catalog_item_id]]);
});

it('membatalkan bila jumlah yang diketik salah', function (string $ketikan) {
    $lokasi = Location::factory()->count(2)->create();
    $this->actingAs($this->admin);

    Livewire::test(ManageLocations::class)->selectTableRecords($lokasi->pluck('id')->all())
        ->callAction(($this->aksi)(), ['jumlah' => $ketikan])->assertHasFormErrors(['jumlah']);

    expect(Location::count())->toBe(2)->and(AuditLog::where('action', BulkDeletion::AUDIT_ACTION)->exists())->toBeFalse();
})->with(['1', '3', '', 'dua']);

it('menolak bila keadaan berubah setelah pratinjau', function () {
    $lokasi = Location::factory()->count(2)->create();
    Asset::factory()->create(['location_id' => $lokasi[0]->id]);

    expect(fn () => $this->hapus->run(BulkTarget::Location, $lokasi->pluck('id')->all(), 2, $this->admin))
        ->toThrow(WorkflowException::class, 'sekarang 1, bukan 2')
        ->and(Location::count())->toBe(2);
});

it('menyembunyikan aksi dari Toolman dan Kaprog, dan menolak panggilan langsung', function (BulkTarget $target, string $halaman) {
    $aman = ($this->aman)($target);

    foreach ([$this->toolman, $this->kaprog, $this->student, User::factory()->role(RoleName::Admin)->inactive()->create()] as $user) {
        expect($user->can('bulkDelete', $target->model()))->toBeFalse()
            ->and(fn () => $this->hapus->preview($target, [$aman->id], $user))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->hapus->run($target, [$aman->id], 1, $user))->toThrow(AuthorizationException::class);
    }

    $this->actingAs($this->toolman);
    Livewire::test($halaman)->assertActionHidden(($this->aksi)())
        ->selectTableRecords([$aman->id])
        ->call('mountAction', 'hapusMassal', [], ['table' => true, 'bulk' => true])
        ->assertSet('mountedActions', [])
        ->call('callMountedAction');

    expect(AuditLog::where('action', BulkDeletion::AUDIT_ACTION)->exists())->toBeFalse()
        ->and($aman->fresh())->not->toBeNull();

    // Hapus tunggal hanya ada untuk akun (P18).
    if ($target !== BulkTarget::User) {
        expect($this->admin->can('delete', $aman))->toBeFalse();
    }
})->with('semua menu');

it('menyembunyikan aksi dari Kaprog di menu yang boleh dibukanya', function (string $halaman) {
    $this->actingAs($this->kaprog);
    Livewire::test($halaman)->assertActionHidden(($this->aksi)());
})->with([ManageAssets::class, ManageStock::class]);

it('membatalkan semuanya bila gagal di tengah', function (BulkTarget $target) {
    $aman = ($this->aman)($target);
    $tabel = ['assets', 'catalog_items', 'stock_balances', 'stock_movements', 'photos', 'locations', 'categories', 'asset_types', 'manufacturers', 'users'];
    $isi = fn (): array => array_map(fn (string $nama): string => DB::table($nama)->orderBy('id')->get()->toJson(), $tabel);
    $sebelum = $isi();
    // Audit ditulis terakhir, jadi semua penghapusan sudah terjadi di dalam transaksi.
    AuditLog::creating(fn () => throw new RuntimeException('gagal di tengah'));

    expect(fn () => $this->hapus->run($target, [$aman->id], 1, $this->admin))->toThrow(RuntimeException::class, 'gagal di tengah');
    expect($isi())->toBe($sebelum);
})->with(BulkTarget::cases());

it('menghapus berkas foto setelah berhasil, dan galat berkas hanya peringatan', function (bool $gagal) {
    Exceptions::fake();
    $jenis = CatalogItem::factory()->create();
    $foto = DB::table('photos')->insertGetId(['disk' => 'public', 'path' => 'photos/a.jpg', 'catalog_item_id' => $jenis->id, 'uploaded_by' => $this->toolman->id]);
    $jenis->forceFill(['photo_id' => $foto])->save();
    Storage::disk('public')->put('photos/a.jpg', 'x');

    if ($gagal) {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->once()->with('photos/a.jpg')->andThrow(new RuntimeException('disk mati'));
        Storage::set('public', $disk);
    }

    $hasil = $this->hapus->run(BulkTarget::CatalogItem, [$jenis->id], 1, $this->admin);

    expect($hasil['files_failed'])->toBe($gagal ? 1 : 0)->and(CatalogItem::find($jenis->id))->toBeNull()->and(DB::table('photos')->count())->toBe(0);
    $gagal ? Exceptions::assertReported(RuntimeException::class) : Storage::disk('public')->assertMissing('photos/a.jpg');
})->with(['berhasil' => [false], 'gagal' => [true]]);

it('tidak menghapus berkas bila transaksinya batal', function () {
    $jenis = CatalogItem::factory()->create();
    DB::table('photos')->insert(['disk' => 'public', 'path' => 'photos/a.jpg', 'catalog_item_id' => $jenis->id, 'uploaded_by' => $this->toolman->id]);
    Storage::disk('public')->put('photos/a.jpg', 'x');
    AuditLog::creating(fn () => throw new RuntimeException('batal'));

    expect(fn () => $this->hapus->run(BulkTarget::CatalogItem, [$jenis->id], 1, $this->admin))->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists('photos/a.jpg');
});

it('menahan jenis yang fotonya dipakai aset lain, dan menghapus foto khusus aset yang terhapus saja', function () {
    $jenis = CatalogItem::factory()->create();
    $foto = DB::table('photos')->insertGetId(['disk' => 'public', 'path' => 'photos/model.jpg', 'catalog_item_id' => $jenis->id, 'uploaded_by' => $this->toolman->id]);
    $khusus = DB::table('photos')->insertGetId(['disk' => 'public', 'path' => 'photos/khusus.jpg', 'uploaded_by' => $this->toolman->id]);
    Asset::factory()->create()->forceFill(['photo_id' => $foto])->save();
    $aset = Asset::factory()->create();
    $aset->forceFill(['photo_id' => $khusus])->save();

    expect($this->hapus->preview(BulkTarget::CatalogItem, [$jenis->id], $this->admin)['held'][$jenis->id]['reason'])->toContain('fotonya dipakai data lain');

    $this->hapus->run(BulkTarget::Asset, [$aset->id], 1, $this->admin);
    expect(DB::table('photos')->pluck('id')->all())->toBe([$foto]);
});

it('memilih semua lintas halaman dengan menghormati filter dan pencarian', function () {
    Location::factory()->count(15)->sequence(fn ($urut) => ['name' => "Salah {$urut->index}", 'is_active' => true])->create();
    Location::factory()->count(4)->sequence(fn ($urut) => ['name' => "Salah arsip {$urut->index}", 'is_active' => false])->create();
    Location::factory()->count(5)->sequence(fn ($urut) => ['name' => "Benar {$urut->index}", 'is_active' => true])->create();
    $this->actingAs($this->admin);

    $halaman = Livewire::test(ManageLocations::class)->searchTable('Salah')->filterTable('is_active', true);
    expect($halaman->instance()->getTableRecords()->count())->toBe(10)
        ->and($halaman->instance()->getAllSelectableTableRecordKeys())->toHaveCount(15);

    // Yang dikirim tombol "Pilih semua": semua hasil filter kecuali yang dikecualikan.
    $halaman->set('isTrackingDeselectedTableRecords', true)->set('deselectedTableRecords', [])
        ->mountAction(($this->aksi)())
        ->assertMountedActionModalSee('15 bisa dihapus, 0 ditahan.')
        ->fillForm(['jumlah' => '15'])->callMountedAction()->assertHasNoFormErrors()->assertNotified('15 data dihapus');

    expect(Location::where('name', 'like', 'Salah arsip%')->count())->toBe(4)
        ->and(Location::where('name', 'like', 'Benar%')->count())->toBe(5)->and(Location::count())->toBe(9);
});

it('menghormati tab lokasi saat memilih semua aset dan memperbarui jumlahnya', function () {
    [$a, $b] = Location::factory()->count(2)->create();
    Asset::factory()->count(12)->create(['location_id' => $a->id]);
    $lain = Asset::factory()->create(['location_id' => $b->id]);
    $this->actingAs($this->admin);

    $halaman = Livewire::test(ManageAssets::class)->set('activeTab', "lokasi-{$a->id}")
        ->set('isTrackingDeselectedTableRecords', true)
        ->callAction(($this->aksi)(), ['jumlah' => '12'])->assertHasNoFormErrors();

    expect(Asset::pluck('id')->all())->toBe([$lain->id])
        ->and($halaman->instance()->getCachedTabs()["lokasi-{$a->id}"]->getBadge())->toBe('0');
});

it('menggabungkan pabrikan ganda dan memindahkan semua katalognya', function () {
    $tujuan = Manufacturer::create(['name' => 'TP-Link']);
    DB::table('manufacturers')->insert(['name' => 'Tp-Link']);
    $lama = Manufacturer::firstWhere('name', 'Tp-Link');
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Access Point']);
    $bertipe = CatalogItem::create(['type_id' => $tipe->id, 'manufacturer_id' => $lama->id, 'model' => 'EAP110']);
    $polos = CatalogItem::factory()->create(['manufacturer_id' => $lama->id]);
    $this->actingAs($this->admin);

    Livewire::test(ManageManufacturers::class)
        ->mountAction(TestAction::make('gabungkan')->table($lama))
        ->assertMountedActionModalSee(['2 barang dipindah ke TP-Link.', $polos->name])
        ->fillForm(['tujuan' => $tujuan->id, 'konfirmasi' => 'Tp-Link'])
        ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Pabrikan digabung');

    expect(Manufacturer::pluck('name')->all())->toBe(['TP-Link'])
        ->and(CatalogItem::where('manufacturer_id', $tujuan->id)->count())->toBe(2)
        ->and($bertipe->fresh()->name)->toBe('Access Point - EAP110 - TP-Link')
        ->and($bertipe->fresh()->identity_key)->toBe(CatalogItem::identityKey($tipe->id, $tujuan->id, 'EAP110', null));

    $audit = AuditLog::where('action', 'manufacturer.merged')->sole();
    expect($audit->subject_id)->toBe($tujuan->id)
        ->and($audit->before_data['catalog_item_ids'])->toEqualCanonicalizing([$bertipe->id, $polos->id])
        ->and($audit->after_data)->toMatchArray(['merged_into' => $tujuan->id, 'moved' => 2]);
});

it('mengisi kunci pabrikan ganda lama setelah gandanya hilang', function () {
    $pemilikKunci = Manufacturer::create(['name' => 'TP-Link']);
    DB::table('manufacturers')->insert(['name' => 'Tp-Link']);
    $tujuan = Manufacturer::firstWhere('name', 'Tp-Link');

    app(ManufacturerMerge::class)->run($pemilikKunci, $tujuan, $this->admin);

    expect($tujuan->fresh()->name_key)->toBe('tp-link')->and(Manufacturer::count())->toBe(1);
});

it('membatalkan gabungan bila ada jenis yang sama, salah konfirmasi, atau gagal di tengah', function () {
    $tujuan = Manufacturer::create(['name' => 'TP-Link']);
    $lama = Manufacturer::create(['name' => 'TP Link']);
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Access Point']);
    CatalogItem::create(['type_id' => $tipe->id, 'manufacturer_id' => $tujuan->id, 'model' => 'EAP110']);
    $ganda = CatalogItem::create(['type_id' => $tipe->id, 'manufacturer_id' => $lama->id, 'model' => 'eap110']);
    $lain = CatalogItem::create(['type_id' => $tipe->id, 'manufacturer_id' => $lama->id, 'model' => 'EAP225']);
    $layanan = app(ManufacturerMerge::class);

    expect($layanan->preview($lama, $tujuan, $this->admin)['conflicts'])->toBe([$ganda->id => $ganda->name])
        ->and(fn () => $layanan->run($lama, $tujuan, $this->admin))->toThrow(WorkflowException::class, 'sudah ada di pabrikan tujuan')
        ->and(fn () => $layanan->run($lama, $lama, $this->admin))->toThrow(WorkflowException::class);

    $ganda->delete();
    $this->actingAs($this->admin);
    Livewire::test(ManageManufacturers::class)
        ->callAction(TestAction::make('gabungkan')->table($lama), ['tujuan' => $tujuan->id, 'konfirmasi' => 'salah'])
        ->assertHasFormErrors(['konfirmasi']);

    AuditLog::creating(fn () => throw new RuntimeException('gagal di tengah'));
    expect(fn () => $layanan->run($lama, $tujuan, $this->admin))->toThrow(RuntimeException::class);

    expect($lain->fresh()->manufacturer_id)->toBe($lama->id)->and($lama->fresh())->not->toBeNull();
});

it('menolak selain Admin menggabungkan pabrikan', function () {
    [$a, $b] = [Manufacturer::create(['name' => 'A']), Manufacturer::create(['name' => 'B'])];

    foreach ([$this->toolman, $this->kaprog, $this->student] as $user) {
        expect(fn () => app(ManufacturerMerge::class)->run($a, $b, $user))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ManufacturerMerge::class)->preview($a, $b, $user))->toThrow(AuthorizationException::class);
    }

    $this->actingAs($this->toolman);
    Livewire::test(ManageManufacturers::class)->assertActionHidden(TestAction::make('gabungkan')->table($a));
});

it('mengubah tipe lewat menu Tipe dan menolak nama ganda', function () {
    $kategori = Category::factory()->create();
    $tipe = AssetType::create(['category_id' => $kategori->id, 'name' => 'Acces Point']);
    AssetType::create(['category_id' => $kategori->id, 'name' => 'Switch']);
    $jenis = CatalogItem::create(['type_id' => $tipe->id, 'model' => 'EAP110']);
    $this->actingAs($this->toolman);
    $ubah = fn (array $data) => Livewire::test(ManageAssetTypes::class)->callAction(TestAction::make('edit')->table($tipe), $data);

    $ubah(['name' => 'SWITCH'])->assertHasFormErrors(['name']);
    $ubah(['name' => 'Access Point', 'is_technical' => false])->assertHasNoFormErrors();

    expect($tipe->fresh())->name->toBe('Access Point')->is_technical->toBeFalse()->category_id->toBe($kategori->id)
        ->and($jenis->fresh()->name)->toBe('Access Point - EAP110 - Tanpa pabrikan');
    $this->actingAs($this->kaprog);
    $this->get('/admin/tipe')->assertForbidden();
});
