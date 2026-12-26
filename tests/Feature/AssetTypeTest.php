<?php

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Support\Kunci;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

const JUDUL_TIPE = [
    'inventory_number', 'category', 'tipe', 'manufacturer', 'model', 'specification', 'year_acquired', 'location', 'serial_number',
    'condition_status', 'operational_status', 'source_reference', 'notes', 'perlu_verifikasi', 'unit_ke',
];

function csvTipe(array $baris): string
{
    $contoh = array_combine(JUDUL_TIPE, [
        '', 'Jaringan', 'Access Point', 'TP-Link', 'EAP110', 'Indoor', '2024', 'Ruang Palsu', '', 'good', 'ready', 'REF-1', '', 'tidak', '1',
    ]);
    $aliran = fopen('php://memory', 'r+b');
    fputcsv($aliran, JUDUL_TIPE, ',', '"', '');
    foreach ($baris as $ubah) {
        fputcsv($aliran, array_values([...$contoh, ...$ubah]), ',', '"', '');
    }
    rewind($aliran);

    return stream_get_contents($aliran);
}

beforeEach(function () {
    $this->jalankan = function (array $baris, array $opsi = []): array {
        $masukan = new ArrayInput(['berkas' => '-', '--izinkan-non-produksi' => true, '--buat-kategori' => true, '--buat-tipe' => true, ...$opsi]);
        $aliran = fopen('php://memory', 'r+b');
        fwrite($aliran, csvTipe($baris));
        rewind($aliran);
        $masukan->setStream($aliran);
        $keluaran = new BufferedOutput;
        $kode = app(Kernel::class)->all()['pikat:impor-aset']->run($masukan, $keluaran);

        return ['kode' => $kode, 'keluaran' => $keluaran->fetch()];
    };
    $this->perbarui = fn (array $baris, array $opsi = []): array => ($this->jalankan)($baris, ['--perbarui' => true, ...$opsi]);

    /** Aset hasil impor dengan struktur lama: jenis katalog tanpa tipe. */
    $this->lama = function (int $unit, array $data = [], ?CatalogItem $jenis = null): Asset {
        $asset = Asset::factory()->create([
            'catalog_item_id' => ($jenis ?? $this->jenisLama)->id, 'source_reference' => 'REF-1', 'inventory_number' => "LAMA-{$unit}", ...$data,
        ]);
        $asset->forceFill(['source_unit' => $unit])->save();

        return $asset;
    };
    $this->jenisLama = CatalogItem::factory()->create(['name' => 'Access Point lama']);
    $this->isi = fn (): array => collect(['assets', 'catalog_items', 'asset_types', 'categories', 'manufacturers', 'locations', 'audit_logs'])
        ->mapWithKeys(fn (string $tabel): array => [$tabel => DB::table($tabel)->orderBy('id')->get()->toJson()])->all();
});

it('membentuk nama dari tipe, model, dan pabrikan', function (?string $model, ?string $pabrikan, string $nama) {
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Access Point']);
    $jenis = CatalogItem::create([
        'type_id' => $tipe->id, 'model' => $model, 'name' => 'Diketik manual',
        'manufacturer_id' => $pabrikan === null ? null : Manufacturer::create(['name' => $pabrikan])->id,
    ]);

    expect($jenis->fresh())->name->toBe($nama)->category_id->toBe($tipe->category_id);

    // Nama manual tidak pernah menang.
    $jenis->update(['name' => 'Diketik lagi', 'category_id' => Category::factory()->create()->id]);
    expect($jenis->fresh())->name->toBe($nama)->category_id->toBe($tipe->category_id);
})->with([
    'model dan pabrikan' => ['EAP110', 'TP-Link', 'Access Point - EAP110 - TP-Link'],
    'tanpa model' => [null, 'TP-Link', 'Access Point - Tanpa model - TP-Link'],
    'tanpa pabrikan' => ['EAP110', null, 'Access Point - EAP110 - Tanpa pabrikan'],
    'tanpa keduanya' => [null, null, 'Access Point - Tanpa model - Tanpa pabrikan'],
    'model hanya spasi' => ['  ', 'TP-Link', 'Access Point - Tanpa model - TP-Link'],
]);

it('memperbarui nama turunan saat tipe atau pabrikan diganti namanya', function () {
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Acces Point']);
    $pabrikan = Manufacturer::create(['name' => 'Tp Link']);
    $jenis = CatalogItem::create(['type_id' => $tipe->id, 'model' => 'EAP110', 'manufacturer_id' => $pabrikan->id]);
    $lama = CatalogItem::factory()->create(['name' => 'Nama lama', 'manufacturer_id' => $pabrikan->id]);

    $tipe->update(['name' => 'Access Point']);
    $pabrikan->update(['name' => 'TP-Link']);

    expect($jenis->fresh()->name)->toBe('Access Point - EAP110 - TP-Link')->and($lama->fresh()->name)->toBe('Nama lama');
});

it('menolak jenis beridentitas sama walau beda huruf dan spasi', function () {
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Access Point']);
    CatalogItem::create(['type_id' => $tipe->id, 'model' => 'EAP110', 'specification' => 'Indoor 350']);

    expect(fn () => CatalogItem::create(['type_id' => $tipe->id, 'model' => ' eap110 ', 'specification' => 'INDOOR  350']))->toThrow(WorkflowException::class);
    CatalogItem::create(['type_id' => $tipe->id, 'model' => 'EAP110', 'specification' => 'Outdoor']);

    expect(CatalogItem::whereNotNull('type_id')->count())->toBe(2);
});

it('mengunikkan tipe per kategori tanpa beda huruf', function () {
    [$a, $b] = Category::factory()->count(2)->create();
    AssetType::create(['category_id' => $a->id, 'name' => 'IP Cam']);
    AssetType::create(['category_id' => $b->id, 'name' => 'ip cam']);

    expect(fn () => DB::transaction(fn () => AssetType::create(['category_id' => $a->id, 'name' => ' ip  CAM '])))->toThrow(UniqueConstraintViolationException::class);
});

it('menolak pabrikan ganda tanpa beda huruf, di model maupun di database', function () {
    Manufacturer::create(['name' => 'TP-Link']);

    foreach (['Tp-Link', 'tP-Link', ' TP-LINK '] as $nama) {
        expect(fn () => Manufacturer::create(['name' => $nama]))->toThrow(WorkflowException::class, 'TP-Link')
            ->and(Manufacturer::resolve($nama)->name)->toBe('TP-Link');
    }
    expect(fn () => DB::transaction(fn () => DB::table('manufacturers')->insert(['name' => 'tp-link', 'name_key' => 'tp-link'])))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(Manufacturer::count())->toBe(1);
});

it('mengenali pabrikan yang memuat kode model', function (string $nama, bool $harapan) {
    expect(Manufacturer::looksLikeModel($nama))->toBe($harapan);
})->with([
    ['ACER ONE 14.Z1402-3563', true], ['TP-Link EAP110', true], ['EAP110', true], ['951Ui', true],
    ['TP-Link', false], ['D-Link', false], ['Mikrotik', false], ['3Com', false], ['3M', false], ['Rakitan', false],
]);

it('menentukan tipe nonteknis dari satu daftar, dan kolomnya bisa diubah', function () {
    foreach (['Kursi', 'MEJA', 'Rak', 'Meja Komputer', 'papan  tulis'] as $nama) {
        expect(AssetType::technicalByName($nama))->toBeFalse($nama);
    }
    foreach (['Access Point', 'Mejanet', 'Raket', 'Papan Sirkuit'] as $nama) {
        expect(AssetType::technicalByName($nama))->toBeTrue($nama);
    }
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Rak', 'is_technical' => true]);
    expect($tipe->fresh()->is_technical)->toBeTrue();
});

it('menandai perlu verifikasi hanya bila pabrikan dan model kosong pada tipe teknis', function (array $ubah, bool $harapan) {
    $hasil = ($this->jalankan)([$ubah]);

    expect($hasil['kode'])->toBe(0)
        ->and(Asset::sole()->needs_verification)->toBe($harapan)
        ->and(Asset::query()->allocatable()->count())->toBe($harapan ? 0 : 1)
        ->and(CatalogItem::whereNotNull('type_id')->sole()->is_borrowable)->toBeFalse();

    CatalogItem::query()->update(['is_borrowable' => true]);
    expect(CatalogItem::query()->listed(User::factory()->create())->whereNotNull('type_id')->count())->toBe($harapan ? 0 : 1);
})->with([
    'lengkap' => [[], false],
    'tanpa pabrikan' => [['manufacturer' => ''], false],
    'tanpa model' => [['model' => ''], false],
    'tanpa keduanya' => [['manufacturer' => '', 'model' => ''], true],
    'nonteknis tanpa keduanya' => [['tipe' => 'Kursi', 'manufacturer' => '', 'model' => ''], false],
    'nonteknis tetapi ditandai berkas' => [['tipe' => 'Kursi', 'manufacturer' => '', 'model' => '', 'perlu_verifikasi' => 'ya'], true],
]);

it('mengikuti is_technical yang sudah tercatat, bukan daftar awal', function () {
    $kategori = Category::factory()->create(['name' => 'Jaringan']);
    AssetType::create(['category_id' => $kategori->id, 'name' => 'Access Point', 'is_technical' => false]);

    ($this->jalankan)([['manufacturer' => '', 'model' => '']]);
    expect(Asset::sole()->needs_verification)->toBeFalse();
});

it('menandai aset buatan layar dengan aturan yang sama', function () {
    $tipe = AssetType::create(['category_id' => Category::factory()->create()->id, 'name' => 'Access Point']);
    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $buat = fn (array $jenis): bool => app(AssetRegistry::class)->create([
        'catalog_item_id' => CatalogItem::create(['type_id' => $tipe->id, ...$jenis])->id,
        'location_id' => Location::factory()->create()->id, 'inventory_number' => fake()->unique()->bothify('T-####-????'),
        'condition_status' => 'good', 'operational_status' => 'ready',
    ], $toolman)->fresh()->needs_verification;

    expect($buat([]))->toBeTrue()->and($buat(['model' => 'EAP110']))->toBeFalse();
});

it('membuat tipe di bawah kategori barisnya dan hanya dengan --buat-tipe', function () {
    $kosong = ($this->isi)();
    $tanpa = ($this->jalankan)([[]], ['--buat-tipe' => false]);
    expect($tanpa['kode'])->toBe(1)->and($tanpa['keluaran'])->toContain('--buat-tipe')->toContain('Tipe akan dibuat: Jaringan > Access Point')
        ->and(($this->isi)())->toBe($kosong);

    $hasil = ($this->jalankan)([[], ['category' => 'CCTV', 'unit_ke' => '2'], ['tipe' => 'Kursi', 'unit_ke' => '3']]);
    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('Jaringan > Kursi (nonteknis)')
        ->and(AssetType::with('category')->orderBy('id')->get()->map(fn (AssetType $tipe) => "{$tipe->category->name} > {$tipe->name}")->all())
        ->toBe(['Jaringan > Access Point', 'CCTV > Access Point', 'Jaringan > Kursi']);
});

it('menyatukan penulisan yang hanya beda huruf dan spasi, dan aman diulang', function () {
    $baris = [
        [],
        ['tipe' => 'ACCESS  point', 'manufacturer' => 'Tp-Link', 'model' => 'eap110', 'specification' => 'INDOOR', 'unit_ke' => '2'],
        ['manufacturer' => 'tP-Link', 'model' => 'EAP225', 'unit_ke' => '3'],
    ];
    expect(($this->jalankan)($baris)['kode'])->toBe(0)
        ->and(AssetType::sole()->name)->toBe('Access Point')->and(Manufacturer::sole()->name)->toBe('TP-Link')
        ->and(CatalogItem::whereNotNull('type_id')->orderBy('id')->pluck('name')->all())
        ->toBe(['Access Point - EAP110 - TP-Link', 'Access Point - EAP225 - TP-Link']);

    $sebelum = ($this->isi)();
    expect(($this->jalankan)($baris)['keluaran'])->toContain('0 baru, 3 sudah ada')->and(($this->isi)())->toBe($sebelum);

    // Unit baru dengan ejaan lain tetap masuk jenis yang sama.
    ($this->jalankan)([['manufacturer' => 'TP-LINK', 'model' => 'Eap110', 'unit_ke' => '4']]);
    expect(CatalogItem::whereNotNull('type_id')->count())->toBe(2);
});

it('memperingatkan pabrikan berisi model tanpa menolak', function () {
    $hasil = ($this->jalankan)([['manufacturer' => 'ACER ONE 14.Z1402-3563']]);
    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('PERINGATAN')->toContain('tampak memuat kode model');
});

it('menolak judul kolom lama', function () {
    $masukan = new ArrayInput(['berkas' => '-', '--izinkan-non-produksi' => true]);
    $aliran = fopen('php://memory', 'r+b');
    fwrite($aliran, "catalog_name,category\nA,B\n");
    rewind($aliran);
    $masukan->setStream($aliran);
    $keluaran = new BufferedOutput;

    expect(app(Kernel::class)->all()['pikat:impor-aset']->run($masukan, $keluaran))->toBe(1)
        ->and($keluaran->fetch())->toContain('Kolom tidak dikenal: catalog_name');
});

it('merapikan aset lama dan tidak mengubah kolom lain', function () {
    $aset = ($this->lama)(1, ['notes' => 'catatan asli', 'condition_status' => 'fair']);
    ($this->lama)(2);
    $tetap = fn (): array => collect((array) DB::table('assets')->find($aset->id))->except(['catalog_item_id', 'needs_verification', 'updated_at'])->all();
    $sebelum = $tetap();
    $baris = [['location' => 'Lokasi Lain', 'condition_status' => 'good', 'notes' => 'dari berkas', 'year_acquired' => '1999'], ['manufacturer' => '', 'model' => '', 'unit_ke' => '2']];

    $hasil = ($this->perbarui)($baris);

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['keluaran'])->toContain('2 diperbarui, 0 sudah sesuai, 0 dilewati, 0 galat, 2 jenis katalog baru, 1 jenis lama tanpa unit')
        ->toContain('Jenis lama menjadi tanpa unit (tidak dihapus): Access Point lama')
        ->and($tetap())->toBe($sebelum)
        ->and($aset->fresh()->catalogItem->name)->toBe('Access Point - EAP110 - TP-Link')
        ->and($aset->fresh()->needs_verification)->toBeFalse()
        ->and(Asset::firstWhere('source_unit', 2)->needs_verification)->toBeTrue()
        ->and(CatalogItem::find($this->jenisLama->id))->not->toBeNull()
        ->and(Location::where('name', 'Lokasi Lain')->exists())->toBeFalse();

    $audit = AuditLog::sole();
    expect($audit->action)->toBe('asset.import_updated')->and($audit->subject_id)->toBeNull()
        ->and($audit->after_data)->toMatchArray(['updated' => 2, 'skipped' => 0, 'catalog_created' => 2]);

    // Diulang: tidak ada yang berubah.
    $isi = ($this->isi)();
    expect(($this->perbarui)($baris)['keluaran'])->toContain('0 diperbarui, 2 sudah sesuai')->and(($this->isi)())->toBe($isi);
});

it('tidak menulis apa pun saat dry-run --perbarui', function () {
    ($this->lama)(1);
    $sebelum = ($this->isi)();

    $hasil = ($this->perbarui)([[], ['unit_ke' => '9']], ['--dry-run' => true]);

    expect($hasil['kode'])->toBe(0)->and(($this->isi)())->toBe($sebelum)
        ->and($hasil['keluaran'])->toContain('1 diperbarui')->toContain('Dilewati karena belum pernah diimpor: 1')
        ->toContain('Tipe akan dibuat: Jaringan > Access Point')->toContain('Tidak ada yang ditulis');
});

it('melewati aset yang pernah disentuh atau tidak layak', function (string $keadaan, string $alasan) {
    $aset = ($this->lama)(1);
    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $flow = app(BorrowingWorkflow::class);

    if ($keadaan === 'diverifikasi') {
        $aset->forceFill(['needs_verification' => true])->save();
    }
    if (in_array($keadaan, ['dipinjam', 'diajukan'], true)) {
        $pinjam = $flow->request(User::factory()->create(), 'x', now()->addDay(), [$aset->catalog_item_id => 1]);
    }

    match ($keadaan) {
        'dikoreksi' => app(AssetRegistry::class)->update($aset, ['notes' => 'dikoreksi'], $toolman),
        'diverifikasi' => app(AssetRegistry::class)->verify($aset, $toolman, ConditionStatus::Good),
        'dipinjam' => $flow->approve($pinjam, $toolman, [$pinjam->items()->sole()->id => $aset->id], now()->addDay()),
        'diajukan' => null,
        'perbaikan' => $aset->forceFill(['operational_status' => OperationalStatus::Maintenance])->save(),
        'arsip' => $aset->forceFill(['is_active' => false])->save(),
    };
    $sebelum = DB::table('assets')->find($aset->id);

    $hasil = ($this->perbarui)([[]], ['--yakin' => true]);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain("Dilewati karena {$alasan}: 1")
        ->and(DB::table('assets')->find($aset->id))->toEqual($sebelum)
        ->and(CatalogItem::whereNotNull('type_id')->count())->toBe(0)
        ->and(AuditLog::where('action', 'asset.import_updated')->count())->toBe(0);
})->with([
    'dikoreksi' => ['dikoreksi', 'pernah diubah atau diverifikasi petugas'],
    'diverifikasi' => ['diverifikasi', 'pernah diubah atau diverifikasi petugas'],
    'dipinjam' => ['dipinjam', 'punya riwayat peminjaman'],
    'diajukan' => ['diajukan', 'jenis lamanya sedang diajukan siswa'],
    'perbaikan' => ['perbaikan', 'status operasionalnya bukan dari impor'],
    'arsip' => ['arsip', 'sudah diarsipkan'],
]);

it('hanya menaikkan tanda perlu verifikasi', function () {
    $tetapYa = ($this->lama)(1);
    $tetapYa->forceFill(['needs_verification' => true])->save();
    $naik = ($this->lama)(2);

    $baris = [[], ['unit_ke' => '2', 'perlu_verifikasi' => 'ya']];
    $hasil = ($this->perbarui)($baris);

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['keluaran'])->toContain('2 diperbarui')->toContain(', 1 dibiarkan: butuh verifikasi manusia.')
        ->toContain('Baris 2: diperbarui | LAMA-1 | Access Point - EAP110 - TP-Link | perlu verifikasi | dibiarkan: butuh verifikasi manusia')
        ->and($tetapYa->fresh()->needs_verification)->toBeTrue()
        ->and($tetapYa->fresh()->catalogItem->name)->toBe('Access Point - EAP110 - TP-Link')
        ->and($naik->fresh()->needs_verification)->toBeTrue();

    // Bila hanya ini selisihnya: bukan perubahan, bukan galat, tetap dilaporkan.
    $isi = ($this->isi)();
    $ulang = ($this->perbarui)($baris);
    expect($ulang['kode'])->toBe(0)->and(($this->isi)())->toBe($isi)
        ->and($ulang['keluaran'])->toContain('0 diperbarui, 2 sudah sesuai, 0 dilewati, 0 galat')->toContain(', 1 dibiarkan: butuh verifikasi manusia.');
});

it('tidak menandai lagi aset yang sudah diverifikasi Toolman', function (string $csv) {
    $aset = ($this->lama)(1);
    $aset->forceFill(['needs_verification' => true])->save();
    app(AssetRegistry::class)->verify($aset, User::factory()->role(RoleName::Toolman)->create(), ConditionStatus::Good);

    $hasil = ($this->perbarui)([['perlu_verifikasi' => $csv]]);

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['keluaran'])->toContain('Dilewati karena pernah diubah atau diverifikasi petugas: 1')->toContain(', 0 dibiarkan')
        ->and($aset->fresh())->needs_verification->toBeFalse()->catalog_item_id->toBe($this->jenisLama->id);
})->with(['ya', 'tidak']);

it('memberi ringkasan dry-run yang sama persis dengan eksekusi sungguhan', function () {
    $lain = CatalogItem::factory()->create(['name' => 'Jenis campuran']);
    ($this->lama)(1);
    ($this->lama)(2, ['inventory_number' => 'LAMA-2'])->forceFill(['needs_verification' => true])->save();
    ($this->lama)(3, [], $lain);
    ($this->lama)(4, ['operational_status' => OperationalStatus::Maintenance], $lain);
    app(AssetRegistry::class)->update(($this->lama)(5, [], $lain), ['notes' => 'x'], User::factory()->role(RoleName::Toolman)->create());
    $baris = [
        [], ['unit_ke' => '2', 'model' => 'EAP225'], ['unit_ke' => '3', 'tipe' => 'Switch', 'manufacturer' => '', 'model' => ''],
        ['unit_ke' => '4'], ['unit_ke' => '5'], ['unit_ke' => '6'],
    ];
    $sebelum = ($this->isi)();
    // Semua kecuali baris penutup yang memang menyebut pratinjau atau selesai.
    $ringkas = fn (array $hasil): array => array_slice(explode("\n", trim($hasil['keluaran'])), 0, -1);

    $pratinjau = ($this->perbarui)($baris, ['--dry-run' => true]);
    expect($pratinjau['kode'])->toBe(0)->and(($this->isi)())->toBe($sebelum);

    $sungguhan = ($this->perbarui)($baris);

    expect($sungguhan['kode'])->toBe(0)
        ->and($ringkas($sungguhan))->toBe($ringkas($pratinjau))
        ->and($pratinjau['keluaran'])
        ->toContain('3 diperbarui, 0 sudah sesuai, 3 dilewati, 0 galat, 3 jenis katalog baru, 1 jenis lama tanpa unit, 1 dibiarkan: butuh verifikasi manusia.')
        ->toContain('Dilewati karena status operasionalnya bukan dari impor: 1')
        ->toContain('Dilewati karena pernah diubah atau diverifikasi petugas: 1')
        ->toContain('Dilewati karena belum pernah diimpor: 1')
        ->toContain('Jenis lama menjadi tanpa unit (tidak dihapus): Access Point lama')
        ->and($sungguhan['keluaran'])->toContain('3 aset diperbarui, 3 jenis katalog dibuat, 3 dilewati.')
        ->and(CatalogItem::whereNotNull('type_id')->count())->toBe(3);
});

it('menyebut opsi yang kurang saat dry-run dan menolaknya saat sungguhan', function () {
    ($this->lama)(1);
    $sebelum = ($this->isi)();
    $tanpa = ['--buat-kategori' => false, '--buat-tipe' => false];

    $pratinjau = ($this->perbarui)([[]], [...$tanpa, '--dry-run' => true]);
    $sungguhan = ($this->perbarui)([[]], $tanpa);

    expect($pratinjau['kode'])->toBe(0)->and($pratinjau['keluaran'])->toContain('Sebelum eksekusi:')->toContain('--buat-kategori')->toContain('1 diperbarui')
        ->and($sungguhan['kode'])->toBe(1)->and($sungguhan['keluaran'])->toContain('--buat-kategori')
        ->and(($this->isi)())->toBe($sebelum);
});

it('mewariskan larangan pinjam dan batas jam ke jenis baru', function () {
    $this->jenisLama->update(['is_borrowable' => false, 'borrow_cutoff_time' => '13:00']);
    $lain = CatalogItem::factory()->create(['borrow_cutoff_time' => '11:00']);
    ($this->lama)(1);
    ($this->lama)(2, [], $lain);

    ($this->perbarui)([[], ['unit_ke' => '2']]);

    $baru = CatalogItem::whereNotNull('type_id')->sole();
    expect($baru->is_borrowable)->toBeFalse()->and($baru->cutoffLabel())->toBe('11.00')
        ->and(CatalogItem::query()->listed(User::factory()->create())->whereKey($baru->id)->exists())->toBeFalse();
});

it('mewariskan kelengkapan hanya bila semua jenis lama sama', function (?array $satu, ?array $dua, ?array $hasil) {
    $this->jenisLama->update(['kelengkapan' => $satu]);
    ($this->lama)(1);
    ($this->lama)(2, [], CatalogItem::factory()->create(['kelengkapan' => $dua]));

    ($this->perbarui)([[], ['unit_ke' => '2']]);

    expect(CatalogItem::whereNotNull('type_id')->sole()->kelengkapan)->toBe($hasil);
})->with([
    'sama' => [[['nama' => 'Adaptor', 'jumlah' => 1]], [['nama' => 'Adaptor', 'jumlah' => 1]], [['nama' => 'Adaptor', 'jumlah' => 1]]],
    'berbeda' => [[['nama' => 'Adaptor', 'jumlah' => 1]], [['nama' => 'Adaptor', 'jumlah' => 2]], null],
    'satu belum diisi' => [[], null, null],
    'sama-sama tanpa kelengkapan' => [[], [], []],
]);

it('tidak memindahkan unit tersembunyi ke jenis yang boleh dipinjam', function () {
    ($this->jalankan)([['source_reference' => 'REF-BARU']]);
    CatalogItem::whereNotNull('type_id')->update(['is_borrowable' => true]);
    $this->jenisLama->update(['is_borrowable' => false]);
    $aset = ($this->lama)(1);

    expect(($this->perbarui)([[]])['keluaran'])->toContain('jenis lamanya tidak dipinjamkan')
        ->and($aset->fresh()->catalog_item_id)->toBe($this->jenisLama->id);
});

it('membatalkan semuanya bila satu baris galat atau penulisan gagal di tengah', function () {
    ($this->lama)(1);
    ($this->lama)(2);
    $sebelum = ($this->isi)();

    expect(($this->perbarui)([[], ['unit_ke' => '2', 'tipe' => '']])['kode'])->toBe(1)->and(($this->isi)())->toBe($sebelum);

    // Gagal setelah tipe, pabrikan, dan satu aset sudah ditulis.
    Asset::updating(function (Asset $aset): void {
        if ($aset->source_unit === 2) {
            throw new WorkflowException('gagal di tengah');
        }
    });
    $hasil = ($this->perbarui)([[], ['unit_ke' => '2', 'model' => 'EAP225']]);

    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('gagal di tengah')->and(($this->isi)())->toBe($sebelum);
});

it('migrasi aman pada data lama dan pabrikan ganda', function () {
    $migrasi = require database_path('migrations/2026_12_01_000011_add_asset_types_and_models.php');
    $migrasi->down();
    expect(Schema::hasTable('asset_types'))->toBeFalse();

    foreach (['TP-Link', 'Tp-Link', 'Mikrotik'] as $nama) {
        DB::table('manufacturers')->insert(['name' => $nama]);
    }
    $katalog = DB::table('catalog_items')->orderBy('id')->get();
    $migrasi->up();

    // Migrasi membawa salinan aturannya sendiri, dan hari ini hasilnya sama dengan aturan aplikasi.
    expect(file_get_contents(database_path('migrations/2026_12_01_000011_add_asset_types_and_models.php')))->not->toContain('use App\\')
        ->and(Manufacturer::whereNotNull('name_key')->get()->every(fn (Manufacturer $satu): bool => $satu->name_key === Kunci::dari($satu->name)))->toBeTrue();
    expect(DB::table('manufacturers')->orderBy('id')->pluck('name_key', 'name')->all())
        ->toBe(['TP-Link' => 'tp-link', 'Tp-Link' => null, 'Mikrotik' => 'mikrotik'])
        ->and(DB::table('catalog_items')->orderBy('id')->get()->map(fn ($baris) => (object) collect((array) $baris)->except(['type_id', 'model', 'identity_key'])->all()))
        ->toEqual($katalog);

    // Impor memakai yang pertama dan melaporkan gandanya.
    $hasil = ($this->jalankan)([['manufacturer' => 'Tp-Link']]);
    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('Pabrikan ganda di data master: Tp-Link sama dengan TP-Link')
        ->and(CatalogItem::whereNotNull('type_id')->sole()->manufacturer->name)->toBe('TP-Link');
});

it('membuat jenis hasil impor dalam keadaan tertutup untuk siswa', function () {
    expect(($this->jalankan)([[]])['kode'])->toBe(0);

    $jenis = CatalogItem::whereNotNull('type_id')->sole();
    expect($jenis->is_borrowable)->toBeFalse()->and(CatalogItem::query()->listed(User::factory()->create())->whereKey($jenis->id)->exists())->toBeFalse();
});

it('tidak memindahkan status tanpa --status, dan menolak --status tanpa --perbarui', function () {
    ($this->jalankan)([[], ['unit_ke' => '2', 'operational_status' => 'permanent_placement']]);
    $isi = ($this->isi)();
    $tukar = [['operational_status' => 'permanent_placement'], ['unit_ke' => '2']];

    expect(($this->perbarui)($tukar)['keluaran'])->toContain('0 diperbarui, 2 sudah sesuai')->not->toContain('Status menjadi')
        ->and(($this->jalankan)($tukar, ['--status' => true]))->kode->toBe(1)->keluaran->toContain('hanya dipakai bersama --perbarui')
        ->and(($this->isi)())->toBe($isi);
});

it('memindahkan status dua arah dengan --status dan mencatatnya di audit', function () {
    ($this->jalankan)([['perlu_verifikasi' => 'ya'], ['unit_ke' => '2', 'operational_status' => 'permanent_placement'], ['unit_ke' => '3']]);
    $isi = ($this->isi)();
    $baris = [['operational_status' => 'permanent_placement'], ['unit_ke' => '2'], ['unit_ke' => '3']];

    $coba = ($this->perbarui)($baris, ['--status' => true, '--dry-run' => true]);
    expect($coba['keluaran'])->toContain('Status menjadi Terpasang tetap, tidak dipinjamkan (permanent_placement) | Access Point: 1')
        ->toContain('(ready) | Access Point: 1')->toContain('(ready) | jumlah: 1')->toContain('Tidak ada yang ditulis')
        ->and(($this->isi)())->toBe($isi);

    $hasil = ($this->perbarui)($baris, ['--status' => true]);
    $unit = Asset::orderBy('source_unit')->get();
    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('2 diperbarui, 1 sudah sesuai')
        ->and($unit->pluck('operational_status')->all())->toBe([OperationalStatus::PermanentPlacement, OperationalStatus::Ready, OperationalStatus::Ready])
        // Tanda verifikasi tidak pernah dilepas.
        ->and($unit[0]->needs_verification)->toBeTrue()
        ->and(AuditLog::where('action', 'asset.import_updated')->sole()->after_data['status_changed'])->toEqual(['permanent_placement' => 1, 'ready' => 1]);

    expect(($this->perbarui)($baris, ['--status' => true])['keluaran'])->toContain('0 diperbarui, 3 sudah sesuai');
});

it('tidak mengubah status unit yang dipinjam, rusak, disentuh petugas, atau berstatus lain', function (string $keadaan, string $alasan) {
    ($this->jalankan)([[]]);
    $aset = Asset::sole();
    $aset->catalogItem->update(['is_borrowable' => true]);
    $toolman = User::factory()->role(RoleName::Toolman)->create();

    if ($keadaan === 'dipinjam') {
        $flow = app(BorrowingWorkflow::class);
        $pinjam = $flow->request(User::factory()->create(), 'x', now()->addDay(), [$aset->catalog_item_id => 1]);
        $flow->approve($pinjam, $toolman, [$pinjam->items()->sole()->id => $aset->id], now()->addDay());
    }
    match ($keadaan) {
        'dipinjam' => null,
        'rusak' => $aset->forceFill(['condition_status' => ConditionStatus::Damaged])->save(),
        'disentuh' => app(AssetRegistry::class)->update($aset, ['notes' => 'dikoreksi'], $toolman),
        'perbaikan' => $aset->forceFill(['operational_status' => OperationalStatus::Maintenance])->save(),
    };
    $sebelum = DB::table('assets')->find($aset->id);

    $hasil = ($this->perbarui)([['operational_status' => 'permanent_placement']], ['--status' => true, '--yakin' => true]);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('0 diperbarui')->toContain("status tidak diubah, {$alasan}")
        ->and(DB::table('assets')->find($aset->id))->toEqual($sebelum);
})->with([
    'dipinjam' => ['dipinjam', 'unitnya sedang dialokasikan'],
    'rusak' => ['rusak', 'kondisinya rusak'],
    'disentuh' => ['disentuh', 'pernah diubah atau diverifikasi petugas'],
    'perbaikan' => ['perbaikan', 'statusnya sekarang'],
]);
