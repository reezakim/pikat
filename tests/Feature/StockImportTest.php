<?php

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

const JUDUL_STOK = 'nama,merek,spesifikasi,banyak,satuan,keterangan_kemasan,tahun,kategori,lokasi,source_reference';

beforeEach(function () {
    $this->kategori = Category::factory()->create(['name' => 'Kategori Tes']);
    $this->merek = Manufacturer::create(['name' => 'Merek Tes']);
    $induk = Location::factory()->create(['name' => 'Induk']);
    $this->lokasi = Location::factory()->create(['name' => 'Anak', 'parent_id' => $induk->id]);

    /** @return array{kode: int, keluaran: string} */
    $this->impor = function (array $baris, bool $dryRun = false, array $opsi = ['--izinkan-non-produksi' => true]): array {
        $masukan = new ArrayInput(['berkas' => '-', ...($dryRun ? ['--dry-run' => true] : []), ...$opsi]);
        $aliran = fopen('php://memory', 'r+b');
        fwrite($aliran, implode("\n", [JUDUL_STOK, ...$baris])."\n");
        rewind($aliran);
        $masukan->setStream($aliran);
        $keluaran = new BufferedOutput;
        $kode = app(Kernel::class)->all()['pikat:impor-stok']->run($masukan, $keluaran);

        return ['kode' => $kode, 'keluaran' => $keluaran->fetch()];
    };
    $this->kosong = fn () => expect(StockBalance::count())->toBe(0)->and(StockMovement::count())->toBe(0)
        ->and(CatalogItem::count())->toBe(0)->and(AuditLog::count())->toBe(0);
});

it('membuat jenis habis pakai, saldo, dan satu stok awal', function () {
    $hasil = ($this->impor)(['Barang A,Merek Tes,Cat 6,12,bungkus,"@50 pcs  (isi 2)",2024,Kategori Tes,Induk > Anak,REF-1']);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('Baris 2: baru')->toContain('1 stok awal dicatat, 1 jenis katalog dibuat');

    $item = CatalogItem::sole();
    expect($item)->name->toBe('Barang A')->is_consumable->toBeTrue()->is_returnable->toBeFalse()->specification->toBe('Cat 6')
        ->manufacturer_id->toBe($this->merek->id)->category_id->toBe($this->kategori->id)
        ->and($item->tracking_mode->value)->toBe('quantity')
        // Keterangan kemasan apa adanya, termasuk spasi gandanya.
        ->and(StockBalance::sole())->quantity->toBe(12)->unit->toBe('bungkus')->unit_note->toBe('@50 pcs  (isi 2)')->location_id->toBe($this->lokasi->id)
        ->and(StockMovement::sole())->quantity->toBe(12)->source_reference->toBe('REF-1')->acquired_period->toBe('2024')->created_by->toBeNull()
        ->and(StockMovement::sole()->type->value)->toBe('initial');
});

it('membiarkan isian opsional kosong dan menerima banyak 0', function () {
    expect(($this->impor)(['Barang A,,,0,roll,,,Kategori Tes,,REF-1'])['kode'])->toBe(0);

    expect(CatalogItem::sole())->manufacturer_id->toBeNull()->specification->toBeNull()
        ->and(StockBalance::sole())->quantity->toBe(0)->unit_note->toBeNull()->location_id->toBeNull()
        ->and(StockMovement::count())->toBe(1);
});

it('tidak menulis apa pun saat dry-run', function () {
    $hasil = ($this->impor)(['Barang A,,,5,roll,,,Kategori Tes,,REF-1'], dryRun: true);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('1 baru')->toContain('Tidak ada yang ditulis');
    ($this->kosong)();
});

it('membatalkan semuanya bila satu baris galat', function (string $baris, string $alasan) {
    foreach ([true, false] as $dryRun) {
        $hasil = ($this->impor)(['Barang A,,,5,roll,,,Kategori Tes,,REF-1', $baris], $dryRun);
        expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('Baris 3: GALAT')->toContain($alasan);
    }
    ($this->kosong)();
})->with([
    'nama kosong' => [',,,5,roll,,,Kategori Tes,,REF-2', 'nama kosong'],
    'satuan kosong' => ['Barang B,,,5,,,,Kategori Tes,,REF-2', 'satuan kosong'],
    'kategori kosong' => ['Barang B,,,5,roll,,,,,REF-2', 'kategori kosong'],
    'rujukan kosong' => ['Barang B,,,5,roll,,,Kategori Tes,,', 'source_reference kosong'],
    'banyak negatif' => ['Barang B,,,-5,roll,,,Kategori Tes,,REF-2', 'bilangan bulat'],
    'banyak pecahan' => ['Barang B,,,1.5,roll,,,Kategori Tes,,REF-2', 'bilangan bulat'],
    'banyak pecahan koma' => ['Barang B,,,"1,5",roll,,,Kategori Tes,,REF-2', 'bilangan bulat'],
    'banyak bersatuan' => ['Barang B,,,5 roll,roll,,,Kategori Tes,,REF-2', 'bilangan bulat'],
    'banyak kosong' => ['Barang B,,,,roll,,,Kategori Tes,,REF-2', 'banyak kosong'],
    'banyak terlalu besar' => ['Barang B,,,99999999999999999999,roll,,,Kategori Tes,,REF-2', 'terlalu besar'],
    'rujukan ganda' => ['Barang B,,,5,roll,,,Kategori Tes,,REF-1', 'source_reference ganda'],
    'kategori tidak ada' => ['Barang B,,,5,roll,,,Kategori Lain,,REF-2', 'belum ada di data master'],
    'merek tidak ada' => ['Barang B,Merek Lain,,5,roll,,,Kategori Tes,,REF-2', 'belum ada di data master'],
    'lokasi tanpa induk' => ['Barang B,,,5,roll,,,Kategori Tes,Anak,REF-2', 'belum ada di data master'],
    'satuan berbeda' => ['Barang A,,,5,pcs,,,Kategori Tes,,REF-2', 'satuan berbeda'],
    'kemasan berbeda' => ['Barang A,,,5,roll,@10,,Kategori Tes,,REF-2', 'keterangan_kemasan berbeda'],
]);

it('tidak mengenakan stok awal dua kali', function () {
    $baris = ['Barang A,,,5,roll,,,Kategori Tes,,REF-1', 'Barang A,,,3,roll,,,Kategori Tes,,REF-2'];
    expect(($this->impor)($baris)['kode'])->toBe(0);
    expect(CatalogItem::count())->toBe(1)->and(StockBalance::sole()->quantity)->toBe(8)->and(StockMovement::count())->toBe(2);

    $hasil = ($this->impor)($baris);
    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('0 baru, 2 sudah ada');

    // Jumlah yang diubah di berkas juga tidak dikenakan, hanya dilaporkan.
    $ubah = ($this->impor)(['Barang A,,,50,roll,,,Kategori Tes,,REF-1', 'Barang A,,,2,roll,,,Kategori Tes,,REF-3']);
    expect($ubah['keluaran'])->toContain('tercatat 5, di berkas 50')
        ->and(StockBalance::sole()->quantity)->toBe(10)
        ->and(AuditLog::where('action', 'stock.imported')->count())->toBe(2);
});

it('menolak jenis yang sudah menjadi barang pinjaman', function () {
    $item = CatalogItem::factory()->for($this->kategori)->create(['name' => 'Barang A']);
    Asset::factory()->for($item, 'catalogItem')->create();

    $hasil = ($this->impor)(['Barang A,,,5,roll,,,Kategori Tes,,REF-1']);
    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('barang pinjaman')->and(StockMovement::count())->toBe(0);
});

it('mencatat audit tanpa isi CSV', function () {
    ($this->impor)(['Barang Rahasia,,,5,roll,,,Kategori Tes,,REF-RAHASIA']);

    $audit = AuditLog::sole();
    expect($audit->action)->toBe('stock.imported')
        ->and(array_keys($audit->after_data))->toEqualCanonicalizing(['actor', 'created', 'items', 'skipped'])
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('Barang Rahasia')->not->toContain('REF-RAHASIA');
});

it('menolak di luar produksi kecuali diizinkan', function () {
    $baris = ['Barang A,,,5,roll,,,Kategori Tes,,REF-1'];
    foreach ([true, false] as $dryRun) {
        $hasil = ($this->impor)($baris, $dryRun, []);
        expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('--izinkan-non-produksi');
    }
    ($this->kosong)();

    $this->app['env'] = 'production';
    expect(($this->impor)($baris, false, [])['kode'])->toBe(0);
});

it('menolak kolom yang hilang atau tidak dikenal', function (string $csv, string $alasan) {
    $berkas = tempnam(sys_get_temp_dir(), 'stok');
    file_put_contents($berkas, $csv);
    $this->artisan('pikat:impor-stok', ['berkas' => $berkas, '--izinkan-non-produksi' => true])->expectsOutputToContain($alasan)->assertFailed();
    unlink($berkas);
})->with([
    ["nama,banyak\nA,1\n", 'Kolom wajib tidak ada'],
    [JUDUL_STOK.",catatan\nA,,,1,roll,,,K,,R,x\n", 'Kolom tidak dikenal: catatan'],
]);
