<?php

use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Resources\ManufacturerResource\Pages\ManageManufacturers;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\User;
use App\Services\DemoAssetSource;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create();
    $this->jaringan = Category::factory()->create(['name' => 'Jaringan']);
    $this->cctv = Category::factory()->create(['name' => 'CCTV']);
    $this->ap = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Access Point']);
    $this->cam = AssetType::create(['category_id' => $this->cctv->id, 'name' => 'IP Cam']);
    $this->tplink = Manufacturer::create(['name' => 'TP-Link']);
    $this->ezviz = Manufacturer::create(['name' => 'Ezviz']);

    $buat = fn (array $jenis, array $aset = []): Asset => Asset::factory()->create([
        'catalog_item_id' => CatalogItem::create($jenis)->id, ...$aset,
    ]);
    $this->a = $buat(['type_id' => $this->ap->id, 'manufacturer_id' => $this->tplink->id, 'model' => 'EAP110', 'specification' => 'Indoor 350 Mbps'], ['serial_number' => 'SN-778']);
    $this->b = $buat(['type_id' => $this->ap->id, 'manufacturer_id' => $this->tplink->id, 'model' => 'EAP225', 'specification' => str_repeat('Panjang ', 20)]);
    $this->c = $buat(['type_id' => $this->cam->id, 'manufacturer_id' => $this->ezviz->id, 'model' => 'C6N']);
    $this->d = Asset::factory()->create(['catalog_item_id' => CatalogItem::factory()->create(['name' => 'Barang lama'])->id]);

    $this->petugas = function (): void {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);
    };
    $this->siswa = function () {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test(Katalog::class);
    };
    $this->tampil = fn ($halaman): array => $halaman->instance()->getTableRecords()->pluck('id')->sort()->values()->all();
    $this->id = fn (string ...$nama): array => array_map(fn (string $satu): int => $this->{$satu}->id, $nama);
});

it('menyaring aset menurut kategori, tipe, pabrikan, dan model', function (array $saring, array $harapan) {
    ($this->petugas)();
    $data = collect($saring)->map(fn (string $nilai) => match ($nilai) {
        'jaringan', 'cctv', 'ap', 'cam', 'tplink', 'ezviz' => (string) $this->{$nilai}->id,
        default => $nilai,
    })->all();

    expect(($this->tampil)(Livewire::test(ManageAssets::class)->filterTable('jenis', $data)))->toBe(($this->id)(...$harapan));
})->with([
    'kategori' => [['kategori' => 'jaringan'], ['a', 'b']],
    'tipe' => [['tipe' => 'cam'], ['c']],
    'pabrikan' => [['pabrikan' => 'tplink'], ['a', 'b']],
    'model tanpa beda huruf' => [['model' => 'eap110'], ['a']],
    'gabungan' => [['kategori' => 'jaringan', 'tipe' => 'ap', 'pabrikan' => 'tplink', 'model' => 'EAP225'], ['b']],
    'gabungan tanpa hasil' => [['kategori' => 'cctv', 'pabrikan' => 'tplink'], []],
    'nilai ngawur diabaikan' => [['kategori' => "1' OR '1'='1"], ['a', 'b', 'c', 'd']],
]);

it('membatasi pilihan tipe dan model pada kategori yang dipilih', function () {
    ($this->petugas)();
    $halaman = Livewire::test(ManageAssets::class);
    $opsi = fn (string $isian): array => array_values($halaman->instance()->getTableFiltersForm()
        ->getComponentByStatePath('jenis')->getChildSchema()->getFlatFields()[$isian]->getOptions());

    expect($opsi('tipe'))->toBe(['Access Point (Jaringan)', 'IP Cam (CCTV)'])->and($opsi('model'))->toBe(['C6N', 'EAP110', 'EAP225']);

    $halaman->set('tableDeferredFilters.jenis.kategori', (string) $this->cctv->id);
    expect($opsi('tipe'))->toBe(['IP Cam'])->and($opsi('model'))->toBe(['C6N']);
});

it('mencari aset lewat tipe, pabrikan, model, spesifikasi, seri, dan nomor', function (string $cari, array $harapan) {
    ($this->petugas)();
    expect(($this->tampil)(Livewire::test(ManageAssets::class)->searchTable($cari)))->toBe(($this->id)(...$harapan));
})->with([
    ['access point', ['a', 'b']], ['ezviz', ['c']], ['eap225', ['b']], ['350 Mbps', ['a']], ['SN-778', ['a']],
    ['Barang lama', ['d']], ['access eap110 tp-link', ['a']],
]);

it('menampilkan kolom aset dan memangkas spesifikasi', function () {
    ($this->petugas)();
    Livewire::test(ManageAssets::class)
        ->assertTableColumnStateSet('tipe', 'Access Point', $this->a)
        ->assertTableColumnStateSet('tipe', 'Barang lama', $this->d)
        ->assertTableColumnStateSet('catalogItem.manufacturer.name', 'TP-Link', $this->a)
        ->assertTableColumnStateSet('catalogItem.model', 'EAP110', $this->a)
        ->assertTableColumnStateSet('lokasi', $this->a->location->name, $this->a)
        ->assertTableColumnFormattedStateSet('catalogItem.specification', 'Panjang Panjang Panjang Panjang Panjang...', $this->b);
});

it('mencari nomor inventaris di menu Aset', function () {
    ($this->petugas)();
    expect(($this->tampil)(Livewire::test(ManageAssets::class)->searchTable($this->c->inventory_number)))->toBe(($this->id)('c'));
});

it('menyaring dan mengelompokkan katalog siswa per tipe', function () {
    $halaman = ($this->siswa)()
        ->assertSeeInOrder(['Access Point', 'EAP110', 'EAP225', 'IP Cam', 'C6N', 'Lainnya', 'Barang lama'])
        ->assertSee(['Pabrikan: TP-Link', 'Model: EAP110']);

    $halaman->set('kategori', (string) $this->jaringan->id)->assertSee('Model: EAP110')->assertDontSee('Model: C6N')->assertDontSee('Barang lama');
    $halaman->set('kategori', '')->set('tipe', (string) $this->cam->id)->assertSee('Model: C6N')->assertDontSee('Model: EAP110');
    // Tipe dari kategori lain tidak tertinggal.
    $halaman->set('kategori', (string) $this->jaringan->id)->assertSet('tipe', '')->assertSee('Model: EAP110');
    $halaman->set('kategori', '')->set('cari', 'access tp-link eap225')->assertSee('Model: EAP225')->assertDontSee('Model: EAP110');
    $halaman->set('cari', '')->set('tipe', 'ngawur')->assertSee('Model: EAP110');
});

it('tidak menampilkan tipe teknis tanpa pabrikan dan model ke siswa', function () {
    $tipe = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Modem']);
    $jenis = CatalogItem::create(['type_id' => $tipe->id]);
    Asset::factory()->create(['catalog_item_id' => $jenis->id])->forceFill(['needs_verification' => true])->save();

    ($this->siswa)()->assertDontSee('Modem');
});

it('menyaring dan mengelompokkan katalog admin', function () {
    ($this->petugas)();
    $halaman = Livewire::test(ManageCatalogItems::class);
    expect($halaman->instance()->getTableRecords()->pluck('name')->all())->toBe([
        'Access Point - EAP110 - TP-Link', 'Access Point - EAP225 - TP-Link', 'IP Cam - C6N - Ezviz', 'Barang lama',
    ]);
    $halaman->assertSee('Belum bertipe');

    $halaman->filterTable('jenis', ['tipe' => (string) $this->cam->id])->assertCountTableRecords(1);
    $halaman->filterTable('jenis', ['kategori' => (string) $this->jaringan->id])->assertCountTableRecords(2);
});

it('membuat jenis barang dengan nama turunan dan menolak yang sama', function () {
    ($this->petugas)();
    $data = ['category_id' => $this->jaringan->id, 'type_id' => $this->ap->id, 'manufacturer_id' => $this->tplink->id, 'model' => 'EAP245', 'specification' => null];

    Livewire::test(ManageCatalogItems::class)->callAction('create', $data)->assertHasNoFormErrors();
    expect(CatalogItem::firstWhere('model', 'EAP245')?->name)->toBe('Access Point - EAP245 - TP-Link');

    Livewire::test(ManageCatalogItems::class)->callAction('create', [...$data, 'model' => 'eap245'])->assertNotified('Belum bisa diproses');
    expect(CatalogItem::whereRaw("lower(model) = 'eap245'")->count())->toBe(1);

    Livewire::test(ManageCatalogItems::class)->callAction('create', [...$data, 'type_id' => null])->assertHasFormErrors(['type_id' => 'required']);
    // Tipe dari kategori lain ditolak.
    Livewire::test(ManageCatalogItems::class)->callAction('create', [...$data, 'model' => 'X', 'type_id' => $this->cam->id])->assertHasFormErrors(['type_id']);
    expect(CatalogItem::where('model', 'X')->exists())->toBeFalse();
});

it('memperingatkan bila pabrikan dan model kosong', function () {
    ($this->petugas)();
    $kursi = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Kursi']);
    $peringatan = 'Peringatan: pabrikan dan model kosong';

    $halaman = Livewire::test(ManageCatalogItems::class)->mountAction('create')
        ->set('mountedActions.0.data.category_id', $this->jaringan->id)
        ->set('mountedActions.0.data.type_id', $this->ap->id)
        ->assertMountedActionModalSee($peringatan);
    $halaman->set('mountedActions.0.data.model', 'EAP245')->assertMountedActionModalDontSee($peringatan);
    $halaman->set('mountedActions.0.data.model', '')->set('mountedActions.0.data.type_id', $kursi->id)->assertMountedActionModalDontSee($peringatan);
});

it('membuat tipe dan pabrikan di tempat, dan memakai yang sudah ada bila hanya beda huruf', function () {
    ($this->petugas)();
    $buat = function (string $isian, string $nama) {
        $halaman = Livewire::test(ManageCatalogItems::class)->mountAction('create')
            ->set('mountedActions.0.data.category_id', $this->jaringan->id);
        $halaman->callAction(TestAction::make('createOption')->schemaComponent($isian), ['name' => $nama])->assertHasNoFormErrors();

        return (int) $halaman->get("mountedActions.0.data.{$isian}");
    };

    expect($buat('type_id', 'access  POINT'))->toBe($this->ap->id)
        ->and($buat('type_id', 'Switch'))->toBe(AssetType::where('category_id', $this->jaringan->id)->firstWhere('name', 'Switch')->id)
        ->and($buat('manufacturer_id', 'tp-LINK'))->toBe($this->tplink->id)
        ->and($buat('manufacturer_id', 'Mikrotik'))->toBe(Manufacturer::firstWhere('name', 'Mikrotik')->id);
    expect(AssetType::count())->toBe(3)->and(Manufacturer::count())->toBe(3);
});

it('merapikan jenis lama lewat formulir tanpa mengetik nama', function () {
    ($this->petugas)();
    $lama = $this->d->catalogItem;

    Livewire::test(ManageCatalogItems::class)
        ->callAction(TestAction::make('edit')->table($lama), [
            'category_id' => $this->jaringan->id, 'type_id' => $this->ap->id, 'manufacturer_id' => $this->tplink->id, 'model' => 'EAP999',
        ])->assertHasNoFormErrors();

    expect($lama->fresh())->name->toBe('Access Point - EAP999 - TP-Link')->category_id->toBe($this->jaringan->id);
});

it('menolak pabrikan ganda dan memperingatkan kode model di formulir Pabrikan', function () {
    ($this->petugas)();

    Livewire::test(ManageManufacturers::class)->callAction('create', ['name' => 'tp-link'])->assertHasFormErrors(['name']);
    Livewire::test(ManageManufacturers::class)->mountAction('create')
        ->set('mountedActions.0.data.name', 'ACER ONE 14.Z1402')
        ->assertMountedActionModalSee('tampak memuat kode model');
    Livewire::test(ManageManufacturers::class)
        ->callAction(TestAction::make('edit')->table($this->tplink), ['name' => 'TP-LINK'])->assertHasNoFormErrors();

    expect(Manufacturer::count())->toBe(2)->and($this->a->catalogItem->fresh()->name)->toBe('Access Point - EAP110 - TP-LINK');
});

it('memuat data demo bertipe, dan mengubah jenis demo lama di tempat', function () {
    $baris = app(DemoAssetSource::class)->rows();
    foreach ($baris as $satu) {
        expect($satu['tipe'])->not->toBe('')->and(Manufacturer::looksLikeModel($satu['manufacturer']))->toBeFalse();
    }

    // Keadaan sebelum P23: satu jenis tanpa tipe, dengan batas jam.
    $lama = CatalogItem::factory()->create(['name' => 'Laptop ACER', 'borrow_cutoff_time' => '13:00']);
    foreach (['PIKAT-CMP-201', 'PIKAT-CMP-202', 'PIKAT-CMP-203', 'PIKAT-CMP-204'] as $nomor) {
        Asset::factory()->create(['inventory_number' => $nomor, 'catalog_item_id' => $lama->id]);
    }
    // Jenis ini juga dipakai unit di luar data demo, jadi tidak boleh diubah.
    $bersama = CatalogItem::factory()->create(['name' => 'Projector']);
    Asset::factory()->create(['inventory_number' => 'PIKAT-PER-201', 'catalog_item_id' => $bersama->id]);
    Asset::factory()->create(['inventory_number' => 'LUAR-1', 'catalog_item_id' => $bersama->id]);

    app(DemoAssetSource::class)->sync();

    expect($lama->fresh())->name->toBe('Laptop - ONE 14.Z1402-3563 - ACER')->cutoffLabel()->toBe('13.00')
        ->and($bersama->fresh()->name)->toBe('Projector')
        ->and(Asset::firstWhere('inventory_number', 'PIKAT-PER-201')->catalogItem->name)->toBe('Projector - MC-EX303E - Maxell')
        ->and(Asset::whereIn('inventory_number', array_column($baris, 'inventory_number'))->whereHas('catalogItem', fn ($jenis) => $jenis->whereNull('type_id'))->count())->toBe(0);

    $isi = fn (): array => array_map(fn (string $tabel) => DB::table($tabel)->orderBy('id')->pluck('id')->all(), ['catalog_items', 'asset_types', 'manufacturers', 'assets']);
    $sebelum = $isi();
    app(DemoAssetSource::class)->sync();
    expect($isi())->toBe($sebelum);
});

it('menjaga demo-reset tetap idempoten', function () {
    $this->seed();
    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    $isi = fn (): array => array_map(fn (string $tabel) => DB::table($tabel)->orderBy('id')->pluck('id')->all(), ['catalog_items', 'asset_types', 'manufacturers', 'assets']);
    $sebelum = $isi();
    $this->artisan('pikat:demo-reset --force')->assertSuccessful();

    expect($isi())->toBe($sebelum);
});

it('tidak menambah kueri seiring jumlah jenis dan aset', function () {
    ($this->petugas)();
    $hitung = function (string $halaman): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test($halaman)->set('tableRecordsPerPage', 50);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $hitung(ManageAssets::class);
    $hitung(ManageCatalogItems::class);
    $sebelum = [$hitung(ManageAssets::class), $hitung(ManageCatalogItems::class)];

    foreach (range(1, 12) as $nomor) {
        $tipe = AssetType::create(['category_id' => $this->jaringan->id, 'name' => "Tipe {$nomor}"]);
        $pabrikan = Manufacturer::create(['name' => "Merek {$nomor}"]);
        Asset::factory()->create([
            'catalog_item_id' => CatalogItem::create(['type_id' => $tipe->id, 'manufacturer_id' => $pabrikan->id, 'model' => "M{$nomor}"])->id,
            'location_id' => $this->a->location_id,
        ]);
    }

    expect([$hitung(ManageAssets::class), $hitung(ManageCatalogItems::class)])->toBe($sebelum);
});
