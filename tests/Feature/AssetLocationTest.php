<?php

use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Support\PohonLokasi;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->role(RoleName::Toolman)->create());
    Filament::setCurrentPanel('admin');

    $this->lokasi = fn (string $nama, ?Location $induk = null, bool $aktif = true): Location => Location::factory()
        ->create(['name' => $nama, 'parent_id' => $induk?->id, 'is_active' => $aktif]);
    $this->aset = fn (Location $lokasi, array $data = []): Asset => Asset::factory()->for($lokasi)->create($data);
    $this->layar = fn () => Livewire::test(ManageAssets::class);
    $this->jumlah = fn (): array => collect(($this->layar)()->instance()->getTabs())->map(fn ($tab) => (int) $tab->getBadge())->all();
});

it('mencakup aset lokasi anak dan cucu di tab lokasi induk', function () {
    $area = ($this->lokasi)('Area TKJ');
    $ruang = ($this->lokasi)('R. Toolman', $area);
    $rak = ($this->lokasi)('Rak 1', $ruang);
    $lain = ($this->lokasi)('Gudang');
    [$a, $b, $c, $d] = [($this->aset)($area), ($this->aset)($ruang), ($this->aset)($rak), ($this->aset)($lain)];

    ($this->layar)()->set('activeTab', "lokasi-{$area->id}")
        ->assertCanSeeTableRecords([$a, $b, $c])->assertCanNotSeeTableRecords([$d]);
    ($this->layar)()->set('activeTab', "lokasi-{$ruang->id}")
        ->assertCanSeeTableRecords([$b, $c])->assertCanNotSeeTableRecords([$a, $d]);
    ($this->layar)()->set('activeTab', 'semua')->assertCanSeeTableRecords([$a, $b, $c, $d]);

    expect(($this->jumlah)())->toBe([
        'semua' => 4, "lokasi-{$area->id}" => 3, "lokasi-{$ruang->id}" => 2, "lokasi-{$rak->id}" => 1, "lokasi-{$lain->id}" => 1,
    ]);
});

it('menyembunyikan tab lokasi arsip tetapi tetap menampilkan asetnya di Semua', function () {
    $area = ($this->lokasi)('Area TKJ');
    $arsip = ($this->lokasi)('Ruang lama', $area, false);
    $aset = ($this->aset)($arsip);

    expect(($this->jumlah)())->toBe(['semua' => 1, "lokasi-{$area->id}" => 1]);
    ($this->layar)()->assertSet('activeTab', 'semua')->assertCanSeeTableRecords([$aset])->assertSee('Area TKJ > Ruang lama');
});

it('menggabungkan tab dengan filter status', function () {
    $area = ($this->lokasi)('Area TKJ');
    $lain = ($this->lokasi)('Gudang');
    $siap = ($this->aset)($area);
    $rusak = ($this->aset)($area, ['operational_status' => OperationalStatus::Maintenance]);
    $luar = ($this->aset)($lain, ['operational_status' => OperationalStatus::Maintenance]);

    ($this->layar)()->set('activeTab', "lokasi-{$area->id}")
        ->filterTable('operational_status', OperationalStatus::Maintenance->value)
        ->assertCanSeeTableRecords([$rusak])->assertCanNotSeeTableRecords([$siap, $luar]);
});

it('mengingat tab terakhir dan kembali ke Semua bila lokasinya diarsipkan', function () {
    $area = ($this->lokasi)('Area TKJ');
    ($this->layar)()->set('activeTab', "lokasi-{$area->id}");
    ($this->layar)()->assertSet('activeTab', "lokasi-{$area->id}");

    $area->update(['is_active' => false]);
    ($this->layar)()->assertSet('activeTab', 'semua');

    ($this->layar)()->set('activeTab', 'lokasi-999999')->assertSet('activeTab', 'semua');
});

it('memperbarui jumlah tab setelah aset dipindah', function () {
    $area = ($this->lokasi)('Area TKJ');
    $lain = ($this->lokasi)('Gudang');
    $aset = ($this->aset)($area);

    ($this->layar)()->set('activeTab', "lokasi-{$area->id}")
        ->callAction(TestAction::make('edit')->table($aset), ['location_id' => $lain->id])
        ->assertHasNoFormErrors()
        ->assertCanNotSeeTableRecords([$aset]);

    expect(($this->jumlah)())->toBe(['semua' => 1, "lokasi-{$area->id}" => 0, "lokasi-{$lain->id}" => 1]);
});

it('tidak menambah kueri seiring jumlah lokasi', function () {
    $hitung = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/aset')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $area = ($this->lokasi)('Area TKJ');
    ($this->aset)($area);
    ($this->aset)(($this->lokasi)('R. Toolman', $area));
    $hitung();
    $sedikit = $hitung();

    foreach (range(1, 30) as $nomor) {
        ($this->aset)(($this->lokasi)("Ruang {$nomor}", $area));
    }

    expect($hitung())->toBe($sedikit);
});

it('menghitung jumlah dengan satu kueri agregat', function () {
    foreach (range(1, 10) as $nomor) {
        ($this->aset)(($this->lokasi)("Ruang {$nomor}"));
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $pohon = new PohonLokasi;
    foreach ($pohon->aktif() as $id) {
        $pohon->jumlah($id);
        $pohon->nama($id);
    }
    $pohon->jumlahSemua();
    DB::disableQueryLog();

    expect(DB::getQueryLog())->toHaveCount(2);
});

it('tidak macet bila induk lokasi melingkar', function () {
    $a = ($this->lokasi)('A');
    $b = ($this->lokasi)('B', $a);
    $a->update(['parent_id' => $b->id]);
    ($this->aset)($a);

    $pohon = new PohonLokasi;
    expect($pohon->jumlah($a->id))->toBe(1)->and($pohon->jumlah($b->id))->toBe(1)
        ->and($pohon->nama($a->id))->toBe('B > A');
});

it('mengelompokkan menurut lokasi dan kategori, bawaan tanpa kelompok', function () {
    $area = ($this->lokasi)('Area TKJ');
    $ruang = ($this->lokasi)('R. Toolman', $area);
    $komputer = CatalogItem::factory()->for(Category::factory()->create(['name' => 'Komputer']))->create();
    $jaringan = CatalogItem::factory()->for(Category::factory()->create(['name' => 'Jaringan']))->create();
    $a = ($this->aset)($ruang, ['catalog_item_id' => $komputer->id, 'inventory_number' => 'A-1']);
    $b = ($this->aset)($area, ['catalog_item_id' => $jaringan->id, 'inventory_number' => 'B-1']);

    ($this->layar)()->assertSet('tableGrouping', null)->assertCanSeeTableRecords([$a, $b], inOrder: true);

    ($this->layar)()->set('tableGrouping', 'location_id')
        ->assertCanSeeTableRecords([$b, $a], inOrder: true)->assertSee('Area TKJ > R. Toolman');
    ($this->layar)()->set('tableGrouping', 'location_id:desc')->assertCanSeeTableRecords([$a, $b], inOrder: true);

    ($this->layar)()->set('tableGrouping', 'catalogItem.category_id')
        ->assertCanSeeTableRecords([$b, $a], inOrder: true)->assertSee('Komputer')->assertSee('Jaringan');
});

it('tidak error saat dikelompokkan pada data kosong', function (string $kelompok) {
    ($this->layar)()->set('tableGrouping', $kelompok)->assertOk()->assertCountTableRecords(0)->assertSee('Tidak ada aset');
})->with(['location_id', 'location_id:desc', 'catalogItem.category_id', 'catalogItem.category_id:desc']);
