<?php

use App\Enums\BorrowingStatus;
use App\Enums\ComponentStatus;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\DemoRoom;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\LabelAsetService;
use App\Services\StockService;
use chillerlan\QRCode\QRCode;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Decode QR SVG (output chillerlan MARKUP_SVG) kembali ke string payload aslinya lewat GD. */
function bacaKodeQrStrukDariSvg(string $svg): string
{
    expect(preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $vb))->toBe(1);
    $ukuran = (int) $vb[1];
    $skala = 10;
    $gambar = imagecreatetruecolor($ukuran * $skala, $ukuran * $skala);
    $putih = imagecolorallocate($gambar, 255, 255, 255);
    $hitam = imagecolorallocate($gambar, 0, 0, 0);
    imagefilledrectangle($gambar, 0, 0, $ukuran * $skala, $ukuran * $skala, $putih);

    preg_match_all('/M(\d+)\s+(\d+)\s+h1\s+v1\s+h-1Z/', $svg, $modul, PREG_SET_ORDER);
    expect($modul)->not->toBeEmpty();

    foreach ($modul as $kotak) {
        $x = (int) $kotak[1] * $skala;
        $y = (int) $kotak[2] * $skala;
        imagefilledrectangle($gambar, $x, $y, $x + $skala - 1, $y + $skala - 1, $hitam);
    }

    ob_start();
    imagepng($gambar);
    $png = ob_get_clean();
    imagedestroy($gambar);

    return (string) (new QRCode)->readFromBlob($png);
}

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin TKJ']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Pak Kaprog']);
    $this->siswa = User::factory()->role(RoleName::Student)->create(['name' => 'Raka Pratama', 'class_name' => 'XI TKJ 1']);
    $this->guru = User::factory()->role(RoleName::Teacher)->create(['name' => 'Bu Guru']);

    $this->lokasi = Location::factory()->create(['name' => 'R. Toolman']);
    $this->lokasiLain = Location::factory()->create(['name' => 'Lab Jaringan 2']);
    $this->kategori = Category::factory()->create(['name' => 'Jaringan']);
    $this->tipe = AssetType::create(['category_id' => $this->kategori->id, 'name' => 'Router']);
    $this->barang = CatalogItem::create([
        'category_id' => $this->kategori->id,
        'type_id' => $this->tipe->id,
        'model' => 'hEX RB750Gr3',
        'is_borrowable' => true,
        'max_per_request' => 4,
    ]);

    $this->buatAset = fn (string $nomor, array $atribut = []): Asset => Asset::factory()
        ->for($this->barang, 'catalogItem')
        ->for($this->lokasi, 'location')
        ->create([
            'inventory_number' => $nomor,
            'condition_status' => ConditionStatus::Good,
            ...$atribut,
        ]);

    $this->buatPinjamanDisetujui = function (array $daftarAset, ?User $peminjam = null, string $tujuan = 'Praktik routing'): Borrowing {
        $flow = app(BorrowingWorkflow::class);
        $borrowing = $flow->request($peminjam ?? $this->siswa, $tujuan, now()->addHours(2), [$this->barang->id => count($daftarAset)]);
        $alokasi = [];

        foreach ($borrowing->items()->get() as $index => $item) {
            $alokasi[$item->id] = $daftarAset[$index]->id;
        }

        return $flow->approve($borrowing, $this->toolman, $alokasi, now()->addHours(2))->fresh();
    };
});

/* 1. Scan QR di MejaToolman membuka Card Aset Cepat untuk setiap status */

it('membuka Card Aset Cepat untuk status Siap diambil lalu CTA Serahkan barang membuka modal serah-terima tanpa mutasi otomatis saat scan', function () {
    $aset = ($this->buatAset)('PIKAT-P7-001');
    $pinjaman = ($this->buatPinjamanDisetujui)([$aset]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $komponen = Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'pikat-p7-001')
        ->assertSet('cari', 'PIKAT-P7-001')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('PIKAT-P7-001')
        ->assertMountedActionModalSee('R. Toolman')
        ->assertMountedActionModalSee('Raka Pratama')
        ->assertMountedActionModalSee('XI TKJ 1')
        ->assertMountedActionModalSee($pinjaman->transaction_number)
        ->assertMountedActionModalSee('Siap diambil')
        ->assertMountedActionModalSee('Serahkan barang');

    // Tidak ada mutasi status peminjaman otomatis saat scan.
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Approved);

    // Klik CTA utama pada Card Aset Cepat langsung membuka modal serah-terima eksisting.
    $komponen
        ->callMountedAction()
        ->assertActionMounted('serahkan')
        ->assertMountedActionModalSee('Serahkan barang')
        ->assertMountedActionModalSee($pinjaman->transaction_number)
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Barang diserahkan');

    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);
});

it('membuka Card Aset Cepat untuk status Sedang dipinjam lalu CTA Terima kembali membuka modal terima kembali', function () {
    $aset = ($this->buatAset)('PIKAT-P7-002');
    $pinjaman = ($this->buatPinjamanDisetujui)([$aset]);
    app(BorrowingWorkflow::class)->checkout($pinjaman, $this->toolman);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $komponen = Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-002')
        ->assertSet('cari', 'PIKAT-P7-002')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('Sedang dipinjam')
        ->assertMountedActionModalSee($pinjaman->transaction_number)
        ->assertMountedActionModalSee('Terima kembali');

    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);

    $komponen
        ->callMountedAction()
        ->assertActionMounted('terima')
        ->assertMountedActionModalSee('Terima kembali')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Barang diterima');

    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::ReturnReceived);
});

it('membuka Card Aset Cepat untuk status Menunggu pemeriksaan lalu CTA Periksa barang membuka modal periksa dengan unit terpindai terpilih', function () {
    $unitA = ($this->buatAset)('PIKAT-P7-003A');
    $unitB = ($this->buatAset)('PIKAT-P7-003B');
    $pinjaman = ($this->buatPinjamanDisetujui)([$unitA, $unitB]);
    $flow = app(BorrowingWorkflow::class);
    $flow->checkout($pinjaman, $this->toolman);
    $flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());

    $itemB = $pinjaman->items()->where('asset_id', $unitB->id)->sole();

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-003B')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('Menunggu pemeriksaan')
        ->assertMountedActionModalSee('Periksa barang')
        ->callMountedAction()
        ->assertActionMounted('periksa')
        ->assertMountedActionModalSee('Periksa barang')
        ->assertSchemaStateSet(['item' => $itemB->id], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Pemeriksaan selesai');

    expect($unitB->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($unitA->fresh()->operational_status)->toBe(OperationalStatus::PendingInspection);
});

it('membuka Card Aset Cepat untuk unit menunggu pemeriksaan dengan kelengkapan tertahan dan mengarahkan ke modal Kelengkapan', function () {
    $barangKelengkapan = CatalogItem::create([
        'category_id' => $this->kategori->id,
        'type_id' => $this->tipe->id,
        'model' => 'Router Dengan Adaptor',
        'is_borrowable' => true,
        'max_per_request' => 2,
        'kelengkapan' => [['nama' => 'Adaptor', 'jumlah' => 1]],
    ]);
    $aset = Asset::factory()->for($barangKelengkapan, 'catalogItem')->for($this->lokasi, 'location')->create([
        'inventory_number' => 'PIKAT-P7-003K',
        'condition_status' => ConditionStatus::Good,
    ]);

    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($this->siswa, 'Praktik', now()->addHours(2), [$barangKelengkapan->id => 1]);
    $item = $pinjaman->items()->sole();
    $flow->approve($pinjaman, $this->toolman, [$item->id => $aset->id], now()->addHours(2));
    $flow->checkout($pinjaman, $this->toolman, null, [$item->id => [['nama' => 'Adaptor', 'jumlah' => 1]]]);
    $komponen = $item->components()->sole();
    $flow->receive($pinjaman, $this->toolman, [$item->id], [$komponen->id => ['status' => ComponentStatus::PendingVerification->value, 'kembali' => 0]]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-003K')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('Menunggu pemeriksaan')
        ->assertMountedActionModalSee('Selesaikan kelengkapan')
        ->callMountedAction()
        ->assertActionMounted('kelengkapan')
        ->assertMountedActionModalSee('Selesaikan kelengkapan');
});

it('membuka Card Aset Cepat untuk status Perlu verifikasi lalu CTA Verifikasi aset membuka modal verifikasi', function () {
    $aset = ($this->buatAset)('PIKAT-P7-004', [
        'condition_status' => ConditionStatus::Unknown,
        'needs_verification' => true,
    ]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-004')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('Perlu verifikasi')
        ->assertMountedActionModalSee('Verifikasi aset')
        ->callMountedAction()
        ->assertActionMounted('verifikasi')
        ->assertMountedActionModalSee('Verifikasi PIKAT-P7-004')
        ->fillForm(['condition' => ConditionStatus::Good->value])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Aset diverifikasi');

    expect($aset->fresh()->needs_verification)->toBeFalse()
        ->and($aset->fresh()->condition_status)->toBe(ConditionStatus::Good);
});

it('membuka Card Aset Cepat untuk aset Tersedia dengan status Tersedia di rak dan tombol sekunder Lihat detail aset serta Cetak ulang label', function () {
    $aset = ($this->buatAset)('PIKAT-P7-005');
    app(LabelAsetService::class)->tandaiTerpasang($aset, $this->toolman);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-005')
        ->assertActionMounted('kartuAsetCepat')
        ->assertMountedActionModalSee('PIKAT-P7-005')
        ->assertMountedActionModalSee('Tersedia di rak')
        ->assertMountedActionModalSee('Sudah berlabel')
        ->assertMountedActionModalSee('Lihat detail aset')
        ->assertMountedActionModalSee('Cetak ulang label')
        ->assertMountedActionModalSeeHtml(route('admin.aset.cetak-label', ['ids' => $aset->id]));
});

it('tidak membuka modal kosong di MejaToolman bila kode QR tidak ditemukan atau aset diarsipkan', function () {
    ($this->buatAset)('PIKAT-P7-ARSIP', ['is_active' => false]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-TIDAK-ADA-999')
        ->assertSet('cari', 'PIKAT-TIDAK-ADA-999')
        ->assertActionNotMounted('kartuAsetCepat');

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', 'PIKAT-P7-ARSIP')
        ->assertSet('cari', 'PIKAT-P7-ARSIP')
        ->assertActionNotMounted('kartuAsetCepat');
});

/* 2. Scan QR di ManageAssets langsung membuka modal Detail */

it('membuka modal Detail aset langsung saat scan QR cocok 1 aset aktif di ManageAssets dan mengabaikan kode tidak ditemukan', function () {
    $aset = ($this->buatAset)('PIKAT-DET-001', ['location_id' => $this->lokasiLain->id]);
    ($this->buatAset)('PIKAT-DET-ARSIP', ['is_active' => false]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(ManageAssets::class)
        ->set('activeTab', 'lokasi-'.$this->lokasi->id)
        ->call('bukaDetailDariScan', 'pikat-det-001')
        ->assertSet('tableSearch', 'PIKAT-DET-001')
        ->assertSet('activeTab', 'semua')
        ->assertActionMounted(TestAction::make('detail')->table($aset))
        ->assertMountedActionModalSee('PIKAT-DET-001')
        ->assertMountedActionModalSee('Belum berlabel');

    Livewire::test(ManageAssets::class)
        ->call('bukaDetailDariScan', 'PIKAT-DET-ARSIP')
        ->assertSet('tableSearch', 'PIKAT-DET-ARSIP')
        ->assertActionNotMounted(TestAction::make('detail')->table($aset));
});

/* 3. Otorisasi & Keamanan Rute Cetak Struk */

it('mengatur otorisasi GET /admin/peminjaman/{borrowing}/struk: tolak tamu, Siswa, Guru, arsip, wajib ganti sandi; izinkan Toolman, Kaprog, Admin dengan CSP ketat', function () {
    $aset = ($this->buatAset)('PIKAT-STR-001');
    $pinjamanSiswa = ($this->buatPinjamanDisetujui)([$aset], $this->siswa);

    $asetGuru = ($this->buatAset)('PIKAT-STR-002');
    $pinjamanGuru = ($this->buatPinjamanDisetujui)([$asetGuru], $this->guru);

    $urlSiswa = route('admin.peminjaman.struk', $pinjamanSiswa);
    $urlGuru = route('admin.peminjaman.struk', $pinjamanGuru);

    $this->get($urlSiswa)->assertRedirect('/siswa/login');

    $arsip = User::factory()->role(RoleName::Toolman)->inactive()->create();
    $wajibGanti = User::factory()->role(RoleName::Toolman)->create();
    $wajibGanti->forceFill(['must_change_password' => true])->save();

    foreach ([[$this->siswa, $urlSiswa], [$this->guru, $urlGuru], [$arsip, $urlSiswa], [$wajibGanti, $urlSiswa]] as [$pengguna, $url]) {
        $this->flushSession();
        $this->actingAs($pengguna)->get($url)->assertForbidden();
    }

    foreach ([$this->toolman, $this->kaprog, $this->admin] as $petugas) {
        $this->flushSession();
        $respons = $this->actingAs($petugas)->get($urlSiswa)->assertOk();
        $csp = (string) $respons->headers->get('Content-Security-Policy');

        expect($csp)
            ->toContain("frame-ancestors 'none'")
            ->toContain("script-src 'self'")
            ->toContain("style-src 'self'")
            ->not->toContain('unsafe-inline');

        $respons->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        expect((string) $respons->headers->get('Cache-Control'))->toContain('no-store');
    }
});

/* 4. Render 3 Mode Struk (A5, Thermal 58mm, Thermal 80mm), QR SVG Mentah, XSS, & Zero Em Dash */

it('merender struk peminjaman alat dalam mode a5, thermal58, thermal80, fallback format tidak valid ke a5, QR transaksi mentah, paraf khusus a5, dan escape XSS', function () {
    $siswaXss = User::factory()->role(RoleName::Student)->create([
        'name' => 'Budi <script>alert(1)</script>',
        'class_name' => 'XII TKJ <b>2</b>',
    ]);
    $barangKelengkapan = CatalogItem::create([
        'category_id' => $this->kategori->id,
        'type_id' => $this->tipe->id,
        'model' => 'Mikrotik RB941',
        'is_borrowable' => true,
        'max_per_request' => 2,
        'kelengkapan' => [['nama' => 'Adaptor 5V', 'jumlah' => 1]],
    ]);
    $aset = Asset::factory()->for($barangKelengkapan, 'catalogItem')->for($this->lokasi, 'location')->create([
        'inventory_number' => 'PIKAT-STR-010',
        'condition_status' => ConditionStatus::Good,
    ]);

    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($siswaXss, 'Praktik <b>VLAN</b>', now()->addHours(2), [$barangKelengkapan->id => 1]);
    $item = $pinjaman->items()->sole();
    $flow->approve($pinjaman, $this->toolman, [$item->id => $aset->id], now()->addHours(2));
    $flow->checkout($pinjaman, $this->admin, 'Cek <img src=x onerror=alert(1)>', [$item->id => [['nama' => 'Adaptor 5V', 'jumlah' => 1]]]);

    // Mode default & invalid jatuh ke a5
    foreach ([
        route('admin.peminjaman.struk', $pinjaman),
        route('admin.peminjaman.struk', ['borrowing' => $pinjaman, 'format' => 'a5']),
        route('admin.peminjaman.struk', ['borrowing' => $pinjaman, 'format' => 'tidak-valid']),
    ] as $urlA5) {
        $html = $this->actingAs($this->toolman)->get($urlA5)->assertOk()->getContent();

        expect($html)
            ->toContain('PIKAT · Lab TJKT SMKN 1 Katapang')
            ->toContain('Bukti Peminjaman Alat')
            ->toContain($pinjaman->transaction_number)
            ->toContain('PIKAT-STR-010')
            ->toContain('1 Adaptor 5V')
            ->toContain('Admin TKJ')
            ->toContain('pikat-struk-a5.css')
            ->toContain('data-format-struk="a5"')
            ->toContain('data-blok-paraf')
            ->toContain('Peminjam')
            ->toContain('Toolman')
            ->toContain('Budi &lt;script&gt;alert(1)&lt;/script&gt;')
            ->toContain('XII TKJ &lt;b&gt;2&lt;/b&gt;')
            ->toContain('Praktik &lt;b&gt;VLAN&lt;/b&gt;')
            ->toContain('Cek &lt;img src=x onerror=alert(1)&gt;')
            ->not->toContain('<script>alert(1)</script>')
            ->not->toContain('onclick=')
            ->not->toContain('style=')
            ->not->toContain('—');

        expect(preg_match('/<svg\b[^>]*class="[^"]*qr-svg[^"]*"[^>]*>.*?<\/svg>/s', $html, $cocokSvg))->toBe(1);
        $isiQr = bacaKodeQrStrukDariSvg($cocokSvg[0]);
        expect($isiQr)->toBe($pinjaman->transaction_number)
            ->and($isiQr)->not->toContain('http://')
            ->and($isiQr)->not->toContain('https://');
    }

    // Mode thermal58 & thermal80 tanpa blok paraf A5
    foreach (['thermal58', 'thermal80'] as $mode) {
        $html = $this->actingAs($this->toolman)
            ->get(route('admin.peminjaman.struk', ['borrowing' => $pinjaman, 'format' => $mode]))
            ->assertOk()
            ->getContent();

        expect($html)
            ->toContain('PIKAT · Lab TJKT SMKN 1 Katapang')
            ->toContain('Bukti Peminjaman Alat')
            ->toContain($pinjaman->transaction_number)
            ->toContain("pikat-struk-{$mode}.css")
            ->toContain("data-format-struk=\"{$mode}\"")
            ->not->toContain('data-blok-paraf')
            ->not->toContain('style=')
            ->not->toContain('—');
    }
});

it('merender struk permintaan bahan habis pakai dengan judul Bukti Permintaan Bahan beserta jumlah dan satuan', function () {
    $bahan = CatalogItem::factory()->create([
        'category_id' => $this->kategori->id,
        'name' => 'Konektor RJ45 Cat6',
        'tracking_mode' => 'quantity',
        'unit' => 'bungkus',
        'is_consumable' => true,
        'is_returnable' => false,
        'max_per_request' => 10,
    ]);
    StockBalance::create(['catalog_item_id' => $bahan->id, 'unit' => 'bungkus']);
    $stok = app(StockService::class);
    DB::transaction(fn () => $stok->post($stok->lock([$bahan->id])->first(), StockMovementType::Initial, 20, null, ['source_reference' => 'AWAL']));

    $flow = app(ConsumableWorkflow::class);
    $permintaan = $flow->request($this->siswa, 'Krimping kabel LAN', [$bahan->id => 3]);
    $item = $permintaan->items()->sole();
    $flow->approve($permintaan, $this->toolman, [$item->id => 3]);
    $flow->handover($permintaan, $this->toolman, 'Sudah diserahkan lengkap');

    $html = $this->actingAs($this->toolman)
        ->get(route('admin.peminjaman.struk', ['borrowing' => $permintaan, 'format' => 'a5']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Bukti Permintaan Bahan')
        ->toContain($permintaan->transaction_number)
        ->toContain('Konektor RJ45 Cat6')
        ->toContain('3 bungkus')
        ->toContain('Sudah diserahkan lengkap')
        ->not->toContain('—');

    expect(preg_match('/<svg\b[^>]*class="[^"]*qr-svg[^"]*"[^>]*>.*?<\/svg>/s', $html, $cocokSvg))->toBe(1);
    expect(bacaKodeQrStrukDariSvg($cocokSvg[0]))->toBe($permintaan->transaction_number);
});

/* 5. Titik Akses UI Struk (ViewBorrowing & MejaToolman) */

it('menampilkan tombol Cetak struk pada header ViewBorrowing hanya untuk status pasca-persetujuan', function () {
    $aset = ($this->buatAset)('PIKAT-UI-001');
    $flow = app(BorrowingWorkflow::class);

    $menunggu = $flow->request($this->siswa, 'Belum disetujui', now()->addHours(2), [$this->barang->id => 1]);
    $ditolak = $flow->request($this->siswa, 'Akan ditolak', now()->addHours(2), [$this->barang->id => 1]);
    $flow->reject($ditolak, $this->toolman, 'Stok habis');

    $disetujui = ($this->buatPinjamanDisetujui)([$aset]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(ViewBorrowing::class, ['record' => $menunggu->id])
        ->assertActionHidden('cetakStruk');

    Livewire::test(ViewBorrowing::class, ['record' => $ditolak->id])
        ->assertActionHidden('cetakStruk');

    Livewire::test(ViewBorrowing::class, ['record' => $disetujui->id])
        ->assertActionVisible('cetakStruk')
        ->assertActionHasUrl('cetakStruk', route('admin.peminjaman.struk', $disetujui));

    $flow->checkout($disetujui, $this->toolman);

    Livewire::test(ViewBorrowing::class, ['record' => $disetujui->id])
        ->assertActionVisible('cetakStruk');
});

it('menyembunyikan tombol Struk pada baris AntreanSiapDiambil dan AntreanDipinjam agar fokus struk di sisi siswa', function () {
    $asetSiap = ($this->buatAset)('PIKAT-UI-002');
    $siap = ($this->buatPinjamanDisetujui)([$asetSiap]);

    $asetPinjam = ($this->buatAset)('PIKAT-UI-003');
    $dipinjam = ($this->buatPinjamanDisetujui)([$asetPinjam]);
    app(BorrowingWorkflow::class)->checkout($dipinjam, $this->toolman);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanSiapDiambil::class)
        ->assertTableActionDoesNotExist('struk');

    Livewire::test(AntreanDipinjam::class)
        ->assertTableActionDoesNotExist('struk');
});

/* 6. Revisi P7b: Konfigurasi Kiosk Struk */

it('menyediakan konfigurasi kiosk_struk_aktif bawaan false, kiosk_struk_format bawaan a5 dengan fallback aman, dan kiosk_auto_print bawaan false', function () {
    $repo = Env::getRepository();
    $aktifAsli = $repo->get('PIKAT_KIOSK_STRUK');
    $formatAsli = $repo->get('PIKAT_KIOSK_STRUK_FORMAT');
    $autoAsli = $repo->get('PIKAT_KIOSK_AUTO_PRINT');

    try {
        $repo->clear('PIKAT_KIOSK_STRUK');
        $repo->clear('PIKAT_KIOSK_STRUK_FORMAT');
        $repo->clear('PIKAT_KIOSK_AUTO_PRINT');
        $bawaan = require config_path('pikat.php');

        $repo->set('PIKAT_KIOSK_STRUK', 'true');
        $repo->set('PIKAT_KIOSK_STRUK_FORMAT', 'thermal58');
        $repo->set('PIKAT_KIOSK_AUTO_PRINT', 'true');
        $kustom = require config_path('pikat.php');

        $repo->set('PIKAT_KIOSK_STRUK', 'false');
        $repo->set('PIKAT_KIOSK_STRUK_FORMAT', 'tidak-sah');
        $repo->set('PIKAT_KIOSK_AUTO_PRINT', 'false');
        $tidakSah = require config_path('pikat.php');
    } finally {
        $aktifAsli === null ? $repo->clear('PIKAT_KIOSK_STRUK') : $repo->set('PIKAT_KIOSK_STRUK', $aktifAsli);
        $formatAsli === null ? $repo->clear('PIKAT_KIOSK_STRUK_FORMAT') : $repo->set('PIKAT_KIOSK_STRUK_FORMAT', $formatAsli);
        $autoAsli === null ? $repo->clear('PIKAT_KIOSK_AUTO_PRINT') : $repo->set('PIKAT_KIOSK_AUTO_PRINT', $autoAsli);
    }

    expect($bawaan['kiosk_struk_aktif'])->toBeFalse()
        ->and($bawaan['kiosk_struk_format'])->toBe('a5')
        ->and($bawaan['kiosk_auto_print'])->toBeFalse()
        ->and($kustom['kiosk_struk_aktif'])->toBeTrue()
        ->and($kustom['kiosk_struk_format'])->toBe('thermal58')
        ->and($kustom['kiosk_auto_print'])->toBeTrue()
        ->and($tidakSah['kiosk_struk_aktif'])->toBeFalse()
        ->and($tidakSah['kiosk_struk_format'])->toBe('a5')
        ->and($tidakSah['kiosk_auto_print'])->toBeFalse();
});

it('mematikan rute struk siswa (404) serta menyembunyikan tombol Cetak struk di Konfirmasi ATM dan PinjamanSaya saat kiosk_struk_aktif false', function () {
    ($this->buatAset)('PIKAT-OFF-001');
    $this->siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();

    config()->set('pikat.kiosk_struk_aktif', false);
    config()->set('pikat.kiosk_auto_print', true);

    Filament::setCurrentPanel('student');
    $this->actingAs($this->siswa);

    $besok = now('Asia/Jakarta')->addDay()->format('Y-m-d H:i');

    $halaman = Livewire::test(Katalog::class)
        ->call('tambah', $this->barang->id)
        ->callAction('ajukan', [
            'purpose' => 'Praktik tanpa struk',
            'requested_due_at' => $besok,
        ])
        ->assertHasNoFormErrors();

    $pinjaman = Borrowing::latest('id')->firstOrFail();

    $halaman
        ->assertSet('konfirmasiAtm.url_struk', null)
        ->assertSet('konfirmasiAtm.auto_print', false)
        ->assertDontSee('Cetak struk')
        ->assertDontSeeHtml('data-atm-cetak-struk')
        ->assertDontSeeHtml('pikat-atm-iframe-cetak');

    $this->actingAs($this->siswa)
        ->get(route('siswa.peminjaman.struk', $pinjaman))
        ->assertNotFound();

    Livewire::test(PinjamanSaya::class)
        ->assertSee($pinjaman->transaction_number)
        ->assertDontSee('Cetak struk')
        ->assertDontSeeHtml(route('siswa.peminjaman.struk', $pinjaman));
});

/* 7. Revisi P7b: Rute Struk Khusus Sisi Siswa (Otorisasi Kepemilikan & Render A6) */

it('menegakkan otorisasi kepemilikan ketat pada GET /siswa/peminjaman/{borrowing}/struk dengan CSP ketat', function () {
    config()->set('pikat.kiosk_struk_aktif', true);
    ($this->buatAset)('PIKAT-SSW-001');
    ($this->buatAset)('PIKAT-SSW-002');
    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($this->siswa, 'Praktik VLAN', now()->addHours(2), [$this->barang->id => 1]);
    $url = route('siswa.peminjaman.struk', $pinjaman);

    $this->get($url)->assertRedirect('/siswa/login');

    $siswaLain = User::factory()->role(RoleName::Student)->create(['name' => 'Siswa Lain', 'class_name' => 'XI TKJ 2']);
    $arsip = User::factory()->role(RoleName::Student)->inactive()->create();
    $wajibGanti = User::factory()->role(RoleName::Student)->create();
    $wajibGanti->forceFill(['must_change_password' => true])->save();
    $pinjamanWajibGanti = $flow->request($wajibGanti, 'Praktik', now()->addHours(2), [$this->barang->id => 1]);

    // Siswa lain, guru lain, toolman non-pemilik, dan akun arsip wajib ditolak 403.
    foreach ([$siswaLain, $this->guru, $this->toolman, $this->admin, $arsip] as $bukanPemilik) {
        $this->flushSession();
        $this->actingAs($bukanPemilik)->get($url)->assertForbidden();
    }

    // Pemilik yang masih wajib ganti sandi juga ditolak 403.
    $this->flushSession();
    $this->actingAs($wajibGanti)
        ->get(route('siswa.peminjaman.struk', $pinjamanWajibGanti))
        ->assertForbidden();

    // Pemilik sah mendapat 200 OK dengan CSP ketat & Cache-Control private, no-store.
    $this->flushSession();
    $respons = $this->actingAs($this->siswa)->get($url)->assertOk();
    $csp = (string) $respons->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("frame-ancestors 'self'")
        ->toContain("script-src 'self'")
        ->toContain("style-src 'self'")
        ->not->toContain('unsafe-inline');

    $respons->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $respons->headers->get('Cache-Control'))->toContain('no-store');
});

it('merender struk siswa format a5 landscape (default), a6, thermal58, thermal80, auto=1, QR kode PJM mentah, escape XSS, dan tanpa em dash', function () {
    config()->set('pikat.kiosk_struk_aktif', true);
    ($this->buatAset)('PIKAT-SSW-010');
    ($this->buatAset)('PIKAT-SSW-011');
    $siswaXss = User::factory()->role(RoleName::Student)->create([
        'name' => 'Siti <script>alert(2)</script>',
        'class_name' => 'XI TKJ <b>3</b>',
    ]);
    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($siswaXss, 'Uji <i>routing</i>', now()->addHours(2), [$this->barang->id => 2]);

    // Default mengikuti config('pikat.kiosk_struk_format') = a5 (A5 landscape), termasuk untuk status Menunggu persetujuan.
    config(['pikat.kiosk_struk_format' => 'a5']);
    $htmlA5 = $this->actingAs($siswaXss)
        ->get(route('siswa.peminjaman.struk', ['borrowing' => $pinjaman, 'auto' => 1]))
        ->assertOk()
        ->getContent();

    expect($htmlA5)
        ->toContain('PIKAT · Lab TJKT SMKN 1 Katapang')
        ->toContain('Struk Antrean Peminjaman')
        ->toContain($pinjaman->transaction_number)
        ->toContain('Serahkan struk ini ke meja Toolman')
        ->toContain('pikat-struk-a5.css')
        ->toContain('data-format-struk="a5"')
        ->toContain('data-auto-print="1"')
        ->toContain('pikat-struk-grid')
        ->toContain('2x')
        ->toContain('Siti &lt;script&gt;alert(2)&lt;/script&gt;')
        ->toContain('XI TKJ &lt;b&gt;3&lt;/b&gt;')
        ->toContain('Uji &lt;i&gt;routing&lt;/i&gt;')
        ->not->toContain('<script>alert(2)</script>')
        ->not->toContain('onclick=')
        ->not->toContain('style=')
        ->not->toContain('—');

    expect(preg_match('/<svg\b[^>]*class="[^"]*qr-svg[^"]*"[^>]*>.*?<\/svg>/s', $htmlA5, $cocokSvg))->toBe(1);
    expect(bacaKodeQrStrukDariSvg($cocokSvg[0]))->toBe($pinjaman->transaction_number);

    // Pastikan stylesheet @page A5 landscape & A6 memiliki margin aman inkjet.
    expect(file_get_contents(public_path('css/pikat-struk-a5.css')))
        ->toContain('A5 landscape')
        ->toContain('margin: 10mm 12mm');
    expect(file_get_contents(public_path('css/pikat-struk-a6.css')))
        ->toContain('A6 portrait')
        ->toContain('margin: 10mm');

    foreach (['a6', 'thermal58', 'thermal80'] as $mode) {
        $html = $this->actingAs($siswaXss)
            ->get(route('siswa.peminjaman.struk', ['borrowing' => $pinjaman, 'format' => $mode]))
            ->assertOk()
            ->getContent();

        expect($html)
            ->toContain("pikat-struk-{$mode}.css")
            ->toContain("data-format-struk=\"{$mode}\"")
            ->toContain('data-auto-print="0"')
            ->not->toContain('—');
    }

    // Permintaan bahan habis pakai menampilkan judul Struk Permintaan Bahan beserta jumlah dan satuan.
    $bahan = CatalogItem::factory()->create([
        'category_id' => $this->kategori->id,
        'name' => 'Konektor RJ45',
        'tracking_mode' => 'quantity',
        'unit' => 'buah',
        'is_consumable' => true,
        'is_returnable' => false,
        'max_per_request' => 10,
    ]);
    StockBalance::create(['catalog_item_id' => $bahan->id, 'unit' => 'buah']);
    $stok = app(StockService::class);
    DB::transaction(fn () => $stok->post($stok->lock([$bahan->id])->first(), StockMovementType::Initial, 20, null, ['source_reference' => 'AWAL-P7B']));

    $permintaan = app(ConsumableWorkflow::class)->request($this->siswa, 'Praktik krimping', [$bahan->id => 4]);

    $this->flushSession();
    $htmlBahan = $this->actingAs($this->siswa)
        ->get(route('siswa.peminjaman.struk', $permintaan))
        ->assertOk()
        ->getContent();

    expect($htmlBahan)
        ->toContain('Struk Permintaan Bahan')
        ->toContain($permintaan->transaction_number)
        ->toContain('Konektor RJ45')
        ->toContain('4 buah')
        ->toContain('Serahkan struk ini ke meja Toolman')
        ->not->toContain('—');
});

/* 8. Revisi P7b: Layar Konfirmasi ATM & PinjamanSaya */

it('menampilkan tombol Cetak struk dan penjeda timer cetak di layar Konfirmasi ATM serta mematikan auto_print di ruang demo', function () {
    ($this->buatAset)('PIKAT-ATM-001');
    ($this->buatAset)('PIKAT-ATM-002');
    $this->siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();

    config()->set('pikat.kiosk_struk_aktif', true);
    config(['pikat.kiosk_auto_print' => true]);

    Filament::setCurrentPanel('student');
    $this->actingAs($this->siswa);

    $besok = now('Asia/Jakarta')->addDay()->format('Y-m-d H:i');

    $halaman = Livewire::test(Katalog::class)
        ->call('tambah', $this->barang->id)
        ->callAction('ajukan', [
            'purpose' => 'Praktik jaringan',
            'requested_due_at' => $besok,
        ])
        ->assertHasNoFormErrors();

    $pinjaman = Borrowing::latest('id')->firstOrFail();
    $urlStruk = route('siswa.peminjaman.struk', ['borrowing' => $pinjaman, 'auto' => 1]);

    $halaman
        ->assertSet('konfirmasiAtm.id', $pinjaman->id)
        ->assertSet('konfirmasiAtm.url_struk', $urlStruk)
        ->assertSet('konfirmasiAtm.auto_print', true)
        ->assertSee('Cetak struk')
        ->assertSeeHtml('data-atm-cetak-struk')
        ->assertSeeHtml('sedangCetak')
        ->assertSeeHtml('pikat-atm-iframe-cetak')
        ->assertDontSee('—');

    // Akun ruang demo tidak memicu auto_print otomatis.
    $ruang = DemoRoom::create([
        'kode' => 'P7BDEMO',
        'created_at' => now(),
        'last_active_at' => now(),
    ]);
    $siswaDemo = User::factory()->create([
        'demo_room_id' => $ruang->id,
        'pengenalan_dilihat_at' => now(),
    ]);

    $this->actingAs($siswaDemo);
    Livewire::test(Katalog::class)
        ->call('tambah', $this->barang->id)
        ->callAction('ajukan', [
            'purpose' => 'Uji demo',
            'requested_due_at' => $besok,
        ])
        ->assertHasNoFormErrors()
        ->assertSet('konfirmasiAtm.auto_print', false)
        ->assertSee('Cetak struk');

    // Halaman PinjamanSaya memuat tautan ringan Cetak struk untuk transaksi aktif.
    $this->actingAs($this->siswa);
    Livewire::test(PinjamanSaya::class)
        ->assertSee('Cetak struk')
        ->assertSeeHtml(route('siswa.peminjaman.struk', $pinjaman));
});

/* 9. Revisi P7b: Scan QR Kode Transaksi (PJM-...) di MejaToolman */

it('membuka modal Tinjau pengajuan, Serahkan barang, atau Terima kembali langsung saat scan QR PJM di MejaToolman', function () {
    $aset1 = ($this->buatAset)('PIKAT-PJM-001');
    $aset2 = ($this->buatAset)('PIKAT-PJM-002');
    $aset3 = ($this->buatAset)('PIKAT-PJM-003');
    $flow = app(BorrowingWorkflow::class);

    // 1. Menunggu persetujuan -> langsung buka Tinjau pengajuan
    $menunggu = $flow->request($this->siswa, 'Praktik mikrotik', now()->addHours(2), [$this->barang->id => 1]);

    // 2. Siap diambil -> langsung buka Serahkan barang
    $siap = ($this->buatPinjamanDisetujui)([$aset1]);

    // 3. Sedang dipinjam -> langsung buka Terima kembali
    $dipinjam = ($this->buatPinjamanDisetujui)([$aset2]);
    $flow->checkout($dipinjam, $this->toolman);

    // 4. Ditolak -> tampilkan status di umpan balik tanpa modal dan tanpa error
    $ditolak = $flow->request($this->siswa, 'Batal', now()->addHours(2), [$this->barang->id => 1]);
    $flow->reject($ditolak, $this->toolman, 'Stok penuh');

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', strtolower($menunggu->transaction_number))
        ->assertSet('cari', $menunggu->transaction_number)
        ->assertActionMounted('tinjau')
        ->assertMountedActionModalSee('Tinjau pengajuan')
        ->assertMountedActionModalSee($menunggu->transaction_number)
        ->assertMountedActionModalSee('Scan QR unit');

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', $siap->transaction_number)
        ->assertSet('cari', $siap->transaction_number)
        ->assertActionMounted('serahkan')
        ->assertMountedActionModalSee('Serahkan barang')
        ->assertMountedActionModalSee($siap->transaction_number);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', $dipinjam->transaction_number)
        ->assertSet('cari', $dipinjam->transaction_number)
        ->assertActionMounted('terima')
        ->assertMountedActionModalSee('Terima kembali')
        ->assertMountedActionModalSee($dipinjam->transaction_number);

    Livewire::test(MejaToolman::class)
        ->call('bukaKartuScan', $ditolak->transaction_number)
        ->assertSet('cari', $ditolak->transaction_number)
        ->assertActionNotMounted('tinjau')
        ->assertActionNotMounted('serahkan')
        ->assertActionNotMounted('terima')
        ->assertActionNotMounted('kartuAsetCepat');
});
