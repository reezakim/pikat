<?php

use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\LabelAsetService;
use App\Support\QrLabelGenerator;
use chillerlan\QRCode\QRCode;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Decode QR SVG (output chillerlan MARKUP_SVG) kembali ke string payload aslinya lewat GD. */
function bacaIsiQrDariSvg(string $svg): string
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

    $this->sampaiPeriksa = function (array $asetDipilih): Borrowing {
        $flow = app(BorrowingWorkflow::class);
        $pinjaman = $flow->request($this->siswa, 'Praktik jaringan', now()->addHours(3), [$this->barang->id => count($asetDipilih)]);
        $alokasi = [];
        foreach ($pinjaman->items()->orderBy('id')->get()->values() as $i => $item) {
            $alokasi[$item->id] = $asetDipilih[$i]->id;
        }
        $flow->approve($pinjaman, $this->toolman, $alokasi, now()->addHours(3));
        $flow->checkout($pinjaman->fresh(), $this->toolman);
        $itemIds = $pinjaman->items()->orderBy('id')->pluck('id')->all();
        $flow->receive($pinjaman->fresh(), $this->toolman, $itemIds);

        return $pinjaman->fresh();
    };
});

/* 1. Database, Model, & LabelAsetService */

it('menambah kolom label_queued_at dan labeled_at pada tabel assets dan menjaganya di luar fillable', function () {
    expect(Schema::hasColumns('assets', ['label_queued_at', 'labeled_at']))->toBeTrue();

    $percobaan = new Asset([
        'inventory_number' => 'PIKAT-TES-001',
        'label_queued_at' => now(),
        'labeled_at' => now(),
    ]);

    expect($percobaan->label_queued_at)->toBeNull()
        ->and($percobaan->labeled_at)->toBeNull()
        ->and($percobaan->getFillable())->not->toContain('label_queued_at')
        ->and($percobaan->getFillable())->not->toContain('labeled_at');
});

it('mengelola antrean dan status pemasangan label melalui LabelAsetService serta mencatat audit log', function () {
    $layanan = app(LabelAsetService::class);
    $a1 = ($this->buatAset)('PIKAT-ALA-001');
    $a2 = ($this->buatAset)('PIKAT-ALA-002');

    // Masukkan antrean (single Asset & Collection)
    expect($layanan->masukkanAntrean($a1, $this->toolman))->toBe(1)
        ->and($a1->fresh()->label_queued_at)->not->toBeNull()
        ->and($a1->fresh()->labeled_at)->toBeNull();

    expect($layanan->masukkanAntrean(collect([$a1, $a2]), $this->admin))->toBe(2)
        ->and($a2->fresh()->label_queued_at)->not->toBeNull();

    // Keluarkan dari antrean
    expect($layanan->keluarkanDariAntrean($a2, $this->kaprog))->toBe(1)
        ->and($a2->fresh()->label_queued_at)->toBeNull()
        // Aset yang tidak antre tidak dihitung ulang
        ->and($layanan->keluarkanDariAntrean($a2, $this->kaprog))->toBe(0);

    // Tandai terpasang: set labeled_at & kosongkan label_queued_at
    expect($layanan->tandaiTerpasang(collect([$a1, $a2]), $this->toolman))->toBe(2)
        ->and($a1->fresh()->labeled_at)->not->toBeNull()
        ->and($a1->fresh()->label_queued_at)->toBeNull()
        ->and($a2->fresh()->labeled_at)->not->toBeNull()
        ->and($a2->fresh()->label_queued_at)->toBeNull();

    expect(AuditLog::where('action', 'asset.label_queued')->count())->toBeGreaterThanOrEqual(2)
        ->and(AuditLog::where('action', 'asset.label_unqueued')->count())->toBe(1)
        ->and(AuditLog::where('action', 'asset.labeled')->count())->toBe(2);
});

it('menolak siswa, guru, dan akun arsip saat memanggil LabelAsetService', function () {
    $layanan = app(LabelAsetService::class);
    $aset = ($this->buatAset)('PIKAT-ALA-010');
    $arsip = User::factory()->role(RoleName::Toolman)->inactive()->create();

    foreach ([$this->siswa, $this->guru, $arsip] as $pelaku) {
        expect(fn () => $layanan->masukkanAntrean($aset, $pelaku))->toThrow(AuthorizationException::class)
            ->and(fn () => $layanan->keluarkanDariAntrean($aset, $pelaku))->toThrow(AuthorizationException::class)
            ->and(fn () => $layanan->tandaiTerpasang($aset, $pelaku))->toThrow(AuthorizationException::class);
    }

    expect($aset->fresh()->label_queued_at)->toBeNull()
        ->and($aset->fresh()->labeled_at)->toBeNull();
});

/* 2. Otorisasi Rute Cetak A4 & POST Terpasang */

it('mengizinkan Admin, Toolman, dan Kaprog membuka halaman cetak A4 dan menolak Siswa, Guru, serta tamu', function () {
    $aset = ($this->buatAset)('PIKAT-ALA-073');
    app(LabelAsetService::class)->masukkanAntrean($aset, $this->toolman);

    $this->get('/admin/aset/cetak-label')->assertRedirect('/siswa/login');
    $this->post('/admin/aset/cetak-label/terpasang', ['ids' => [$aset->id]])->assertRedirect('/siswa/login');

    foreach ([$this->siswa, $this->guru] as $ditolak) {
        $this->flushSession();
        $this->actingAs($ditolak)->get('/admin/aset/cetak-label')->assertForbidden();
        $this->actingAs($ditolak)->post('/admin/aset/cetak-label/terpasang', ['ids' => [$aset->id]])->assertForbidden();
    }

    $wajibGanti = User::factory()->role(RoleName::Toolman)->create();
    $wajibGanti->forceFill(['must_change_password' => true])->save();
    $this->flushSession();
    $this->actingAs($wajibGanti)->get('/admin/aset/cetak-label')->assertForbidden();

    foreach ([$this->toolman, $this->admin, $this->kaprog] as $petugas) {
        $this->flushSession();
        $this->actingAs($petugas)->get('/admin/aset/cetak-label')
            ->assertOk()
            ->assertSee('PIKAT-ALA-073');
    }
});

/* 3. QR SVG Mentah, Escape Blade, & CSP */

it('menghasilkan QR SVG inline berisi string inventory_number mentah tanpa URL, aman XSS, dan mengirim CSP ketat', function () {
    $barangXss = CatalogItem::factory()->create(['name' => 'Switch <script>alert("xss")</script>']);
    $lokasiXss = Location::factory()->create(['name' => 'Lab <b>TKJ</b>']);
    $aset = Asset::factory()->for($barangXss, 'catalogItem')->for($lokasiXss, 'location')->create([
        'inventory_number' => 'PIKAT-ALA-073',
    ]);
    app(LabelAsetService::class)->masukkanAntrean($aset, $this->toolman);

    $svgLangsung = app(QrLabelGenerator::class)->svg('PIKAT-ALA-073');
    expect($svgLangsung)->toContain('<svg')
        ->and($svgLangsung)->not->toContain('<style')
        ->and($svgLangsung)->not->toContain('style=')
        ->and(bacaIsiQrDariSvg($svgLangsung))->toBe('PIKAT-ALA-073');

    $respons = $this->actingAs($this->toolman)->get('/admin/aset/cetak-label')->assertOk();
    $html = $respons->getContent();

    // Header keamanan & CSP ketat tanpa unsafe-inline, tetap menjaga frame-ancestors 'none'
    $csp = (string) $respons->headers->get('Content-Security-Policy');
    expect($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("script-src 'self'")
        ->and($csp)->not->toContain('unsafe-inline');
    $respons->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Ekstrak SVG QR dari respons HTML dan pastikan payload hasil decode tepat string inventory_number mentah (bukan URL)
    expect(preg_match('/<svg\b[^>]*class="[^"]*qr-svg[^"]*"[^>]*>.*?<\/svg>/s', $html, $cocokSvg))->toBe(1);
    $isiQr = bacaIsiQrDariSvg($cocokSvg[0]);
    expect($isiQr)->toBe('PIKAT-ALA-073')
        ->and($isiQr)->not->toContain('http://')
        ->and($isiQr)->not->toContain('https://')
        ->and($isiQr)->not->toContain('/admin');

    // Ketiga logo resmi dirender pada stiker dengan loading="eager" & alt, teks polos PIKAT · TKJ dihapus, escape Blade penuh, tanpa inline handler / em dash
    expect($html)
        ->toContain('PIKAT-ALA-073')
        ->toContain('brand/logo-smkn1katapang.png')
        ->toContain('brand/logo-tjkt.png')
        ->toContain('brand/pikat-logo.svg')
        ->toContain('alt="Logo SMKN 1 Katapang"')
        ->toContain('alt="Logo TJKT"')
        ->toContain('alt="Logo PIKAT"')
        ->toContain('loading="eager"')
        ->not->toContain('PIKAT · TKJ')
        ->toContain('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
        ->toContain('Lab &lt;b&gt;TKJ&lt;/b&gt;')
        ->not->toContain('<script>alert("xss")</script>')
        ->not->toContain('onclick=')
        ->not->toContain('style=')
        ->not->toContain('—');
});

/* 4. Query Parameter ids, Antrean Otomatis, Offset mulai, & Batas 120 */

it('otomatis mencetak aset aktif yang antre urut inventory_number dan menerapkan offset mulai=7 menjadi 6 kotak kosong', function () {
    $layanan = app(LabelAsetService::class);
    $a3 = ($this->buatAset)('PIKAT-ALA-003');
    $a1 = ($this->buatAset)('PIKAT-ALA-001');
    $a2 = ($this->buatAset)('PIKAT-ALA-002');
    $arsip = ($this->buatAset)('PIKAT-ALA-000', ['is_active' => false]);
    $tidakAntre = ($this->buatAset)('PIKAT-ALA-099');

    $layanan->masukkanAntrean(collect([$a3, $a1, $a2, $arsip]), $this->toolman);

    $html = $this->actingAs($this->toolman)->get('/admin/aset/cetak-label?mulai=7')
        ->assertOk()
        ->assertSeeInOrder(['PIKAT-ALA-001', 'PIKAT-ALA-002', 'PIKAT-ALA-003'])
        ->assertDontSee('PIKAT-ALA-000')
        ->assertDontSee('PIKAT-ALA-099')
        ->getContent();

    // Tepat 6 kotak kosong transparan sebelum kotak ke-7, dan 3 stiker aset
    expect(substr_count($html, 'data-stiker-kosong="true"'))->toBe(6)
        ->and(substr_count($html, 'data-stiker-aset="'))->toBe(3)
        ->and(substr_count($html, 'data-lembar-a4="'))->toBe(1);

    // Uji multi-halaman: 20 aset + offset 7 (6 kosong) = 26 slot -> 2 lembar A4
    $banyak = collect(range(10, 29))->map(fn (int $n) => ($this->buatAset)(sprintf('PIKAT-LOT-%03d', $n)));
    $idsParam = $banyak->pluck('id')->implode(',');
    $htmlBanyak = $this->actingAs($this->toolman)->get("/admin/aset/cetak-label?ids={$idsParam}&mulai=7")
        ->assertOk()
        ->getContent();

    expect(substr_count($htmlBanyak, 'data-stiker-kosong="true"'))->toBe(6)
        ->and(substr_count($htmlBanyak, 'data-stiker-aset="'))->toBe(20)
        ->and(substr_count($htmlBanyak, 'data-lembar-a4="'))->toBe(2);
});

it('memvalidasi parameter ids dan mulai serta membatasi maksimal 120 aset per cetak', function () {
    $this->actingAs($this->toolman);

    $this->get('/admin/aset/cetak-label?mulai=0')->assertStatus(422);
    $this->get('/admin/aset/cetak-label?mulai=25')->assertStatus(422);
    $this->get('/admin/aset/cetak-label?mulai=abc')->assertStatus(422);
    $this->get('/admin/aset/cetak-label?ids=abc,1')->assertStatus(422);
    $this->get('/admin/aset/cetak-label?ids=-5')->assertStatus(422);

    $lebihDariBatas = implode(',', range(1, 121));
    $this->get("/admin/aset/cetak-label?ids={$lebihDariBatas}")->assertStatus(422);

    // Keadaan kosong menampilkan pesan jelas tanpa form tandai terpasang
    $this->get('/admin/aset/cetak-label')
        ->assertOk()
        ->assertSee('Belum ada aset dalam antrean cetak label')
        ->assertDontSee('name="ids[]"', false);
});

it('menandai aset sebagai sudah ditempel lewat POST /admin/aset/cetak-label/terpasang dan mengosongkan antrean', function () {
    $layanan = app(LabelAsetService::class);
    $a1 = ($this->buatAset)('PIKAT-ALA-051');
    $a2 = ($this->buatAset)('PIKAT-ALA-052');
    $layanan->masukkanAntrean(collect([$a1, $a2]), $this->toolman);

    $this->actingAs($this->toolman)
        ->post('/admin/aset/cetak-label/terpasang', ['ids' => [$a1->id, $a2->id]])
        ->assertRedirect(route('admin.aset.cetak-label'))
        ->assertSessionHas('status');

    expect($a1->fresh()->labeled_at)->not->toBeNull()
        ->and($a1->fresh()->label_queued_at)->toBeNull()
        ->and($a2->fresh()->labeled_at)->not->toBeNull()
        ->and($a2->fresh()->label_queued_at)->toBeNull();

    // Validasi POST: menolak daftar ID kosong atau melebihi batas 120
    $this->actingAs($this->toolman)
        ->post('/admin/aset/cetak-label/terpasang', ['ids' => []])
        ->assertSessionHasErrors('ids');

    $this->actingAs($this->toolman)
        ->post('/admin/aset/cetak-label/terpasang', ['ids' => range(1, 121)])
        ->assertSessionHasErrors('ids');
});

/* 5. Integrasi AssetResource & ManageAssets */

it('menyediakan filter status label, 3 BulkAction label, dan tombol header Antrean label di ManageAssets', function () {
    $layanan = app(LabelAsetService::class);
    $belum = ($this->buatAset)('PIKAT-FIL-001');
    $antre = ($this->buatAset)('PIKAT-FIL-002');
    $terpasang = ($this->buatAset)('PIKAT-FIL-003');

    $layanan->masukkanAntrean($antre, $this->toolman);
    $layanan->tandaiTerpasang($terpasang, $this->toolman);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Header action menampilkan jumlah antrean (1) dan mengarah ke rute cetak A4
    Livewire::test(ManageAssets::class)
        ->assertActionVisible('antreanLabel')
        ->assertSee('Antrean label (1)')
        ->assertSee(route('admin.aset.cetak-label'));

    // Filter status label: Belum berlabel, Antre cetak, Sudah berlabel
    Livewire::test(ManageAssets::class)
        ->filterTable('status_label', 'belum')
        ->assertCanSeeTableRecords([$belum, $antre])
        ->assertCanNotSeeTableRecords([$terpasang])
        ->filterTable('status_label', 'antre')
        ->assertCanSeeTableRecords([$antre])
        ->assertCanNotSeeTableRecords([$belum, $terpasang])
        ->filterTable('status_label', 'terpasang')
        ->assertCanSeeTableRecords([$terpasang])
        ->assertCanNotSeeTableRecords([$belum, $antre]);

    // BulkAction: Masuk antrean label
    Livewire::test(ManageAssets::class)
        ->callTableBulkAction('masukAntreanLabel', [$belum])
        ->assertNotified('1 aset masuk antrean label');
    expect($belum->fresh()->label_queued_at)->not->toBeNull();

    // BulkAction: Cetak label A4 (membuka tab baru ke route cetak dengan IDs terpilih)
    Livewire::test(ManageAssets::class)
        ->callTableBulkAction('cetakLabelA4', [$belum, $antre])
        ->assertNotified();

    // BulkAction: Tandai sudah berlabel
    Livewire::test(ManageAssets::class)
        ->callTableBulkAction('tandaiBerlabel', [$belum, $antre])
        ->assertNotified('2 aset ditandai sudah berlabel');
    expect($belum->fresh()->labeled_at)->not->toBeNull()
        ->and($belum->fresh()->label_queued_at)->toBeNull()
        ->and($antre->fresh()->labeled_at)->not->toBeNull()
        ->and($antre->fresh()->label_queued_at)->toBeNull();

    // Kaprog juga memiliki akses header action dan BulkAction label
    $this->flushSession();
    $this->actingAs($this->kaprog);
    Livewire::test(ManageAssets::class)
        ->assertActionVisible('antreanLabel')
        ->assertTableBulkActionVisible('masukAntreanLabel')
        ->assertTableBulkActionVisible('cetakLabelA4')
        ->assertTableBulkActionVisible('tandaiBerlabel');
});

/* 6. Integrasi Just-in-Time di Modal Periksa barang (BorrowingActions::inspect) */

it('menampilkan pilihan Label QR aset di modal Periksa barang untuk unit belum berlabel dan menjalankan ketiga opsi tanpa mengganggu workflow', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Opsi 1: Biarkan (default)
    $unitBiarkan = ($this->buatAset)('PIKAT-JIT-001');
    $pinjam1 = ($this->sampaiPeriksa)([$unitBiarkan]);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjam1))
        ->assertMountedActionModalSee('Label QR aset')
        ->assertSchemaStateSet(['aksi_label' => 'biarkan'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($unitBiarkan->fresh()->labeled_at)->toBeNull()
        ->and($unitBiarkan->fresh()->label_queued_at)->toBeNull()
        ->and($pinjam1->items()->sole()->returnInspection->completed_at)->not->toBeNull();

    // Opsi 2: Masuk antrean cetak label
    $unitAntre = ($this->buatAset)('PIKAT-JIT-002');
    $pinjam2 = ($this->sampaiPeriksa)([$unitAntre]);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjam2))
        ->assertMountedActionModalSee('Label QR aset')
        ->fillForm(['aksi_label' => 'antre'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($unitAntre->fresh()->label_queued_at)->not->toBeNull()
        ->and($unitAntre->fresh()->labeled_at)->toBeNull()
        ->and($pinjam2->items()->sole()->returnInspection->completed_at)->not->toBeNull();

    // Opsi 3: Stiker QR sudah ditempel sekarang
    $unitTempel = ($this->buatAset)('PIKAT-JIT-003');
    $pinjam3 = ($this->sampaiPeriksa)([$unitTempel]);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjam3))
        ->assertMountedActionModalSee('Label QR aset')
        ->fillForm(['aksi_label' => 'tempel'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($unitTempel->fresh()->labeled_at)->not->toBeNull()
        ->and($unitTempel->fresh()->label_queued_at)->toBeNull()
        ->and($pinjam3->items()->sole()->returnInspection->completed_at)->not->toBeNull();
});

it('menyembunyikan pilihan Label QR aset di modal Periksa barang bila unit sudah berlabel termasuk pada transaksi multi-unit', function () {
    $layanan = app(LabelAsetService::class);
    $sudahBerlabel = ($this->buatAset)('PIKAT-JIT-010');
    $layanan->tandaiTerpasang($sudahBerlabel, $this->toolman);

    $pinjamTunggal = ($this->sampaiPeriksa)([$sudahBerlabel]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjamTunggal))
        ->assertMountedActionModalDontSee('Label QR aset')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    // Transaksi multi-unit: 1 sudah berlabel, 1 belum berlabel
    $unitSudah = ($this->buatAset)('PIKAT-JIT-011');
    $unitBelum = ($this->buatAset)('PIKAT-JIT-012');
    $layanan->tandaiTerpasang($unitSudah, $this->toolman);
    $pinjamMulti = ($this->sampaiPeriksa)([$unitSudah, $unitBelum]);

    $itemSudah = $pinjamMulti->items->firstWhere('asset_id', $unitSudah->id);
    $itemBelum = $pinjamMulti->items->firstWhere('asset_id', $unitBelum->id);

    Livewire::test(AntreanPemeriksaan::class)
        ->mountAction(TestAction::make('periksa')->table($pinjamMulti))
        ->assertMountedActionModalDontSee('Label QR aset')
        ->setActionData(['item' => $itemSudah->id])
        ->assertMountedActionModalDontSee('Label QR aset')
        ->setActionData(['item' => $itemBelum->id])
        ->assertMountedActionModalSee('Label QR aset');
});
