<?php

use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Manufacturer;
use App\Support\Ringkas;

/** P41-B: nama jenis dan nomor inventaris yang diringkas untuk layar harian. */
beforeEach(function () {
    $this->jenis = function (string $tipe, ?string $model, ?string $pabrikan, ?string $spesifikasi = null): CatalogItem {
        $kategori = $this->kategori ??= CatalogItem::factory()->create()->category_id;

        return CatalogItem::create([
            'type_id' => AssetType::resolve($kategori, $tipe)->id,
            'manufacturer_id' => $pabrikan === null ? null : Manufacturer::firstOrCreate(['name' => $pabrikan])->id,
            'model' => $model,
            'specification' => $spesifikasi,
        ])->fresh();
    };
});

it('tidak menyebut model dan pabrikan yang kosong', function (?string $model, ?string $pabrikan, string $nama) {
    $jenis = ($this->jenis)('Switch', $model, $pabrikan);

    expect(Ringkas::nama($jenis))->toBe($nama)
        // Nama di database tetap lengkap.
        ->and($jenis->name)->toBe('Switch - '.($model ?? 'Tanpa model').' - '.($pabrikan ?? 'Tanpa pabrikan'));
})->with([
    'lengkap' => ['DGS-1100-08', 'D-Link', 'Switch DGS-1100-08 D-Link'],
    'tanpa model' => [null, 'D-Link', 'Switch D-Link'],
    'tanpa pabrikan' => ['DGS-1100-08', null, 'Switch DGS-1100-08'],
    'tanpa keduanya' => [null, null, 'Switch'],
    'model memuat pemisah' => ['DGS - 1100', 'D-Link', 'Switch DGS - 1100 D-Link'],
]);

it('membiarkan nama jenis tanpa tipe', function () {
    $jenis = CatalogItem::factory()->create(['name' => 'Tang - Tanpa model - Lama']);

    expect(Ringkas::nama($jenis))->toBe('Tang - Tanpa model - Lama');
});

it('memberi pembeda spesifikasi hanya pada nama yang kembar di satu daftar', function () {
    $a = ($this->jenis)('PC', null, null, 'Core i3');
    $b = ($this->jenis)('PC', null, null, 'Core i5');
    $c = ($this->jenis)('Router', 'hAP', 'Mikrotik', 'AC');

    expect(Ringkas::daftarNama([$a, $b, $c, $a]))->toBe([$a->id => 'PC (Core i3)', $b->id => 'PC (Core i5)', $c->id => 'Router hAP Mikrotik'])
        ->and(Ringkas::daftarNama([$a, $c, $a]))->toBe([$a->id => 'PC', $c->id => 'Router hAP Mikrotik']);
});

it('meringkas nomor inventaris', function (array $nomor, string $hasil) {
    expect(Ringkas::nomor($nomor))->toBe($hasil);
})->with([
    'kosong' => [[], ''],
    'satu' => [['PIKAT-PERA-063'], 'PIKAT-PERA-063'],
    'berurutan, urutan acak' => [['PIKAT-PERA-065', 'PIKAT-PERA-063', 'PIKAT-PERA-064'], 'PIKAT-PERA-063–065'],
    'melompat' => [['PIKAT-PERA-063', 'PIKAT-PERA-064', 'PIKAT-PERA-065', 'PIKAT-PERA-070'], 'PIKAT-PERA-063–065, 070'],
    'beda awalan' => [['PIKAT-PERA-001', 'PIKAT-PERA-002', 'PIKAT-ALAT-003'], 'PIKAT-ALAT-003, PIKAT-PERA-001–002'],
    'beda panjang angka' => [['A-9', 'A-10', 'A-11'], 'A-9, A-10–11'],
    'bentuk tak dikenal' => [['PIKAT-PERA-001', 'LAMA/12B', 'PIKAT-PERA-002'], 'LAMA/12B, PIKAT-PERA-001–002'],
    'kembar dan kosong' => [['PIKAT-PERA-001', null, 'PIKAT-PERA-001'], 'PIKAT-PERA-001'],
]);
