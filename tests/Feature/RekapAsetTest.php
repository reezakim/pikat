<?php

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Support\Rekap\RekapAset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Aturan hitung rekap KIR dan KIA, tanpa membuka berkas Excel. */
beforeEach(function () {
    $this->ruang = Location::factory()->create(['name' => 'R.Toolman']);

    $this->jenis = function (string $kategori, string $tipe, ?string $spesifikasi = null, ?string $pabrikan = null, ?string $model = null): CatalogItem {
        $induk = Category::query()->firstOrCreate(['name' => $kategori]);

        return CatalogItem::query()->create([
            'category_id' => $induk->id, 'type_id' => AssetType::resolve($induk->id, $tipe)->id, 'specification' => $spesifikasi,
            'manufacturer_id' => $pabrikan === null ? null : Manufacturer::resolve($pabrikan)->id, 'model' => $model,
        ]);
    };
    $this->aset = fn (CatalogItem $jenis, int $jumlah = 1, array $data = []) => Asset::factory()->count($jumlah)
        ->for($jenis)->create(['location_id' => $this->ruang->id, ...$data]);
    $this->susun = fn (?int $lokasi = null): array => app(RekapAset::class)->susun($lokasi, now());
    $this->kir = fn (): array => ($this->susun)()['ruangan'][0]['kir'];
    $this->kia = fn (): array => ($this->susun)()['ruangan'][0]['kia'];
});

it('menghitung total KIR, KIA, dan kondisi sama dengan jumlah aset aktif', function () {
    $lain = Location::factory()->create(['name' => 'R.Guru']);
    $pc = ($this->jenis)('Komputer', 'PC Desktop', 'RAM 8 GB', 'Rakitan', 'H410M');
    $meja = ($this->jenis)('Furniture', 'Meja', 'Siswa; Kayu');
    ($this->aset)($pc, 5);
    ($this->aset)($pc, 2, ['condition_status' => ConditionStatus::Fair]);
    ($this->aset)($pc, 3, ['condition_status' => ConditionStatus::Damaged, 'location_id' => $lain->id]);
    ($this->aset)($meja, 4, ['condition_status' => ConditionStatus::Unknown]);

    $ruangan = ($this->susun)()['ruangan'];

    expect(array_column($ruangan, 'ruangan'))->toBe(['RUANG GURU', 'RUANG TOOLMAN']);

    foreach ($ruangan as $satu) {
        $aktif = Asset::query()->where('is_active', true)->where('location_id', $satu['lokasi_id'])->count();
        $kia = collect($satu['kia'])->flatMap(fn (array $kelompok): array => $kelompok['baris']);

        expect($satu['total']['jumlah'])->toBe($aktif)
            ->and(array_sum(array_column($satu['kir'], 'jumlah')))->toBe($aktif)
            ->and($kia->sum('jumlah'))->toBe($aktif);

        foreach ([$satu['total'], ...$satu['kir'], ...$kia] as $baris) {
            expect($baris['baik'] + $baris['kurang_baik'] + $baris['rusak'] + $baris['belum_diperiksa'])->toBe($baris['jumlah']);
        }
    }
});

it('menghitung semua aset aktif apa pun status operasionalnya, tanpa arsip dan barang habis pakai', function () {
    $tang = ($this->jenis)('Alat Tangan', 'Tang');
    ($this->aset)($tang, 1, ['operational_status' => OperationalStatus::Borrowed]);
    ($this->aset)($tang, 1, ['operational_status' => OperationalStatus::Unusable, 'condition_status' => ConditionStatus::Damaged]);
    ($this->aset)($tang)->first()->forceFill(['needs_verification' => true])->save();
    ($this->aset)($tang, 4, ['is_active' => false]);
    $kabel = CatalogItem::factory()->create(['is_consumable' => true, 'is_returnable' => false]);
    ($this->aset)($kabel, 2);

    expect(($this->susun)()['ruangan'][0]['total'])->toBe(['jumlah' => 3, 'baik' => 2, 'kurang_baik' => 0, 'rusak' => 1, 'belum_diperiksa' => 0]);
});

it('tidak menghitung aset lokasi anak di lokasi induknya', function () {
    $area = Location::factory()->create(['name' => 'Area TKJ']);
    $this->ruang->update(['parent_id' => $area->id]);
    $rak = Location::factory()->create(['name' => 'Rak 1', 'parent_id' => $this->ruang->id]);
    $tang = ($this->jenis)('Alat Tangan', 'Tang');
    ($this->aset)($tang, 2);
    ($this->aset)($tang, 3, ['location_id' => $rak->id]);

    $total = fn (?int $lokasi): array => collect(($this->susun)($lokasi)['ruangan'])->pluck('total.jumlah', 'lokasi_id')->all();

    expect($total(null))->toBe([$rak->id => 3, $this->ruang->id => 2])
        ->and($total($this->ruang->id))->toBe([$this->ruang->id => 2])
        ->and(array_keys(app(RekapAset::class)->lokasiBeraset()))->toEqualCanonicalizing([$this->ruang->id, $rak->id])
        ->and(fn () => $total($area->id))->toThrow(WorkflowException::class)
        ->and(fn () => $total(999999))->toThrow(WorkflowException::class);
});

it('tetap merekap lokasi yang diarsipkan selama masih berisi aset aktif', function () {
    $this->ruang->update(['is_active' => false]);
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));

    expect(($this->susun)()['ruangan'])->toHaveCount(1);
});

it('menulis PC yang hanya beda RAM satu baris di KIR dan dua baris di KIA', function () {
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', 'RAM 8 GB', 'Rakitan', 'H410M'), 2, ['serial_number' => 'SN-1']);
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', 'RAM 16 GB', 'Rakitan', 'H410M'), 1, ['serial_number' => 'SN-2']);

    $kir = ($this->kir)();
    $kia = ($this->kia)();

    expect($kir)->toHaveCount(1)
        ->and($kir[0])->toMatchArray(['no' => 1, 'nama' => 'PC Desktop', 'merk' => 'Rakitan H410M', 'ukuran' => '', 'bahan' => '', 'jumlah' => 3, 'serial' => ''])
        ->and($kia)->toHaveCount(1)
        ->and(array_column($kia[0]['baris'], 'spesifikasi'))->toBe(['RAM 8 GB', 'RAM 16 GB'])
        // Nomor seri hanya untuk baris berisi satu unit.
        ->and(array_column($kia[0]['baris'], 'serial'))->toBe(['', 'SN-2']);
});

it('memecah spesifikasi Perabot dan Media Pembelajaran saja', function (string $kategori, string $tipe, ?string $spesifikasi, array $harapan) {
    ($this->aset)(($this->jenis)($kategori, $tipe, $spesifikasi));

    $baris = ($this->kia)()[0]['baris'][0];

    expect([$baris['nama'], $baris['bahan'], $baris['ukuran'], $baris['spesifikasi']])->toBe($harapan);
})->with([
    'nama, bahan, ukuran' => ['Furniture', 'Meja', 'Siswa; Kayu; 200 x 65 x 65 cm', ['Meja Siswa', 'Kayu', '200 x 65 x 65 cm', 'Kayu; 200 x 65 x 65 cm']],
    'bahan campuran' => ['Furniture', 'Kursi', 'Siswa; Kayu dan besi', ['Kursi Siswa', 'Kayu dan besi', '', 'Kayu dan besi']],
    'satuan meter' => ['Furniture', 'Rak', 'Barang; Besi; 6 x 2 meter', ['Rak Barang', 'Besi', '6 x 2 meter', 'Besi; 6 x 2 meter']],
    'angka tanpa satuan panjang' => ['Furniture', 'Loker', 'Filing kabinet 12 pintu; 114 x 50 x 180 cm', ['Loker Filing kabinet 12 pintu', '', '114 x 50 x 180 cm', '114 x 50 x 180 cm']],
    'media' => ['Media Pembelajaran', 'Papan Tulis', 'Whiteboard; 120 x 240 cm', ['Papan Tulis Whiteboard', '', '120 x 240 cm', '120 x 240 cm']],
    'tanpa spesifikasi' => ['Media Pembelajaran', 'TV', null, ['TV', '', '', '']],
    'alat dibiarkan utuh' => ['Elektronik Belajar', 'Speaker', 'Aktif portable; 12 inci', ['Speaker', '', '', 'Aktif portable; 12 inci']],
]);

it('memakai nama jenis bila tipenya kosong', function () {
    ($this->aset)(CatalogItem::factory()->create(['name' => 'Barang lama', 'manufacturer_id' => Manufacturer::resolve('Contoh')->id]));

    expect(($this->kir)()[0])->toMatchArray(['kelompok' => 'Alat', 'nama' => 'Barang lama', 'merk' => 'Contoh']);
});

it('mengambil tahun dari periode, lalu dari tanggal perolehan', function (?string $periode, ?string $tanggal, ?int $tahun) {
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'), 1, ['acquired_period' => $periode, 'acquired_at' => $tanggal]);

    expect(($this->kir)()[0]['tahun'])->toBe($tahun);
})->with([
    ['Sep 2026', '2020-01-01', 2026],
    ['2024', null, 2024],
    [null, '2023-05-01', 2023],
    [null, null, null],
]);

it('mengurutkan kelompok, kategori, nama, merk, lalu urutan aset, dan melewati kelompok kosong', function () {
    ($this->aset)(($this->jenis)('Media Pembelajaran', 'TV'));
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', null, 'zeta'));
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', null, 'Beta'), 1, ['acquired_period' => '2018']);
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', 'lain', 'Beta'), 1, ['acquired_period' => '2017']);
    ($this->aset)(($this->jenis)('CCTV', 'Kamera'));
    ($this->aset)(($this->jenis)('Komputer', 'PC Desktop', null, null, 'HT-315'));

    expect(collect(($this->kir)())->map(fn (array $baris): string => "{$baris['no']} {$baris['nama']} {$baris['merk']} {$baris['tahun']}")->all())
        ->toBe(['1 Kamera  ', '2 PC Desktop HT-315 ', '3 PC Desktop Beta 2018', '4 PC Desktop Beta 2017', '5 PC Desktop zeta ', '6 TV  '])
        ->and(collect(($this->kia)())->map(fn (array $kelompok): array => [$kelompok['no'], $kelompok['nama'], array_column($kelompok['baris'], 'no')])->all())
        ->toBe([['1', 'Alat', ['1.1', '1.2', '1.3', '1.4', '1.5']], ['2', 'Media Pembelajaran', ['2.1']]]);
});

it('memakai data rekap lokasi bila diisi', function () {
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));
    $kepala = fn (): array => array_intersect_key(($this->susun)()['ruangan'][0], array_flip(['ruangan', 'area', 'luas_area']));

    expect($kepala())->toBe(['ruangan' => 'RUANG TOOLMAN', 'area' => 'RUANG TOOLMAN', 'luas_area' => '']);

    $this->ruang->update(['nama_resmi' => 'Ruang Toolman / Bengkel']);
    expect($kepala())->toBe(['ruangan' => 'RUANG TOOLMAN / BENGKEL', 'area' => 'RUANG TOOLMAN / BENGKEL', 'luas_area' => '']);

    $this->ruang->update(['nama_area' => 'Ruang alat', 'luas_area' => '8 x 9 meter']);
    expect($kepala())->toBe(['ruangan' => 'RUANG TOOLMAN / BENGKEL', 'area' => 'RUANG ALAT', 'luas_area' => '8 x 9 meter']);
});

it('membuat nama sheet yang aman, unik, dan tidak lebih dari 31 karakter', function () {
    $tang = ($this->jenis)('Alat Tangan', 'Tang');
    foreach (['R. Lab & Server', 'R.LAB / SERVER', '???', str_repeat('Laboratorium ', 5), str_repeat('Laboratorium ', 5).'B'] as $nama) {
        ($this->aset)($tang, 1, ['location_id' => Location::factory()->create(['name' => $nama])->id]);
    }

    $sheet = array_column(($this->susun)()['ruangan'], 'sheet');

    expect($sheet)->toHaveCount(5)->toContain('Lab_Server', 'LAB_SERVER_2')
        ->and(array_unique(array_map(strtolower(...), $sheet)))->toHaveCount(5);
    foreach ($sheet as $nama) {
        expect("KIR_{$nama}")->toMatch('/^[A-Za-z0-9_]{5,31}$/');
    }
});

it('menghitung tahun pelajaran dan nama berkas dalam WIB', function () {
    $tahun = fn (string $waktu): string => RekapAset::tahunPelajaran(CarbonImmutable::parse($waktu, 'Asia/Jakarta')->utc());

    expect($tahun('2026-06-30 23:59'))->toBe('2025/2026')
        ->and($tahun('2026-07-01 00:00'))->toBe('2026/2027')
        ->and($tahun('2026-12-31 23:59'))->toBe('2026/2027')
        ->and($tahun('2027-01-01 00:00'))->toBe('2026/2027')
        ->and($tahun('2027-06-30 12:00'))->toBe('2026/2027');

    $dini = CarbonImmutable::parse('2026-12-26 01:00', 'Asia/Jakarta')->utc();
    expect(app(RekapAset::class)->namaBerkas(null, $dini))->toBe('rekap-kir-kia-semua-20261226.xlsx')
        ->and(app(RekapAset::class)->namaBerkas($this->ruang->id, $dini))->toBe('rekap-kir-kia-toolman-20261226.xlsx');
});

it('memakai jumlah kueri yang tetap walau aset dan lokasi bertambah', function () {
    $kueri = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->susun)();

        return count(DB::getQueryLog());
    };
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));
    $sedikit = $kueri();

    foreach (range(1, 5) as $i) {
        ($this->aset)(($this->jenis)("Kategori {$i}", "Tipe {$i}", null, "Merek {$i}"), 10, ['location_id' => Location::factory()->create()->id]);
    }

    expect($kueri())->toBe($sedikit)->toBeLessThanOrEqual(3);
});
