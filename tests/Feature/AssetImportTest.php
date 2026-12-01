<?php

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

const JUDUL_ASET = [
    'inventory_number', 'category', 'tipe', 'manufacturer', 'model', 'specification', 'year_acquired', 'location', 'serial_number',
    'condition_status', 'operational_status', 'source_reference', 'notes', 'perlu_verifikasi', 'unit_ke',
];

/** CSV data palsu. Tiap baris hanya menyebut isian yang berbeda dari contoh. */
function csvAset(array $baris, string $pemisah = ','): string
{
    $contoh = array_combine(JUDUL_ASET, [
        '', 'Kategori Palsu', 'Barang Palsu', '', 'Model Palsu', 'Spesifikasi A', '2024', 'Induk Palsu > Ruang Palsu', '',
        'good', 'ready', 'REF-1', 'Kondisi belum diverifikasi fisik.', 'tidak', '1',
    ]);
    $aliran = fopen('php://memory', 'r+b');
    fputcsv($aliran, JUDUL_ASET, $pemisah, '"', '');
    foreach ($baris as $ubah) {
        fputcsv($aliran, array_values([...$contoh, ...$ubah]), $pemisah, '"', '');
    }
    rewind($aliran);

    return stream_get_contents($aliran);
}

beforeEach(function () {
    /** @return array{kode: int, keluaran: string} */
    $this->jalankan = function (string $csv, array $opsi = []): array {
        $masukan = new ArrayInput(['berkas' => '-', '--izinkan-non-produksi' => true, ...$opsi]);
        $aliran = fopen('php://memory', 'r+b');
        fwrite($aliran, $csv);
        rewind($aliran);
        $masukan->setStream($aliran);
        $keluaran = new BufferedOutput;
        $kode = app(Kernel::class)->all()['pikat:impor-aset']->run($masukan, $keluaran);

        return ['kode' => $kode, 'keluaran' => $keluaran->fetch()];
    };
    $this->impor = fn (array $baris, array $opsi = []): array => ($this->jalankan)(csvAset($baris), ['--buat-kategori' => true, '--buat-tipe' => true, ...$opsi]);
    $this->kosong = fn () => expect([Asset::count(), CatalogItem::count(), Category::count(), Location::count(), Manufacturer::count(), AuditLog::count()])
        ->toBe([0, 0, 0, 0, 0, 0]);
});

it('membuat aset, katalog, dan master dengan isi apa adanya', function () {
    $hasil = ($this->impor)([
        ['inventory_number' => 'LAMA-7', 'manufacturer' => 'Merek Palsu', 'source_reference' => 'R. 1,  No. 2', 'notes' => ' DATA  UJI ', 'perlu_verifikasi' => 'ya'],
        ['manufacturer' => 'Merek Palsu', 'unit_ke' => '2', 'condition_status' => 'damaged', 'operational_status' => 'unusable', 'notes' => ''],
        ['tipe' => 'Barang Lain', 'unit_ke' => '3', 'operational_status' => 'permanent_placement'],
    ]);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('3 aset dibuat, 2 jenis katalog dibuat');

    $a = Asset::firstWhere('inventory_number', 'LAMA-7');
    expect($a)->source_reference->toBe('R. 1,  No. 2')->notes->toBe(' DATA  UJI ')->needs_verification->toBeTrue()->serial_number->toBeNull()
        ->acquired_period->toBe('2024')->operational_status->toBe(OperationalStatus::Ready)
        ->and($a->catalogItem->manufacturer->name)->toBe('Merek Palsu')
        ->and($a->location->parent->name)->toBe('Induk Palsu');

    $lain = Asset::where('inventory_number', '!=', 'LAMA-7')->orderBy('id')->get();
    expect($lain->pluck('inventory_number')->all())->toBe(['PIKAT-KAT-001', 'PIKAT-KAT-002'])
        ->and($lain[0]->condition_status)->toBe(ConditionStatus::Damaged)->and($lain[0]->notes)->toBeNull()
        ->and($lain[0]->allocationBlockReason())->not->toBeNull()
        ->and($lain[1]->operational_status)->toBe(OperationalStatus::PermanentPlacement)
        ->and(Asset::query()->allocatable()->count())->toBe(0)
        ->and(Category::sole()->code)->toBe('KAT');
});

it('tidak menulis apa pun saat dry-run dan melaporkan yang akan dibuat', function () {
    $hasil = ($this->impor)([['manufacturer' => 'Merek Palsu']], ['--dry-run' => true]);

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['keluaran'])->toContain('Baris 2: baru | PIKAT-KAT-001')->toContain('Kode kategori Kategori Palsu: KAT (kategori akan dibuat)')
        ->toContain('Lokasi akan dibuat: Induk Palsu > Ruang Palsu')->toContain('Merek akan dibuat: Merek Palsu')->toContain('Tidak ada yang ditulis');
    ($this->kosong)();
});

it('hanya membuat master bila diberi --buat-kategori', function () {
    $tanpa = ($this->jalankan)(csvAset([[]]));
    expect($tanpa['kode'])->toBe(1)->and($tanpa['keluaran'])->toContain('--buat-kategori');
    ($this->kosong)();

    ($this->impor)([[]]);
    // Master sudah ada, jadi opsinya tidak diperlukan lagi.
    expect(($this->jalankan)(csvAset([['unit_ke' => '2']]))['kode'])->toBe(0)->and(Asset::count())->toBe(2)->and(Category::count())->toBe(1);
});

it('menerima kategori Lainnya sebagai kategori biasa', function () {
    expect(($this->impor)([['category' => 'Lainnya']])['kode'])->toBe(0);
    expect(Category::sole()->name)->toBe('Lainnya')->and(Asset::sole()->inventory_number)->toBe('PIKAT-LAI-001');
});

it('membatalkan semuanya bila satu baris salah', function (array $ubah, string $alasan) {
    foreach ([['--dry-run' => true], []] as $opsi) {
        $hasil = ($this->impor)([['inventory_number' => 'A-1'], ['unit_ke' => '2', ...$ubah]], $opsi);
        expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('Baris 3: GALAT')->toContain($alasan);
    }
    ($this->kosong)();
})->with([
    'tipe kosong' => [['tipe' => ' '], 'tipe kosong'],
    'kategori kosong' => [['category' => ''], 'kategori kosong'],
    'lokasi kosong' => [['location' => ''], 'lokasi kosong'],
    'lokasi menggantung' => [['location' => 'Induk > '], 'lokasi tidak lengkap'],
    'rujukan kosong' => [['source_reference' => ''], 'source_reference kosong'],
    'kondisi tidak dikenal' => [['condition_status' => 'unknown'], 'kondisi "unknown" tidak dikenal'],
    'status tidak dikenal' => [['operational_status' => 'borrowed'], 'operational_status "borrowed" tidak dikenal'],
    'damaged dan ready' => [['condition_status' => 'damaged'], 'damaged tidak boleh berstatus ready'],
    'damaged dan ready, perlu verifikasi' => [['condition_status' => 'damaged', 'perlu_verifikasi' => 'ya'], 'damaged tidak boleh berstatus ready'],
    'perlu_verifikasi salah' => [['perlu_verifikasi' => 'mungkin'], 'harus ya atau tidak'],
    'perlu_verifikasi kosong' => [['perlu_verifikasi' => ''], 'harus ya atau tidak'],
    'unit_ke kosong' => [['unit_ke' => ''], 'unit_ke kosong'],
    'unit_ke nol' => [['unit_ke' => '0'], 'unit_ke harus bilangan bulat'],
    'unit_ke pecahan' => [['unit_ke' => '1.5'], 'unit_ke harus bilangan bulat'],
    'serial terisi' => [['serial_number' => 'A-1'], 'serial_number harus kosong'],
    'nomor ganda di berkas' => [['inventory_number' => 'A-1'], 'nomor inventaris ganda'],
    'unit ganda di berkas' => [['unit_ke' => '1'], 'unit_ke ganda'],
]);

it('menolak nomor inventaris yang sudah dipakai di database', function () {
    Asset::factory()->create(['inventory_number' => 'A-1']);
    $hasil = ($this->impor)([['inventory_number' => 'A-1']]);

    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('sudah dipakai aset lain')->and(Asset::count())->toBe(1);
});

it('tidak menggandakan dan tidak menimpa bila dijalankan dua kali', function () {
    $baris = [[], ['unit_ke' => '2'], ['inventory_number' => 'A-1', 'unit_ke' => '3']];
    ($this->impor)($baris);
    Asset::firstWhere('inventory_number', 'A-1')->update(['notes' => 'diubah petugas', 'condition_status' => 'fair']);
    $sebelum = DB::table('assets')->orderBy('id')->get();

    $hasil = ($this->impor)([...$baris, ['unit_ke' => '4']]);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('1 baru, 3 sudah ada')
        ->and(DB::table('assets')->orderBy('id')->limit(3)->get())->toEqual($sebelum)
        ->and(Asset::latest('id')->first()->inventory_number)->toBe('PIKAT-KAT-003')
        ->and(CatalogItem::count())->toBe(1);

    expect(($this->impor)([...$baris, ['unit_ke' => '4']])['keluaran'])->toContain('0 baru, 4 sudah ada')
        ->and(AuditLog::where('action', 'asset.imported')->count())->toBe(2);
});

it('melanjutkan nomor tertinggi dan kode yang sudah dipakai kategori itu', function () {
    $kategori = Category::factory()->create(['name' => 'Komputer']);
    $item = CatalogItem::factory()->for($kategori)->create();
    Asset::factory()->for($item, 'catalogItem')->create(['inventory_number' => 'PIKAT-CMP-204']);
    Asset::factory()->for($item, 'catalogItem')->create(['inventory_number' => 'PIKAT-CMP-099']);

    ($this->impor)([
        ['category' => 'Komputer', 'inventory_number' => 'PIKAT-CMP-210'],
        ['category' => 'Komputer', 'unit_ke' => '2'],
        // Awalan yang sama tidak memakai kode kategori lain.
        ['category' => 'CMP', 'tipe' => 'Lain', 'unit_ke' => '3'],
        ['category' => 'Komputer Meja', 'tipe' => 'Meja', 'unit_ke' => '4'],
    ]);

    expect(Asset::whereNotNull('source_unit')->orderBy('source_unit')->pluck('inventory_number')->all())
        ->toBe(['PIKAT-CMP-210', 'PIKAT-CMP-211', 'PIKAT-CMP2-001', 'PIKAT-KOM-001'])
        ->and($kategori->fresh()->code)->toBe('CMP');
});

it('memakai kode dari menu Kategori', function () {
    Category::factory()->create(['name' => 'Kategori Palsu', 'code' => 'XYZ']);
    ($this->impor)([[]]);

    expect(Asset::sole()->inventory_number)->toBe('PIKAT-XYZ-001');
});

it('mengunci penomoran sehingga dua impor bersamaan tidak memakai nomor yang sama', function () {
    config(['database.connections.pgsql_lain' => config('database.connections.pgsql')]);
    $lain = DB::connection('pgsql_lain');
    $kategori = $lain->table('categories')->insertGetId(['name' => 'Kategori Bersamaan', 'code' => 'ZZQ', 'is_active' => true]);
    $tipe = $lain->table('asset_types')->insertGetId(['category_id' => $kategori, 'name' => 'Barang Bersamaan', 'name_key' => 'barang bersamaan']);
    $katalog = $lain->table('catalog_items')->insertGetId([
        'category_id' => $kategori, 'type_id' => $tipe, 'name' => 'Barang Bersamaan', 'model' => 'Model Palsu',
        'identity_key' => CatalogItem::identityKey($tipe, null, 'Model Palsu', null),
    ]);
    $lokasi = $lain->table('locations')->insertGetId(['name' => 'Lokasi Bersamaan', 'is_active' => true]);

    // Berjalan setelah transaksi tes dibatalkan, jadi barisnya sudah tidak terkunci.
    $this->beforeApplicationDestroyed(function () use ($lain, $kategori, $tipe, $katalog, $lokasi): void {
        while ($lain->transactionLevel() > 0) {
            $lain->rollBack();
        }
        $lain->table('assets')->where('catalog_item_id', $katalog)->delete();
        $lain->table('catalog_items')->where('id', $katalog)->delete();
        $lain->table('asset_types')->where('id', $tipe)->delete();
        $lain->table('categories')->where('id', $kategori)->delete();
        $lain->table('locations')->where('id', $lokasi)->delete();
        $lain->disconnect();
    });
    $baris = [['tipe' => 'Barang Bersamaan', 'specification' => '', 'category' => 'Kategori Bersamaan', 'location' => 'Lokasi Bersamaan']];

    // Impor lain sedang berjalan dan belum selesai.
    $lain->beginTransaction();
    $lain->select("SELECT pg_advisory_xact_lock(hashtext('pikat:impor-aset'))");
    $lain->table('assets')->insert([
        'catalog_item_id' => $katalog, 'location_id' => $lokasi, 'inventory_number' => 'PIKAT-ZZQ-001',
        'condition_status' => 'good', 'operational_status' => 'ready',
    ]);

    // Impor ini harus menunggu. Batas tunggu dipendekkan supaya terlihat sebagai galat.
    DB::statement("SET LOCAL lock_timeout = '300ms'");
    expect(($this->impor)($baris)['kode'])->toBe(1)->and(Asset::where('catalog_item_id', $katalog)->count())->toBe(0);

    $lain->commit();

    expect(($this->impor)($baris)['kode'])->toBe(0)
        ->and(Asset::where('catalog_item_id', $katalog)->orderBy('id')->pluck('inventory_number')->all())->toBe(['PIKAT-ZZQ-001', 'PIKAT-ZZQ-002']);
});

it('membaca titik koma dan BOM', function () {
    $hasil = ($this->jalankan)("\xEF\xBB\xBF".csvAset([['notes' => 'a, b']], ';'), ['--buat-kategori' => true, '--buat-tipe' => true]);

    expect($hasil['kode'])->toBe(0)->and(Asset::sole()->notes)->toBe('a, b');
});

it('menolak jenis habis pakai, arsip, dan master yang mendua', function () {
    Category::factory()->count(2)->create(['name' => 'Kembar']);
    Category::factory()->create(['name' => 'Arsip', 'is_active' => false]);
    $kategori = Category::factory()->create(['name' => 'Kategori Palsu']);
    CatalogItem::factory()->for($kategori)->create([
        'type_id' => AssetType::create(['category_id' => $kategori->id, 'name' => 'Bahan'])->id, 'model' => 'Model Palsu', 'specification' => 'Spesifikasi A', 'tracking_mode' => 'quantity', 'is_consumable' => true, 'is_returnable' => false,
    ]);

    foreach ([
        [['category' => 'Kembar'], 'lebih dari satu'],
        [['category' => 'Arsip'], 'sudah diarsipkan'],
        [['tipe' => 'Bahan'], 'habis pakai'],
    ] as [$ubah, $alasan]) {
        expect(($this->impor)([$ubah])['keluaran'])->toContain($alasan);
    }
    expect(Asset::count())->toBe(0);
});

it('mencatat audit tanpa isi CSV', function () {
    ($this->impor)([['tipe' => 'Barang Rahasia', 'source_reference' => 'REF-RAHASIA', 'inventory_number' => 'NOMOR-RAHASIA']]);

    $audit = AuditLog::sole();
    expect($audit->action)->toBe('asset.imported')
        ->and($audit->after_data)->toMatchArray(['created' => 1, 'catalog_created' => 1, 'skipped' => 0])
        ->and(array_keys($audit->after_data))->toEqualCanonicalizing(['actor', 'created', 'catalog_created', 'skipped'])
        ->and(strtoupper(json_encode(DB::table('audit_logs')->get())))->not->toContain('RAHASIA');
});

it('menolak di luar produksi kecuali diizinkan', function () {
    $hasil = ($this->impor)([[]], ['--izinkan-non-produksi' => false]);
    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('--izinkan-non-produksi');
    ($this->kosong)();

    $this->app['env'] = 'production';
    expect(($this->impor)([[]], ['--izinkan-non-produksi' => false])['kode'])->toBe(0);
});

it('menolak bila sudah ada transaksi kecuali --yakin', function () {
    $unit = Asset::factory()->create();
    app(BorrowingWorkflow::class)->request(User::factory()->create(), 'x', now()->addDay(), [$unit->catalog_item_id => 1]);

    $hasil = ($this->impor)([[]]);
    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('--yakin')->and(Asset::count())->toBe(1);
    expect(($this->impor)([[]], ['--yakin' => true])['kode'])->toBe(0)->and(Asset::count())->toBe(2);
});

it('memuat seribu aset dalam satu impor', function () {
    $hasil = ($this->impor)(array_map(fn (int $nomor): array => ['unit_ke' => (string) $nomor], range(1, 1000)));

    expect($hasil['kode'])->toBe(0)->and(Asset::count())->toBe(1000)->and(CatalogItem::count())->toBe(1)
        ->and(Asset::orderByDesc('id')->value('inventory_number'))->toBe('PIKAT-KAT-1000');
});
