<?php

use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\LabelAsetService;
use App\Services\StockService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin TKJ']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Pak Kaprog']);
    $this->siswa = User::factory()->role(RoleName::Student)->create(['name' => 'Raka Pratama', 'class_name' => 'XI TKJ 1']);
    $this->guru = User::factory()->role(RoleName::Teacher)->create(['name' => 'Bu Guru']);

    $this->lokasi = Location::factory()->create(['name' => 'R. Toolman']);
    $this->kategori = Category::factory()->create(['name' => 'Jaringan']);
    $this->tipe = AssetType::create(['category_id' => $this->kategori->id, 'name' => 'Router']);
    $this->barang = CatalogItem::create([
        'category_id' => $this->kategori->id,
        'type_id' => $this->tipe->id,
        'model' => 'hEX RB750Gr3',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);

    $this->buatAset = fn (string $nomor, array $atribut = []): Asset => Asset::factory()
        ->for($this->barang, 'catalogItem')
        ->for($this->lokasi, 'location')
        ->create([
            'inventory_number' => $nomor,
            'condition_status' => ConditionStatus::Good,
            ...$atribut,
        ]);
});

/* 1. Otorisasi endpoint POST /admin/aset/scan-tercatat */

it('menolak tamu, siswa, guru, akun arsip, dan akun wajib ganti sandi pada POST /admin/aset/scan-tercatat', function () {
    ($this->buatAset)('PIKAT-ALA-073');

    $this->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'PIKAT-ALA-073'])
        ->assertUnauthorized();

    $arsip = User::factory()->role(RoleName::Toolman)->inactive()->create();
    $wajibGanti = User::factory()->role(RoleName::Toolman)->create();
    $wajibGanti->forceFill(['must_change_password' => true])->save();

    foreach ([$this->siswa, $this->guru, $arsip, $wajibGanti] as $ditolak) {
        $this->flushSession();
        $this->actingAs($ditolak)
            ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'PIKAT-ALA-073'])
            ->assertForbidden();
    }

    expect(Asset::where('inventory_number', 'PIKAT-ALA-073')->firstOrFail()->labeled_at)->toBeNull();
});

it('mengizinkan Toolman, Kaprog, dan Admin mengakses POST /admin/aset/scan-tercatat dengan header keamanan', function () {
    ($this->buatAset)('PIKAT-ALA-080');

    foreach ([$this->toolman, $this->kaprog, $this->admin] as $index => $petugas) {
        $this->flushSession();
        $respons = $this->actingAs($petugas)
            ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'PIKAT-ALA-080'])
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertJson([
                'ditemukan' => true,
                'inventory_number' => 'PIKAT-ALA-080',
                'baru_ditandai' => $index === 0,
            ]);

        expect((string) $respons->headers->get('Cache-Control'))->toContain('no-store');
    }
});

/* 2. Auto-mark labeled_at, idempotensi, tidak ditemukan, dan validasi */

it('otomatis mengisi labeled_at dan mengosongkan label_queued_at saat scan aset belum berlabel', function () {
    $aset = ($this->buatAset)('PIKAT-ALA-073');
    app(LabelAsetService::class)->masukkanAntrean($aset, $this->toolman);

    expect($aset->fresh()->label_queued_at)->not->toBeNull()
        ->and($aset->fresh()->labeled_at)->toBeNull();

    $this->actingAs($this->toolman)
        ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => '  pikat-ala-073  '])
        ->assertOk()
        ->assertExactJson([
            'ditemukan' => true,
            'inventory_number' => 'PIKAT-ALA-073',
            'baru_ditandai' => true,
        ]);

    $segar = $aset->fresh();
    expect($segar->labeled_at)->not->toBeNull()
        ->and($segar->label_queued_at)->toBeNull()
        ->and(AuditLog::where('action', 'asset.labeled')->where('subject_id', $aset->id)->count())->toBe(1);
});

it('bersifat idempoten saat scan aset yang sudah berlabel tanpa mengubah labeled_at', function () {
    $aset = ($this->buatAset)('PIKAT-ALA-074');
    $waktuLama = now()->subDays(2)->startOfSecond();
    $aset->forceFill(['labeled_at' => $waktuLama, 'label_queued_at' => null])->save();

    $jumlahAuditSebelum = AuditLog::where('action', 'asset.labeled')->where('subject_id', $aset->id)->count();

    $this->actingAs($this->toolman)
        ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'PIKAT-ALA-074'])
        ->assertOk()
        ->assertExactJson([
            'ditemukan' => true,
            'inventory_number' => 'PIKAT-ALA-074',
            'baru_ditandai' => false,
        ]);

    expect($aset->fresh()->labeled_at->equalTo($waktuLama))->toBeTrue()
        ->and(AuditLog::where('action', 'asset.labeled')->where('subject_id', $aset->id)->count())->toBe($jumlahAuditSebelum);
});

it('mengembalikan ditemukan false dengan aman untuk inventory_number yang tidak ada atau diarsipkan', function () {
    $arsip = ($this->buatAset)('PIKAT-ARSIP-001', ['is_active' => false]);

    $this->actingAs($this->toolman)
        ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'pikat-tidak-ada-999'])
        ->assertOk()
        ->assertExactJson([
            'ditemukan' => false,
            'inventory_number' => 'PIKAT-TIDAK-ADA-999',
            'baru_ditandai' => false,
        ]);

    $this->actingAs($this->toolman)
        ->postJson('/admin/aset/scan-tercatat', ['inventory_number' => 'PIKAT-ARSIP-001'])
        ->assertOk()
        ->assertExactJson([
            'ditemukan' => false,
            'inventory_number' => 'PIKAT-ARSIP-001',
            'baru_ditandai' => false,
        ]);

    expect($arsip->fresh()->labeled_at)->toBeNull();
});

it('menolak payload inventory_number kosong atau karakter tidak valid dengan 422', function () {
    $this->actingAs($this->toolman);

    foreach (['', '   ', "PIKAT-01\nDROP", 'https://contoh.id/aset?x=1'] as $tidakValid) {
        $this->postJson('/admin/aset/scan-tercatat', ['inventory_number' => $tidakValid])
            ->assertUnprocessable();
    }
});

/* 3. Keberadaan tombol/hook Scan QR pada MejaToolman, modal Tinjau, dan ManageAssets */

it('menampilkan tombol Scan QR dan modal scanner global di MejaToolman serta menyaring antrean dengan inventory_number', function () {
    $aset = ($this->buatAset)('PIKAT-SCAN-001');
    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($this->siswa, 'Praktik VLAN', now()->addHours(2), [$this->barang->id => 1]);
    $item = $pinjaman->items()->sole();
    $flow->approve($pinjaman, $this->toolman, [$item->id => $aset->id], now()->addHours(2));

    $respons = $this->actingAs($this->toolman)->get('/admin/meja')->assertOk();
    $html = $respons->getContent();

    expect($html)
        ->toContain('data-pikat-qr-trigger="meja-toolman"')
        ->toContain('data-pikat-qr-status="meja-toolman"')
        ->toContain('data-pikat-qr-modal')
        ->toContain('name="pikat-qr-scan"')
        ->toContain('data-endpoint="'.route('admin.aset.scan-tercatat', [], false).'"')
        ->not->toContain('—');

    $respons->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");

    Filament::setCurrentPanel('admin');
    Livewire::test(MejaToolman::class)
        ->set('cari', 'PIKAT-SCAN-001')
        ->assertSee('Siap Ambil');
});

it('menampilkan tombol Scan QR unit dan metadata kartu di modal Tinjau pengajuan alat, bukan permintaan bahan', function () {
    ($this->buatAset)('PIKAT-TNJ-001');
    ($this->buatAset)('PIKAT-TNJ-002');

    $pinjamanAlat = app(BorrowingWorkflow::class)->request(
        $this->siswa,
        'Praktik routing',
        now()->addHours(2),
        [$this->barang->id => 2],
    );

    $bahan = CatalogItem::factory()->create([
        'category_id' => $this->kategori->id,
        'name' => 'Konektor RJ45',
        'tracking_mode' => 'quantity',
        'unit' => 'bungkus',
        'is_consumable' => true,
        'is_returnable' => false,
        'max_per_request' => 10,
    ]);
    StockBalance::create(['catalog_item_id' => $bahan->id, 'unit' => 'bungkus']);
    $stok = app(StockService::class);
    DB::transaction(fn () => $stok->post($stok->lock([$bahan->id])->first(), StockMovementType::Initial, 20, null, ['source_reference' => 'AWAL']));

    $permintaanBahan = app(ConsumableWorkflow::class)->request(
        $this->siswa,
        'Krimping kabel',
        [$bahan->id => 4],
    );

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($pinjamanAlat))
        ->assertMountedActionModalSee('Scan QR unit')
        ->assertMountedActionModalSeeHtml('data-pikat-qr-trigger="tinjau-unit"')
        ->assertMountedActionModalSeeHtml('data-pikat-tinjau-usb')
        ->assertMountedActionModalSeeHtml('data-pikat-tinjau-field="unit_')
        ->assertMountedActionModalSeeHtml('data-pikat-tinjau-kuota="2"');

    Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($permintaanBahan))
        ->assertMountedActionModalDontSee('Scan QR unit')
        ->assertMountedActionModalDontSeeHtml('data-pikat-qr-trigger="tinjau-unit"');
});

it('menampilkan tombol header Scan QR pada ManageAssets untuk staf berhak', function () {
    Filament::setCurrentPanel('admin');

    foreach ([$this->toolman, $this->admin, $this->kaprog] as $petugas) {
        $this->flushSession();
        $this->actingAs($petugas);

        Livewire::test(ManageAssets::class)
            ->assertActionVisible('scanQr')
            ->assertSee('Scan QR')
            ->assertSeeHtml('data-pikat-qr-trigger="manage-assets"');
    }
});

it('tidak memuat modal maupun skrip QR scanner pada panel Siswa', function () {
    $html = $this->actingAs($this->siswa)->get('/siswa/katalog')->assertOk()->getContent();

    expect($html)
        ->not->toContain('data-pikat-qr-modal')
        ->not->toContain('name="pikat-qr-scan"')
        ->not->toContain('pikat-qr-pemicu')
        ->not->toContain('pikat-qr-scan');
});

/* 4. Bundling Vite lokal (zero CDN, lazy-loaded) */

it('membundel pikat-qr-scan secara lokal via Vite sebagai dynamic import lazy tanpa CDN eksternal', function () {
    $manifestPath = public_path('build/manifest.json');
    expect(is_file($manifestPath))->toBeTrue();

    $manifest = json_decode(file_get_contents($manifestPath), true);
    $pemicu = $manifest['resources/js/pikat-qr-pemicu.js'] ?? null;
    $scanner = $manifest['resources/js/pikat-qr-scan.js'] ?? null;

    expect($pemicu)->not->toBeNull()
        ->and($pemicu['dynamicImports'] ?? [])->toContain('resources/js/pikat-qr-scan.js')
        ->and($pemicu['imports'] ?? [])->not->toContain('resources/js/pikat-qr-scan.js')
        ->and($scanner)->not->toBeNull()
        ->and(is_file(public_path('build/'.$pemicu['file'])))->toBeTrue()
        ->and(is_file(public_path('build/'.$scanner['file'])))->toBeTrue();

    $isiPemicu = file_get_contents(resource_path('js/pikat-qr-pemicu.js'));
    $isiScanner = file_get_contents(resource_path('js/pikat-qr-scan.js'));

    expect($isiPemicu.$isiScanner)
        ->not->toContain('unpkg.com')
        ->not->toContain('jsdelivr.net')
        ->not->toContain('cdnjs.cloudflare.com')
        ->not->toContain('—');
});
