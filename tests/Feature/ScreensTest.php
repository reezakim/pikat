<?php

use App\Enums\BorrowingStatus;
use App\Enums\OperationalStatus;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\RingkasanAset;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
    // Akun seeder wajib ganti kata sandi saat pertama masuk. Di sini dianggap sudah diganti.
    User::query()->update(['must_change_password' => false]);
    $this->student = User::firstWhere('username', 'siswa');
    $this->toolman = User::firstWhere('username', 'toolman');
    $this->unit = Asset::firstWhere('inventory_number', 'DEMO-015');

    $this->ajukan = function (int ...$barangLain): Borrowing {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);
        $page = Livewire::test(Katalog::class);

        foreach ([$this->unit->catalog_item_id, ...$barangLain] as $id) {
            $page->call('tambah', $id);
        }

        $page->callAction('ajukan', ['purpose' => 'Praktik', 'requested_due_at' => now('Asia/Jakarta')->addDays(2)->format('Y-m-d H:i')])
            ->assertHasNoFormErrors();

        return Borrowing::latest('id')->firstOrFail();
    };

    $this->sebagaiToolman = function (): void {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);
    };
});

it('menampilkan jumlah tersedia yang benar dan membatasi keranjang', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    $page = Livewire::test(Katalog::class)->set('cari', 'Laptop')
        ->assertSee(['Pabrikan: Acer', 'Model: ONE 14.Z1402-3563', 'Tersedia 2 dari 2 unit'])->assertDontSee('Mikrotik');

    foreach (range(1, 5) as $ignored) {
        $page->call('tambah', $this->unit->catalog_item_id);
    }

    // Batasnya 5, tetapi unit tersedia hanya 2.
    $page->assertSet('keranjang', [$this->unit->catalog_item_id => 2]);

    $pc = Asset::firstWhere('inventory_number', 'DEMO-012');
    $page->call('tambah', $pc->catalog_item_id)->assertSet('keranjang', [$this->unit->catalog_item_id => 2]);
});

it('menyimpan tenggat siswa sebagai UTC dari masukan WIB', function () {
    // Tanpa ini tes gagal bila menit berganti di tengah jalan.
    $this->freezeTime();

    $borrowing = ($this->ajukan)();

    expect($borrowing->requested_due_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'))
        ->toBe(now('Asia/Jakarta')->addDays(2)->format('Y-m-d H:i'));
});

it('menjalankan alur demo lengkap lewat layar', function () {
    $borrowing = ($this->ajukan)();
    ($this->sebagaiToolman)();

    $item = $borrowing->items()->first();
    Livewire::test(AntreanPersetujuan::class)
        ->assertSee('Menunggu persetujuan (1)')
        ->callAction(TestAction::make('tinjau')->table($borrowing), ["unit_{$item->id}" => [$this->unit->id]])
        ->assertHasNoFormErrors();
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Approved)
        ->and($this->unit->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($borrowing->fresh()->approved_due_at->equalTo($borrowing->requested_due_at))->toBeTrue();

    Livewire::test(AntreanSiapDiambil::class)->callAction(TestAction::make('serahkan')->table($borrowing));
    expect($this->unit->fresh()->operational_status)->toBe(OperationalStatus::Borrowed);

    Livewire::test(AntreanDipinjam::class)->callAction(TestAction::make('terima')->table($borrowing));
    expect($this->unit->fresh()->operational_status)->toBe(OperationalStatus::PendingInspection);

    Livewire::test(AntreanPemeriksaan::class)
        ->assertSee(['Menunggu pemeriksaan (1)', $this->unit->inventory_number])
        ->callAction(TestAction::make('periksa')->table($borrowing), ['result' => 'passed', 'condition' => 'good'])
        ->assertHasNoFormErrors();
    expect($this->unit->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('menampilkan unit tidak layak beserta alasannya dan menolak bila dipaksa', function () {
    $borrowing = ($this->ajukan)();
    ($this->sebagaiToolman)();
    $item = $borrowing->items()->first();
    // Data demo tidak punya unit rusak dari jenis yang juga punya unit layak.
    $damaged = Asset::factory()->create([
        'inventory_number' => 'TES-RUSAK', 'catalog_item_id' => $this->unit->catalog_item_id,
        'condition_status' => 'damaged', 'operational_status' => 'unusable',
    ]);

    Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($borrowing))
        ->assertMountedActionModalSee(['Tidak bisa dipinjamkan (1)', 'Rusak berat (1)', 'TES-RUSAK'])
        ->fillForm(["unit_{$item->id}" => [$damaged->id]])
        ->callMountedAction()
        ->assertHasFormErrors(["unit_{$item->id}.0"]);

    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::PendingApproval);
});

it('menolak lewat layar hanya dengan alasan', function () {
    $borrowing = ($this->ajukan)();
    ($this->sebagaiToolman)();

    $action = [TestAction::make('tinjau')->table($borrowing), TestAction::make('tolak')];

    Livewire::test(AntreanPersetujuan::class)
        ->callAction($action, ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::PendingApproval);

    Livewire::test(AntreanPersetujuan::class)->callAction($action, ['reason' => 'Dipakai ujian']);
    expect($borrowing->fresh()->rejection_reason)->toBe('Dipakai ujian');
});

it('mencari di Meja Toolman menurut nama, nomor, dan barang', function () {
    ($this->ajukan)();
    ($this->sebagaiToolman)();

    foreach (['Siswa Demo', 'laptop', 'PJM-'] as $kata) {
        Livewire::test(AntreanPersetujuan::class, ['cari' => $kata])->assertSee('Menunggu persetujuan (1)');
    }

    Livewire::test(AntreanPersetujuan::class, ['cari' => 'tidak ada%'])
        ->assertSee('Menunggu persetujuan (0)')->assertSee('Tidak ada yang cocok');
});

it('membuka detail pengajuan dan menyetujui dari sana', function () {
    $second = Asset::query()->allocatable()->where('catalog_item_id', '!=', $this->unit->catalog_item_id)->firstOrFail();
    $borrowing = ($this->ajukan)($second->catalog_item_id);
    ($this->sebagaiToolman)();
    $a = $borrowing->items->firstWhere('catalog_item_id', $this->unit->catalog_item_id);
    $b = $borrowing->items->firstWhere('catalog_item_id', $second->catalog_item_id);

    Livewire::test(ViewBorrowing::class, ['record' => $borrowing->id])
        ->assertSee($borrowing->transaction_number)
        ->callAction('tinjau', ["unit_{$a->id}" => [$this->unit->id], "unit_{$b->id}" => [$second->id]])
        ->assertHasNoFormErrors()
        ->assertActionHidden('tinjau')
        ->assertActionVisible('serahkan');
});

it('menolak nomor inventaris duplikat di formulir aset', function () {
    ($this->sebagaiToolman)();

    Livewire::test(ManageAssets::class)
        ->callAction('create', [
            'inventory_number' => 'DEMO-015', 'catalog_item_id' => $this->unit->catalog_item_id,
            'location_id' => $this->unit->location_id, 'condition_status' => 'good', 'operational_status' => 'ready',
        ])
        ->assertHasFormErrors(['inventory_number' => 'unique']);
});

it('menghitung empat angka Kaprog dari data', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::firstWhere('username', 'kaprog'));

    // 22 unit: 10 siap dipinjam. Sisanya terpasang tetap, rusak berat, atau perlu verifikasi.
    Livewire::test(RingkasanAset::class)->assertSeeInOrder([
        'Aset tersedia', '10', 'Sedang dipinjam', '0', 'Menunggu pemeriksaan', '0', 'Perlu tindak lanjut', '0',
    ]);
});

it('tidak pernah menampilkan nilai enum mentah', function () {
    $borrowing = ($this->ajukan)();
    ($this->sebagaiToolman)();

    foreach (['/admin/meja', '/admin/aset', '/admin/pengajuan', "/admin/pengajuan/{$borrowing->id}"] as $url) {
        $text = strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $this->get($url)->assertOk()->getContent()));

        foreach (['pending_approval', 'permanent_placement', 'unusable', 'return_received'] as $raw) {
            expect($text)->not->toContain($raw);
        }
    }
});
