<?php

use App\Enums\BorrowingStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\DemoRoom;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\StockService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create([
        'name' => 'Raka Pratama',
        'class_name' => 'XI TKJ 2',
        'pengenalan_dilihat_at' => now(),
    ]);

    $this->jaringan = Category::factory()->create(['name' => 'Jaringan']);
    $this->alatUkur = Category::factory()->create(['name' => 'Alat Ukur']);
    $this->tipeRouter = AssetType::create(['category_id' => $this->jaringan->id, 'name' => 'Router']);
    $this->tipeTester = AssetType::create(['category_id' => $this->alatUkur->id, 'name' => 'LAN Tester']);
    $this->mikrotik = Manufacturer::create(['name' => 'MikroTik']);

    $this->router = CatalogItem::create([
        'category_id' => $this->jaringan->id,
        'type_id' => $this->tipeRouter->id,
        'manufacturer_id' => $this->mikrotik->id,
        'model' => 'hEX RB750Gr3',
        'is_borrowable' => true,
        'max_per_request' => 3,
    ]);
    Asset::factory()->count(5)->for($this->router, 'catalogItem')->create();

    $this->tester = CatalogItem::create([
        'category_id' => $this->alatUkur->id,
        'type_id' => $this->tipeTester->id,
        'model' => 'NF-468',
        'is_borrowable' => true,
    ]);
    Asset::factory()->count(1)->for($this->tester, 'catalogItem')->create();

    $this->habis = CatalogItem::create([
        'category_id' => $this->jaringan->id,
        'type_id' => $this->tipeRouter->id,
        'model' => 'Habis-01',
        'is_borrowable' => true,
    ]);
    Asset::factory()->for($this->habis, 'catalogItem')->create(['operational_status' => 'borrowed']);

    $this->bahan = CatalogItem::factory()->create([
        'category_id' => $this->jaringan->id,
        'name' => 'Konektor RJ45 Cat6',
        'tracking_mode' => 'quantity',
        'unit' => 'buah',
        'is_consumable' => true,
        'is_returnable' => false,
        'max_per_request' => 10,
        'low_stock_threshold' => 5,
    ]);
    $saldo = StockBalance::create(['catalog_item_id' => $this->bahan->id, 'unit' => 'buah']);
    DB::transaction(fn () => app(StockService::class)->post(
        app(StockService::class)->lock([$this->bahan->id])->first(),
        StockMovementType::Initial,
        20,
        null,
        ['source_reference' => 'AWAL-P2-RJ45'],
    ));

    $this->katalog = function (?User $user = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($user ?? $this->student);

        return Livewire::test(Katalog::class);
    };
    $this->besok = fn (): array => [
        'purpose' => 'Praktik routing dinamis',
        'requested_due_at' => now('Asia/Jakarta')->addDay()->format('Y-m-d H:i'),
    ];
});

/* 1. Konfigurasi Auto-Logout Kiosk */

it('menyediakan konfigurasi durasi auto-logout kiosk dengan bawaan 15 detik dan batas minimal 0', function () {
    expect(config('pikat.kiosk_auto_logout_detik'))->toBe(15);

    putenv('PIKAT_KIOSK_AUTO_LOGOUT_DETIK=-5');
    $negatif = require config_path('pikat.php');
    putenv('PIKAT_KIOSK_AUTO_LOGOUT_DETIK=0');
    $nol = require config_path('pikat.php');
    putenv('PIKAT_KIOSK_AUTO_LOGOUT_DETIK');

    expect($negatif['kiosk_auto_logout_detik'])->toBe(0)
        ->and($nol['kiosk_auto_logout_detik'])->toBe(0);
});

/* 2. Katalog POS 2-Kolom, Segmented Control, Filter Chips, & Inline Stepper */

it('merender Katalog POS 2-kolom dengan segmented control, chip filter, availability bar, dan keranjang sticky', function () {
    $halaman = ($this->katalog)()
        ->assertSeeHtml('pikat-pos')
        ->assertSeeHtml('pikat-pos-keranjang')
        ->assertSeeHtml('pikat-segmen')
        ->assertSee('Pinjam Alat')
        ->assertSee('Minta Bahan')
        ->assertSeeHtml('aria-current="true"')
        ->assertSeeHtml('pikat-chip-bar')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe')
        ->assertDontSee('Semua tipe')
        ->assertSeeHtml('pikat-stok-bar')
        ->assertSeeHtml('width="160" height="120"')
        ->assertSee('Belum ada alat dipilih');

    // Filter chip kategori menampilkan baris chip Tipe hanya untuk kategori terpilih.
    $halaman->call('pilihKategori', (string) $this->jaringan->id)
        ->assertSet('kategori', (string) $this->jaringan->id)
        ->assertSet('tipe', '')
        ->assertSeeHtml('pikat-chip-bar is-tipe')
        ->assertSee('Semua tipe')
        ->assertSee('Router')
        ->assertDontSee('LAN Tester')
        ->assertSee('hEX RB750Gr3')
        ->assertDontSee('NF-468');

    // Memilih tipe pada kategori terpilih menyaring daftar barang.
    $halaman->call('pilihKategori', (string) $this->alatUkur->id)
        ->assertSet('tipe', '')
        ->assertSeeHtml('pikat-chip-bar is-tipe')
        ->assertSee('LAN Tester')
        ->call('pilihTipe', (string) $this->tipeTester->id)
        ->assertSet('tipe', (string) $this->tipeTester->id)
        ->assertSee('NF-468')
        ->assertDontSee('hEX RB750Gr3');

    // Kembali ke kategori Semua otomatis mereset tipe dan menyembunyikan baris chip Tipe.
    $halaman->call('pilihKategori', '')
        ->assertSet('kategori', '')
        ->assertSet('tipe', '')
        ->assertDontSeeHtml('pikat-chip-bar is-tipe')
        ->assertDontSee('Semua tipe')
        ->assertSee('hEX RB750Gr3')
        ->assertSee('NF-468');
});

it('menampilkan item terpilih pada panel keranjang sticky untuk mode Pinjam maupun Minta', function () {
    $halaman = ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->call('tambah', $this->router->id)
        ->assertSee('Keranjang: 2 unit')
        ->assertSee('Router')
        ->assertSeeHtml('pikat-pos-keranjang-daftar');

    // Hapus cepat dari panel keranjang.
    $halaman->call('hapus', $this->router->id)
        ->assertSet('keranjang', [])
        ->assertSee('Belum ada alat dipilih');

    // Tab Minta Bahan juga menampilkan item terpilih di keranjang sticky.
    $halaman->call('pilihTab', 'minta')
        ->assertSee('Konektor RJ45 Cat6')
        ->call('tambahMinta', $this->bahan->id)
        ->assertSee('Diminta: 1 jenis barang')
        ->assertSee('Konektor RJ45 Cat6')
        ->call('hapusMinta', $this->bahan->id)
        ->assertSet('keranjangMinta', []);
});

it('menolak manipulasi langsung properti Locked termasuk keranjang dan konfirmasiAtm', function () {
    expect(fn () => ($this->katalog)()->set('keranjang', [$this->router->id => 99]))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect(fn () => ($this->katalog)()->set('keranjangMinta', [$this->bahan->id => 1]))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect(fn () => ($this->katalog)()->set('konfirmasiAtm', ['kode' => 'PALSU-0001']))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    // Batas per siswa (3) tetap dijaga server walau dipanggil berulang.
    $halaman = ($this->katalog)();
    foreach (range(1, 6) as $_) {
        $halaman->call('tambah', $this->router->id);
    }
    $halaman->assertSet('keranjang', [$this->router->id => 3]);
});

/* 3. Layar Konfirmasi Bergaya ATM & Auto-Logout Sesi */

it('menampilkan layar konfirmasi ATM setelah submit pengajuan pinjaman sukses', function () {
    $halaman = ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors()
        ->assertNoRedirect()
        ->assertSet('keranjang', []);

    $borrowing = Borrowing::latest('id')->firstOrFail();

    $halaman
        ->assertSet('konfirmasiAtm.kode', $borrowing->transaction_number)
        ->assertSet('konfirmasiAtm.jenis', 'pinjam')
        ->assertSet('konfirmasiAtm.auto_logout_detik', 15)
        ->assertSee('Pengajuan Terkirim')
        ->assertSee($borrowing->transaction_number)
        ->assertSee('Silakan menuju meja Toolman')
        ->assertSee('Sudah selesai meminjam?')
        ->assertSee('Selesai & Keluar Akun')
        ->assertSee('Masih ada keperluan lain')
        ->assertSee('Otomatis keluar dalam')
        ->assertDontSee('—');
});

it('menampilkan layar konfirmasi ATM setelah submit permintaan bahan habis pakai', function () {
    $halaman = ($this->katalog)()
        ->call('pilihTab', 'minta')
        ->call('tambahMinta', $this->bahan->id)
        ->callAction('ajukanMinta', [
            "jumlah_{$this->bahan->id}" => 5,
            'purpose' => 'Praktik krimping kabel UTP',
        ])
        ->assertHasNoFormErrors()
        ->assertNoRedirect()
        ->assertSet('keranjangMinta', []);

    $borrowing = Borrowing::latest('id')->firstOrFail();

    $halaman
        ->assertSet('konfirmasiAtm.kode', $borrowing->transaction_number)
        ->assertSet('konfirmasiAtm.jenis', 'minta')
        ->assertSet('konfirmasiAtm.waktu_kembali', null)
        ->assertSee('Pengajuan Terkirim')
        ->assertSee($borrowing->transaction_number)
        ->assertSee('Sudah selesai meminta bahan?')
        ->assertSee('Selesai & Keluar Akun')
        ->assertSee('Masih ada keperluan lain');
});

it('mengakhiri sesi dan mengarahkan ke login siswa saat Selesai dan Keluar Akun dijalankan', function () {
    $halaman = ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($this->student);

    $halaman->call('keluarKiosk')
        ->assertRedirect(url('/siswa/login'));

    $this->assertGuest();
});

it('mempertahankan sesi dan mengarahkan ke PinjamanSaya saat Masih ada keperluan lain dipilih', function () {
    $halaman = ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors();

    $halaman->call('lanjutkanSesi')
        ->assertSet('konfirmasiAtm', null)
        ->assertRedirect(PinjamanSaya::getUrl(panel: 'student'));

    $this->assertAuthenticatedAs($this->student);
});

it('menutup overlay ATM dan tetap di Katalog saat Kembali ke Katalog dipilih', function () {
    $halaman = ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors();

    $halaman->call('tutupKonfirmasiAtm')
        ->assertSet('konfirmasiAtm', null)
        ->assertNoRedirect()
        ->assertSee('Pinjam Alat');

    $this->assertAuthenticatedAs($this->student);
});

it('mematikan countdown otomatis saat PIKAT_KIOSK_AUTO_LOGOUT_DETIK bernilai 0 tetapi tetap menampilkan layar ATM', function () {
    config(['pikat.kiosk_auto_logout_detik' => 0]);

    ($this->katalog)()
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors()
        ->assertSet('konfirmasiAtm.auto_logout_detik', 0)
        ->assertSee('Pengajuan Terkirim')
        ->assertSee('Selesai & Keluar Akun')
        ->assertDontSee('Otomatis keluar dalam');
});

it('tidak mengaktifkan auto-logout otomatis pada layar ATM untuk pengguna di ruang demo', function () {
    $ruang = DemoRoom::create([
        'kode' => 'P2DEMO',
        'created_at' => now(),
        'last_active_at' => now(),
    ]);
    $siswaDemo = User::factory()->create([
        'demo_room_id' => $ruang->id,
        'pengenalan_dilihat_at' => now(),
    ]);

    ($this->katalog)($siswaDemo)
        ->call('tambah', $this->router->id)
        ->callAction('ajukan', ($this->besok)())
        ->assertHasNoFormErrors()
        ->assertSet('konfirmasiAtm.auto_logout_detik', 0)
        ->assertSee('Pengajuan Terkirim')
        ->assertSee('Selesai & Keluar Akun')
        ->assertDontSee('Otomatis keluar dalam');
});

/* 4. Poles Halaman PinjamanSaya */

it('menampilkan stepper 5 langkah bernomor dan banner aksi pengambilan tanpa em dash di PinjamanSaya', function () {
    $flow = app(BorrowingWorkflow::class);
    $borrowing = $flow->request($this->student, 'Praktik VLAN', now()->addHours(3), [$this->router->id => 1]);
    $asset = $this->router->assets()->firstOrFail();
    $flow->approve($borrowing, $this->toolman, [$borrowing->items()->sole()->id => $asset->id], now()->addHours(3));

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    $html = Livewire::test(PinjamanSaya::class)
        ->assertSeeInOrder(['Diajukan, sudah', 'Disetujui, sekarang', 'Dipinjam, belum', 'Dikembalikan, belum', 'Selesai, belum'])
        ->assertSee('Langkah 2 dari 5')
        ->assertSee('Siap diambil di meja Toolman. Konfirmasikan nama dan kode peminjaman Anda ke Toolman.')
        ->assertSee($borrowing->transaction_number)
        ->assertSeeHtml('pikat-kemajuan-langkah')
        ->html();

    expect($html)->not->toContain('—');
});

/* 5. Fondasi CSS P2 */

it('memuat aturan tata letak POS, layar ATM, dan stepper PinjamanSaya di public/css/pikat.css', function () {
    $css = file_get_contents(public_path('css/pikat.css'));

    expect($css)
        ->toContain('.pikat-pos')
        ->toContain('.pikat-pos-keranjang')
        ->toContain('.pikat-stok-bar')
        ->toContain('.pikat-atm')
        ->toContain('.pikat-kemajuan-langkah');
});
