<?php

use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi Peminjam', 'class_name' => 'XI TKJ 1', 'username' => 'budi.rahasia', 'student_number' => '99887766']);
    $this->other = User::factory()->create(['class_name' => 'XI TKJ 2']);
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->router = CatalogItem::factory()->create(['name' => 'Router']);
    $this->units = Asset::factory()->count(3)->for($this->laptop, 'catalogItem')->create();
    Asset::factory()->for($this->router, 'catalogItem')->create();

    $this->ajukan = fn (CatalogItem $item, ?User $student = null, int $jumlah = 1, bool $konfirmasi = false): Borrowing => $this->flow
        ->request($student ?? $this->student, 'Praktik', now()->addDay(), [$item->id => $jumlah], $konfirmasi);

    $this->serahkan = function (Borrowing $borrowing): Borrowing {
        $this->flow->approve($borrowing, $this->toolman, [$borrowing->items()->first()->id => $this->units[0]->id], now()->addDay());

        return $this->flow->checkout($borrowing, $this->toolman);
    };

    $this->katalog = function (?User $student = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($student ?? $this->student);

        return Livewire::test(Katalog::class);
    };

    $this->besok = fn (): array => ['purpose' => 'Praktik', 'requested_due_at' => now('Asia/Jakarta')->addDay()->format('Y-m-d H:i')];
    $this->pukul = fn (string $jam) => $this->travelTo(CarbonImmutable::parse("2026-12-01 {$jam}", 'Asia/Jakarta'));
});

it('menolak barang yang jatahnya habis di setiap status, tetapi mengizinkan barang lain', function () {
    $this->laptop->update(['max_per_request' => 1]);
    $pertama = ($this->ajukan)($this->laptop);
    $pesan = "Maksimal 1 unit Laptop ACER per siswa. Kamu sudah mengajukan atau meminjam 1 unit ({$pertama->transaction_number}), jadi kembalikan dulu sebelum meminjam lagi.";

    // Diajukan, disetujui, lalu dipinjam: semuanya dihitung memegang.
    expect(fn () => ($this->ajukan)($this->laptop))->toThrow(WorkflowException::class, $pesan);
    ($this->serahkan)($pertama);
    expect(fn () => ($this->ajukan)($this->laptop))->toThrow(WorkflowException::class, $pesan);

    expect(($this->ajukan)($this->router)->items)->toHaveCount(1)
        ->and(($this->ajukan)($this->laptop, $this->other)->items)->toHaveCount(1);
});

it('mengizinkan lagi setelah ditolak atau setelah diterima kembali', function () {
    $this->laptop->update(['max_per_request' => 1]);
    $this->flow->reject(($this->ajukan)($this->laptop), $this->toolman, 'Dipakai ujian');

    $kedua = ($this->serahkan)(($this->ajukan)($this->laptop));
    $item = $kedua->items()->first();
    $this->flow->receive($kedua, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    expect(($this->ajukan)($this->laptop)->status)->toBe(BorrowingStatus::PendingApproval);
});

it('menolak jumlah melebihi batas tanpa mengubah data', function () {
    $log = AuditLog::count();

    expect(fn () => ($this->ajukan)($this->laptop, null, 6))->toThrow(WorkflowException::class, 'Maksimal 5 unit Laptop ACER per siswa. Kamu mengajukan 6 unit.');
    expect(Borrowing::count())->toBe(0)->and(BorrowingItem::count())->toBe(0)->and(AuditLog::count())->toBe($log);
});

it('tidak mengubah data bila salah satu barang di keranjang ditolak', function () {
    $this->laptop->update(['max_per_request' => 1]);
    ($this->ajukan)($this->laptop);
    $log = AuditLog::count();

    expect(fn () => $this->flow->request($this->student, 'Praktik', now()->addDay(), [$this->router->id => 1, $this->laptop->id => 1]))
        ->toThrow(WorkflowException::class);
    expect(Borrowing::count())->toBe(1)->and(BorrowingItem::count())->toBe(1)->and(AuditLog::count())->toBe($log);
});

it('membaca barang yang dipegang sesudah baris siswa dikunci, jadi dua pengajuan bersamaan bergantian', function () {
    // Indeks unik tidak lagi menjaga dua klik bersamaan. Urutan ini satu-satunya penjaganya.
    DB::enableQueryLog();
    ($this->ajukan)($this->laptop);
    $kueri = collect(DB::getQueryLog())->pluck('query');

    $kunci = $kueri->search(fn (string $sql): bool => str_contains($sql, 'from "users"') && str_contains($sql, 'for update'));
    $pegang = $kueri->search(fn (string $sql): bool => str_contains($sql, '"borrowing_items"."borrower_id"') && str_contains($sql, '"borrowing_items"."item_status" in'));

    expect($kunci)->toBeInt()->and($pegang)->toBeInt()->toBeGreaterThan($kunci);
});

it('mengizinkan beberapa unit sejenis, tetapi tetap satu baris per unit dengan peminjam yang benar di database', function () {
    $pertama = ($this->ajukan)($this->laptop);
    $kedua = ($this->ajukan)($this->router);
    expect($pertama->items->first()->fresh()->borrower_id)->toBe($this->student->id);

    $sisip = fn (int $peminjam, int $jumlah = 1) => DB::transaction(fn () => DB::table('borrowing_items')->insert([
        'borrowing_id' => $kedua->id, 'borrower_id' => $peminjam, 'catalog_item_id' => $this->laptop->id,
        'tracking_mode_snapshot' => 'individual', 'item_status' => 'requested', 'quantity_requested' => $jumlah,
    ]));

    $sisip($this->student->id);
    expect(fn () => $sisip($this->student->id, 2))->toThrow(QueryException::class, 'borrowing_items_individual_quantity_check');
    expect(fn () => $sisip($this->other->id))->toThrow(QueryException::class, 'borrowing_items_borrower_foreign');
});

it('mengisi peminjam data lama, dan berhenti tanpa mengubah data bila data lama melanggar', function () {
    $migrasi = require database_path('migrations/2026_12_01_000003_add_borrowing_rules.php');
    $borrowing = ($this->ajukan)($this->laptop);
    $borrowing->update(['transaction_number' => 'LAMA-1']);

    $migrasi->down();
    $migrasi->up();
    expect(DB::table('borrowing_items')->value('borrower_id'))->toBe($this->student->id);

    $migrasi->down();
    DB::table('borrowing_items')->insert([
        'borrowing_id' => $borrowing->id, 'catalog_item_id' => $this->laptop->id,
        'tracking_mode_snapshot' => 'individual', 'item_status' => 'requested',
    ]);

    expect(fn () => $migrasi->up())->toThrow(RuntimeException::class, 'LAMA-1');
    expect(DB::table('borrowing_items')->count())->toBe(2)
        ->and(DB::getSchemaBuilder()->hasColumn('borrowing_items', 'borrower_id'))->toBeFalse();
});

it('menampilkan jumlah dan nomor transaksi yang dipegang, dan tetap bisa dipinjam selama jatahnya ada', function () {
    $this->laptop->update(['max_per_request' => 2]);
    $pertama = ($this->ajukan)($this->laptop);

    ($this->katalog)()
        ->assertSee('Sudah diajukan atau dipinjam: 1 unit')->assertSee($pertama->transaction_number)
        // Jatah 2, sudah memegang 1: hanya bisa menambah 1.
        ->call('tambah', $this->laptop->id)->call('tambah', $this->laptop->id)->assertSet('keranjang', [$this->laptop->id => 1])
        ->call('hapus', $this->laptop->id)->assertSet('keranjang', []);

    ($this->ajukan)($this->laptop);
    ($this->katalog)()->assertSee('Jatah untuk barang ini sudah penuh')
        ->call('tambah', $this->laptop->id)->assertSet('keranjang', []);

    ($this->katalog)($this->other)->assertDontSee('Sudah diajukan atau dipinjam')->assertDontSee($pertama->transaction_number);
});

it('menolak keranjang yang dimanipulasi atau sudah basi', function () {
    $this->laptop->update(['max_per_request' => 1]);
    // Keranjang dikunci: browser tidak bisa mengisinya langsung.
    expect(fn () => ($this->katalog)()->set('keranjang', [$this->laptop->id => 2]))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(Borrowing::count())->toBe(0);

    // Halaman yang masih terbuka setelah barangnya diajukan di tempat lain.
    $basi = ($this->katalog)()->call('tambah', $this->laptop->id);
    ($this->ajukan)($this->laptop);
    $basi->callAction('ajukan', ($this->besok)())->assertNotified('Belum bisa diproses');
    expect(Borrowing::count())->toBe(1);
});

it('menampilkan jumlah dan peminjam kepada siswa lain, hanya untuk barang yang sudah diserahkan', function () {
    $pinjam = ($this->ajukan)($this->laptop);
    ($this->katalog)($this->other)->assertSee('Tersedia 3 dari 3 unit')->assertDontSee('Budi Peminjam');

    ($this->serahkan)($pinjam);
    $page = ($this->katalog)($this->other)
        ->assertSee('Tersedia 2 dari 3 unit')->assertSee('Sedang dipinjam: 1')
        ->assertSee('Budi Peminjam, XI TKJ 1, sampai');

    // Termasuk data Livewire yang dikirim ke browser.
    foreach (['budi.rahasia', '99887766'] as $rahasia) {
        $page->assertDontSee($rahasia, false, false);
    }
    expect(json_encode($page->snapshot['data']))->not->toContain('Budi Peminjam');
});

it('menyembunyikan peminjam bila saklar mati', function () {
    ($this->serahkan)(($this->ajukan)($this->laptop));
    config(['pikat.show_borrower' => false]);

    ($this->katalog)($this->other)->assertSee('Sedang dipinjam: 1')->assertDontSee('Budi Peminjam');
});

it('menilai batas jam dalam WIB per detik', function (string $jam, bool $lewat) {
    $this->laptop->update(['borrow_cutoff_time' => '13:00']);
    ($this->pukul)($jam);

    if ($lewat) {
        expect(fn () => ($this->ajukan)($this->laptop))->toThrow(WorkflowException::class, 'setelah 13.00 WIB');
        expect(Borrowing::count())->toBe(0);
    }

    $item = ($this->ajukan)($this->laptop, null, 1, $lewat)->items->first();
    expect($item->fresh()->after_cutoff)->toBe($lewat);
})->with([
    'sebelum' => ['12:59:59', false],
    'tepat' => ['13:00:00', false],
    'satu detik sesudah' => ['13:00:01', true],
    // 06.30 UTC: bila dibandingkan sebagai UTC, ini akan dianggap sebelum 13.00.
    'WIB bukan UTC, sesudah' => ['13:30:00', true],
    // 21.00 UTC hari sebelumnya: bila dibandingkan sebagai UTC, ini akan dianggap sesudah 13.00.
    'WIB bukan UTC, sebelum' => ['04:00:00', false],
]);

it('tidak memengaruhi barang tanpa batas jam', function () {
    $this->laptop->update(['borrow_cutoff_time' => '13:00']);
    ($this->pukul)('15:00:00');

    expect(($this->ajukan)($this->router)->items->first()->fresh()->after_cutoff)->toBeFalse();

    $campur = $this->flow->request($this->other, 'Praktik', now()->addDay(), [$this->laptop->id => 1, $this->router->id => 1], true);
    expect($campur->items()->pluck('after_cutoff', 'catalog_item_id')->all())
        ->toBe([$this->laptop->id => true, $this->router->id => false]);
});

it('meminta konfirmasi Ajukan tetap di layar setelah batas', function () {
    $this->laptop->update(['borrow_cutoff_time' => '13:00']);
    ($this->pukul)('13:30:00');

    $page = ($this->katalog)()->assertSee('Dipinjamkan sampai 13.00 WIB')->call('tambah', $this->laptop->id);
    $page->callAction('ajukan', ($this->besok)())->assertHasFormErrors(['konfirmasi_batas']);
    expect(Borrowing::count())->toBe(0);

    // Keranjangnya masih tersimpan di sesi.
    ($this->katalog)()->assertSet('keranjang', [$this->laptop->id => 1])
        ->callAction('ajukan', [...($this->besok)(), 'konfirmasi_batas' => true])->assertHasNoFormErrors();
    expect(BorrowingItem::sole()->after_cutoff)->toBeTrue();
});

it('tetap meminta konfirmasi bila batas lewat selagi jendela terbuka', function () {
    $this->laptop->update(['borrow_cutoff_time' => '13:00']);
    ($this->pukul)('12:59:00');
    $page = ($this->katalog)()->call('tambah', $this->laptop->id)->mountAction('ajukan')->fillForm(($this->besok)());

    ($this->pukul)('13:01:00');
    $page->callMountedAction();
    expect(Borrowing::count())->toBe(0);
});

it('menampilkan lencana di antrean dan detail, dan Toolman memutuskan seperti biasa', function () {
    $this->laptop->update(['borrow_cutoff_time' => '13:00']);
    ($this->pukul)('13:30:00');
    $setuju = ($this->ajukan)($this->laptop, null, 1, true);
    $tolak = ($this->ajukan)($this->laptop, $this->other, 1, true);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    Livewire::test(AntreanPersetujuan::class)->assertSee('Setelah 13.00');
    Livewire::test(ViewBorrowing::class, ['record' => $setuju->id])->assertSee('Setelah 13.00');

    ($this->serahkan)($setuju);
    $this->flow->reject($tolak, $this->toolman, 'Sudah sore');
    expect($setuju->fresh()->status)->toBe(BorrowingStatus::Active)
        ->and($tolak->fresh()->status)->toBe(BorrowingStatus::Rejected);
});

it('mengatur batas jam di menu Katalog', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $ubah = fn (?string $jam) => Livewire::test(ManageCatalogItems::class)
        ->callAction(TestAction::make('edit')->table($this->laptop), ['borrow_cutoff_time' => $jam]);

    $ubah('13:00')->assertHasNoFormErrors();
    expect($this->laptop->fresh()->cutoffLabel())->toBe('13.00');

    $ubah('25:00')->assertHasFormErrors(['borrow_cutoff_time' => 'date_format']);
    expect($this->laptop->fresh()->cutoffLabel())->toBe('13.00');

    $ubah(null)->assertHasNoFormErrors();
    expect($this->laptop->fresh()->borrow_cutoff_time)->toBeNull();
});
