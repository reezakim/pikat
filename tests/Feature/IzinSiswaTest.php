<?php

use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\StockRegistry;
use App\Services\StockService;
use App\Services\StudentAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

const JUDUL_IZIN = 'kelompok,barang,pabrikan,model,spesifikasi,izin,maks_unit,kelengkapan';

const IZIN_LENGKAP = [
    'Switch,switch,D-LINK,,,pinjam,2,1 Adaptor',
    'Router,Router,,rb941,,Pinjam,,"1 Adaptor; 1 Kabel USB"',
    'RJ45,Konektor RJ45,,,,minta,,-',
];

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create();
    $this->kategori = Category::factory()->create(['name' => 'Jaringan']);

    $this->jenis = function (string $tipe, ?string $merek, ?string $model, int $unit = 1, array $aset = [], array $data = []): CatalogItem {
        $jenis = CatalogItem::create([
            'type_id' => AssetType::resolve($this->kategori->id, $tipe)->id, 'model' => $model,
            'manufacturer_id' => $merek === null ? null : Manufacturer::resolve($merek)->id, ...$data,
        ]);
        for ($i = 0; $i < $unit; $i++) {
            Asset::factory()->create(['catalog_item_id' => $jenis->id])->forceFill($aset)->save();
        }

        return $jenis;
    };
    $this->bahan = function (string $nama, int $jumlah, array $data = [], string $satuan = 'pcs'): CatalogItem {
        $jenis = CatalogItem::create([
            'name' => $nama, 'category_id' => $this->kategori->id, 'tracking_mode' => 'quantity', 'unit' => $satuan,
            'is_consumable' => true, 'is_returnable' => false, ...$data,
        ]);
        StockBalance::create(['catalog_item_id' => $jenis->id, 'unit' => $satuan]);
        $stok = app(StockService::class);
        DB::transaction(fn () => $stok->post($stok->lock([$jenis->id])->first(), StockMovementType::Initial, $jumlah, null));

        return $jenis;
    };

    /** @return array{kode: int, keluaran: string} */
    $this->izin = function (array $baris, array $opsi = []): array {
        $masukan = new ArrayInput(['berkas' => '-', '--izinkan-non-produksi' => true, ...$opsi]);
        $aliran = fopen('php://memory', 'r+b');
        fwrite($aliran, "\xEF\xBB\xBF".implode("\n", [JUDUL_IZIN, ...$baris])."\n");
        rewind($aliran);
        $masukan->setStream($aliran);
        $keluaran = new BufferedOutput;
        $kode = app(Kernel::class)->all()['pikat:izin-siswa']->run($masukan, $keluaran);

        return ['kode' => $kode, 'keluaran' => $keluaran->fetch()];
    };
    $this->terbuka = fn (): array => CatalogItem::where('is_borrowable', true)->orderBy('name')->pluck('name')->all();
    $this->katalog = function () {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test(Katalog::class);
    };

    $this->switch = ($this->jenis)('Switch', 'D-Link', 'DES-1008', 2);
    $this->switchLain = ($this->jenis)('Switch', 'Cisco', 'SG95', 1, [], ['is_borrowable' => true]);
    $this->router = ($this->jenis)('Router', 'MikroTik', 'RB941', 1);
    $this->rj45 = ($this->bahan)('Konektor RJ45', 100);
    $this->sleeve = ($this->bahan)('Protection Sleeve', 5, ['is_borrowable' => true]);
});

it('membuka yang cocok, menutup yang lain, dan mencatat satu audit', function () {
    $hasil = ($this->izin)(IZIN_LENGKAP);

    expect($hasil['kode'])->toBe(0)
        ->and(($this->terbuka)())->toBe(['Konektor RJ45', 'Router - RB941 - MikroTik', 'Switch - DES-1008 - D-Link'])
        ->and($hasil['keluaran'])
        ->toContain("Dibuka: Switch - DES-1008 - D-Link (id {$this->switch->id})")
        ->toContain("Ditutup: Switch - SG95 - Cisco (id {$this->switchLain->id})")
        ->toContain('| 2 dari 2 unit bisa dipinjam')->toContain('| tersedia 100 pcs')
        ->toContain('Unit berstatus Tersedia pada jenis yang terbuka: 3, 0 di antaranya perlu verifikasi. Bisa dipinjam sekarang: 3.')
        ->toContain("Diatur: Switch - DES-1008 - D-Link (id {$this->switch->id}) | kelompok Switch | maksimal 2 | kelengkapan 1 Adaptor")
        ->toContain('maks_unit dan kelengkapan yang kosong tidak mengubah yang sudah diatur.')
        ->toContain('Ringkasan: 3 dibuka, 2 ditutup, 0 tidak berubah.')->not->toContain('PERINGATAN');

    $audit = AuditLog::where('action', 'catalog.student_access')->sole();
    expect($audit->after_data)->toMatchArray(['opened' => 3, 'closed' => 2, 'updated' => 2, 'unchanged' => 0])
        ->and($audit->after_data['actor'])->toStartWith('konsol');
});

it('menghasilkan keadaan yang sama bila diulang', function () {
    ($this->izin)(IZIN_LENGKAP);
    $sebelum = DB::table('catalog_items')->orderBy('id')->get()->toJson();

    $hasil = ($this->izin)(IZIN_LENGKAP);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('Ringkasan: 0 dibuka, 0 ditutup, 5 tidak berubah.')
        ->and(DB::table('catalog_items')->orderBy('id')->get()->toJson())->toBe($sebelum)
        ->and(AuditLog::where('action', 'catalog.student_access')->count())->toBe(1);
});

it('tidak menulis apa pun saat dry-run', function () {
    $hasil = ($this->izin)(IZIN_LENGKAP, ['--dry-run' => true]);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('Ringkasan: 3 dibuka, 2 ditutup')->toContain('Tidak ada yang ditulis')
        ->and(($this->terbuka)())->toBe(['Protection Sleeve', 'Switch - SG95 - Cisco'])
        ->and(AuditLog::count())->toBe(0);
});

it('membatalkan semuanya bila satu baris galat', function (string $baris, string $alasan) {
    $hasil = ($this->izin)([...IZIN_LENGKAP, $baris]);

    expect($hasil['kode'])->toBe(1)->and($hasil['keluaran'])->toContain('Baris 5: GALAT')->toContain($alasan)->toContain('Tidak ada yang ditulis')
        ->and(($this->terbuka)())->toBe(['Protection Sleeve', 'Switch - SG95 - Cisco'])
        ->and(AuditLog::count())->toBe(0);
})->with([
    'tidak cocok' => ['Kamera,Kamera,,,,pinjam,,', 'tidak cocok dengan jenis aktif mana pun'],
    'bahan ditulis pinjam' => ['RJ45,Konektor RJ45,,,,pinjam,,', 'tidak cocok dengan jenis aktif mana pun'],
    'izin salah' => ['Switch,Switch,,,,boleh,,', 'izin harus pinjam atau minta'],
    'kelompok kosong' => [',Switch,,,,pinjam,,', 'kelompok kosong'],
    'barang kosong' => ['Switch,,,,,pinjam,,', 'barang kosong'],
    'maks_unit nol' => ['Switch,Switch,,,,pinjam,0,', 'maks_unit harus bilangan bulat'],
    'maks_unit pecahan' => ['Switch,Switch,,,,pinjam,1.5,', 'maks_unit harus bilangan bulat'],
    'kelengkapan tanpa jumlah' => ['Switch,Switch,,,,pinjam,,Adaptor', 'kelengkapan harus seperti'],
]);

it('hanya mencocokkan jenis aktif', function () {
    $this->router->update(['is_active' => false, 'is_borrowable' => true]);

    expect(($this->izin)(IZIN_LENGKAP)['keluaran'])->toContain('Baris 3: GALAT');
    ($this->izin)([IZIN_LENGKAP[0], IZIN_LENGKAP[2]]);
    expect($this->router->fresh()->is_borrowable)->toBeFalse();
});

it('menutup jenis pinjaman tanpa unit aktif walau cocok, sehingga tidak terlihat siswa', function () {
    $kosong = ($this->jenis)('Switch', 'D-Link', 'Lama', 0, [], ['is_borrowable' => true]);
    ($this->katalog)()->assertSee('Switch Lama D-Link');

    $hasil = ($this->izin)(IZIN_LENGKAP);

    expect($hasil['keluaran'])->toContain('1 jenis untuk siswa, 1 jenis tanpa unit aktif tetap ditutup')
        ->and($kosong->fresh()->is_borrowable)->toBeFalse();
    ($this->katalog)()->assertDontSee('Switch Lama D-Link')->assertSee('Switch DES-1008 D-Link');
});

it('memperingatkan jenis terbuka yang belum bisa dipinjam, beserta sebabnya', function (array $aset, string $sebab) {
    ($this->jenis)('Obeng', null, 'Min', 2, $aset);

    $hasil = ($this->izin)([...IZIN_LENGKAP, 'Obeng,Obeng,,,,pinjam,,-']);

    expect($hasil['kode'])->toBe(0)->and($hasil['keluaran'])->toContain('PERINGATAN: Obeng - Min - Tanpa pabrikan')
        ->toContain("terbuka tetapi belum ada yang bisa dipinjam: {$sebab}.");
})->with([
    'perlu verifikasi' => [['needs_verification' => true], '2 perlu verifikasi'],
    'terpasang tetap' => [['operational_status' => 'permanent_placement'], '2 terpasang tetap'],
    'rusak' => [['condition_status' => 'damaged'], '2 rusak'],
]);

it('menolak di luar produksi tanpa izin', function () {
    expect(($this->izin)(IZIN_LENGKAP, ['--izinkan-non-produksi' => false]))->kode->toBe(1)->keluaran->toContain('bukan produksi')
        ->and(($this->terbuka)())->toBe(['Protection Sleeve', 'Switch - SG95 - Cisco']);
});

it('menolak jenis tertutup di keranjang dan pengajuan walau id dikirim langsung', function () {
    $halaman = ($this->katalog)()->assertDontSee('Switch - DES-1008')->call('tambah', $this->switch->id)->call('tambahMinta', $this->rj45->id);

    expect($halaman->get('keranjang'))->toBe([])->and($halaman->get('keranjangMinta'))->toBe([])
        ->and(fn () => app(BorrowingWorkflow::class)->request($this->student, 'x', now()->addDay(), [$this->switch->id => 1]))->toThrow(WorkflowException::class)
        ->and(fn () => app(ConsumableWorkflow::class)->request($this->student, 'x', [$this->rj45->id => 1]))->toThrow(WorkflowException::class)
        ->and(Borrowing::count())->toBe(0);
});

it('tetap memproses pinjaman dan permintaan yang berjalan setelah jenisnya ditutup', function () {
    ($this->izin)(IZIN_LENGKAP);
    $pinjam = app(BorrowingWorkflow::class);
    $minta = app(ConsumableWorkflow::class);
    $a = $pinjam->request($this->student, 'x', now()->addDay(), [$this->switch->id => 1]);
    $b = $minta->request($this->student, 'x', [$this->rj45->id => 12]);

    app(StudentAccess::class)->set([$this->switch->id, $this->rj45->id], false, $this->toolman);

    $pinjam->approve($a, $this->toolman, [$a->items()->sole()->id => $this->switch->assets()->first()->id], now()->addDay());
    $pinjam->checkout($a, $this->toolman);
    $minta->approve($b, $this->toolman, [$b->items()->sole()->id => 12]);
    $minta->handover($b, $this->toolman);

    expect($a->fresh()->status->value)->toBe('active')->and($b->fresh()->status->value)->toBe('completed')
        ->and($this->rj45->stockBalance()->sole()->quantity)->toBe(88);
});

it('membuat jenis bahan baru dalam keadaan tertutup', function () {
    $saldo = app(StockRegistry::class)->create(['name' => 'Kabel UTP', 'unit' => 'meter', 'category_id' => $this->kategori->id, 'initial' => 0], $this->toolman);

    expect($saldo->catalogItem->fresh()->is_borrowable)->toBeFalse();
    ($this->katalog)()->call('pilihTab', 'minta')->assertSee('Protection Sleeve')->assertDontSee('Kabel UTP');
});

it('menyimpan kelengkapan dari berkas, dan kosong tidak mengubahnya', function () {
    ($this->izin)(IZIN_LENGKAP);
    expect($this->switch->fresh()->kelengkapan)->toBe([['nama' => 'Adaptor', 'jumlah' => 1]])
        ->and($this->router->fresh()->kelengkapan)->toBe([['nama' => 'Adaptor', 'jumlah' => 1], ['nama' => 'Kabel USB', 'jumlah' => 1]])
        ->and($this->rj45->fresh()->kelengkapan)->toBeNull();

    // Kosong: tetap. "-": tanpa kelengkapan. Router dikosongkan dulu, jadi diperingatkan tetapi tetap terbuka.
    $this->router->update(['kelengkapan' => null]);
    $hasil = ($this->izin)(['Switch,Switch,,,,pinjam,,', 'Router,Router,,,,pinjam,,']);
    expect($hasil['kode'])->toBe(0)->and($this->switch->fresh()->kelengkapan)->toBe([['nama' => 'Adaptor', 'jumlah' => 1]])
        ->and($hasil['keluaran'])->toContain('PERINGATAN: kelengkapan belum diisi pada 2 jenis yang terbuka: ')->toContain("Router - RB941 - MikroTik (id {$this->router->id})")
        ->and($this->router->fresh())->is_borrowable->toBeTrue()->kelengkapan->toBeNull();

    $hasil = ($this->izin)(['Switch,Switch,,,,pinjam,,-', 'Router,Router,,,,pinjam,,-']);
    expect($this->switch->fresh()->kelengkapan)->toBe([])->and($hasil['keluaran'])->toContain('| tanpa kelengkapan')->not->toContain('kelengkapan belum diisi');
});

it('menolak dua baris yang kelengkapannya berbeda untuk jenis yang sama', function () {
    $hasil = ($this->izin)(['Switch,Switch,,,,pinjam,,1 Adaptor', 'Switch,Switch,D-Link,,,pinjam,,-']);

    expect($hasil['kode'])->not->toBe(0)->and($hasil['keluaran'])->toContain('kelengkapan Switch - DES-1008 - D-Link berbeda dengan baris 2')
        ->and($this->switch->fresh()->is_borrowable)->toBeFalse();
});

it('membuka dan menutup massal dari menu Katalog dengan audit', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $massal = fn (string $nama) => TestAction::make($nama)->table()->bulk();
    $this->switch->update(['kelengkapan' => []]);

    Livewire::test(ManageCatalogItems::class)->assertTableColumnExists('is_borrowable')
        ->filterTable('is_borrowable', true)->assertCanSeeTableRecords([$this->switchLain, $this->sleeve])->assertCanNotSeeTableRecords([$this->switch])
        ->resetTableFilters()
        ->selectTableRecords([$this->switch->id, $this->switchLain->id])->callAction($massal('bukaUntukSiswa'))->assertHasNoActionErrors();

    expect($this->switch->fresh()->is_borrowable)->toBeTrue()
        ->and(AuditLog::where('action', 'catalog.student_opened')->sole())->user_id->toBe($this->toolman->id)->after_data->toBe(['ids' => [$this->switch->id]]);

    Livewire::test(ManageCatalogItems::class)->selectTableRecords([$this->switch->id, $this->switchLain->id])->callAction($massal('tutupUntukSiswa'));
    expect([$this->switch->fresh()->is_borrowable, $this->switchLain->fresh()->is_borrowable])->toBe([false, false])
        ->and(AuditLog::where('action', 'catalog.student_closed')->count())->toBe(1);
});

it('menolak aksi massal dari Kaprog dan siswa', function () {
    foreach ([User::factory()->role(RoleName::Kaprog)->create(), $this->student] as $user) {
        expect(fn () => app(StudentAccess::class)->set([$this->switch->id], true, $user))->toThrow(AuthorizationException::class);
    }
    expect($this->switch->fresh()->is_borrowable)->toBeFalse();
});
