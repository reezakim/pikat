<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ListBorrowings;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Resources\StockResource\Pages\ManageStock;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\StockService;
use App\Services\StudentHistory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    $this->minta = app(ConsumableWorkflow::class);
    $this->stock = app(StockService::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create(['class_name' => 'Kelas Tes']);

    $this->barang = function (string $nama, int $jumlah, array $item = [], string $satuan = 'bungkus', ?string $kemasan = '@50 pcs'): StockBalance {
        $katalog = CatalogItem::factory()->create([
            'name' => $nama, 'tracking_mode' => 'quantity', 'unit' => $satuan, 'is_consumable' => true, 'is_returnable' => false, ...$item,
        ]);
        $saldo = StockBalance::create(['catalog_item_id' => $katalog->id, 'unit' => $satuan, 'unit_note' => $kemasan]);

        DB::transaction(fn () => $this->stock->post(
            $this->stock->lock([$katalog->id])->first(), StockMovementType::Initial, $jumlah, null, ['source_reference' => "AWAL-{$nama}"],
        ));

        return $saldo->refresh();
    };
    $this->rj45 = ($this->barang)('Konektor RJ45', 10);

    $this->ajukan = fn (int $jumlah, ?User $siswa = null, ?StockBalance $saldo = null): Borrowing => $this->minta
        ->request($siswa ?? $this->student, 'Praktik krimping', [($saldo ?? $this->rj45)->catalog_item_id => $jumlah]);
    $this->setujui = fn (Borrowing $borrowing, int $jumlah): Borrowing => $this->minta
        ->approve($borrowing, $this->toolman, [$borrowing->items()->sole()->id => $jumlah]);
    $this->saldo = fn (): int => $this->rj45->fresh()->quantity;

    // Saldo selalu sama dengan jumlah pergerakannya.
    $this->cocok = function (): void {
        foreach (StockBalance::all() as $saldo) {
            expect($saldo->quantity)->toBe((int) StockMovement::where('catalog_item_id', $saldo->catalog_item_id)->sum('quantity'));
        }
    };

    $this->petugas = function (?User $user = null): void {
        Filament::setCurrentPanel('admin');
        $this->actingAs($user ?? $this->toolman);
    };
    $this->katalog = function (?User $user = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($user ?? $this->student);

        return Livewire::test(Katalog::class);
    };
});

it('menjalankan alur Minta: ajukan, tentukan jumlah, serahkan, selesai', function () {
    $borrowing = ($this->ajukan)(5);
    expect($borrowing->transaction_number)->toStartWith('PMT-')
        ->and($borrowing->fresh()->type)->toBe(BorrowingType::Request)
        ->and(($this->saldo)())->toBe(10);

    ($this->setujui)($borrowing, 3);
    expect(($this->saldo)())->toBe(10)->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Approved);

    $this->minta->handover($borrowing, $this->toolman, 'Diambil sendiri');

    $item = $borrowing->items()->sole();
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Completed)
        ->and($item->item_status)->toBe(BorrowingItemStatus::Completed)
        ->and($item->borrowing_type)->toBe('request')
        ->and([$item->quantity_approved, (int) $item->quantity_issued, (int) $item->quantity_consumed, (int) $item->quantity_returned])->toBe([3, 3, 3, 0])
        ->and(($this->saldo)())->toBe(7);

    $gerak = StockMovement::where('type', 'handover')->sole();
    expect($gerak)->quantity->toBe(-3)->borrowing_item_id->toBe($item->id)->created_by->toBe($this->toolman->id)->note->toBe('Diambil sendiri');
    ($this->cocok)();
});

it('tidak punya tenggat, pengembalian, atau pemeriksaan', function () {
    $borrowing = ($this->ajukan)(5);
    $flow = app(BorrowingWorkflow::class);
    $item = $borrowing->items()->sole();

    expect($borrowing->fresh())->requested_due_at->toBeNull()->approved_due_at->toBeNull()->dueAt()->toBeNull()->isPastDue()->toBeFalse()
        ->and(fn () => $flow->approve($borrowing, $this->toolman, [$item->id => Asset::factory()->create()->id], now()->addDay()))->toThrow(WorkflowException::class);

    ($this->setujui)($borrowing, 5);
    expect(fn () => $flow->checkout($borrowing, $this->toolman))->toThrow(WorkflowException::class);

    $this->minta->handover($borrowing, $this->toolman);
    expect(fn () => $flow->receive($borrowing, $this->toolman, [$item->id]))->toThrow(WorkflowException::class)
        ->and(fn () => $flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good))->toThrow(WorkflowException::class)
        ->and(Inspection::count())->toBe(0);
});

it('menegakkan tenggat kosong untuk Minta dan wajib untuk Pinjam di database', function (array $isi) {
    expect(fn () => DB::transaction(fn () => DB::table('borrowings')->insert([
        'transaction_number' => 'X', 'user_id' => $this->student->id, 'purpose' => 'x', 'requested_at' => now(), 'status' => 'pending_approval', ...$isi,
    ])))->toThrow(QueryException::class, 'borrowings_type_due_check');
})->with([
    'minta bertenggat' => fn () => ['type' => 'request', 'requested_due_at' => now()],
    'pinjam tanpa tenggat' => fn () => ['type' => 'loan', 'requested_due_at' => null],
]);

it('menolak transaksi Pinjam di alur Minta', function () {
    $unit = Asset::factory()->create();
    $pinjam = app(BorrowingWorkflow::class)->request($this->student, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);

    expect(fn () => $this->minta->approve($pinjam, $this->toolman, [$pinjam->items()->sole()->id => 1]))->toThrow(WorkflowException::class, 'peminjaman')
        ->and(fn () => $this->minta->handover($pinjam, $this->toolman))->toThrow(WorkflowException::class, 'peminjaman');
});

it('tidak membatasi satu unit per jenis dan mengizinkan beberapa permintaan', function () {
    expect(($this->ajukan)(4)->items()->count())->toBe(1);
    expect(($this->ajukan)(4)->items()->count())->toBe(1);
    expect(Borrowing::where('type', 'request')->count())->toBe(2);
});

it('menolak jumlah yang diajukan bila tidak sah', function (int $jumlah, string $pesan) {
    expect(fn () => ($this->ajukan)($jumlah))->toThrow(WorkflowException::class, $pesan);
    expect(Borrowing::count())->toBe(0);
})->with([[0, 'minimal 1'], [-2, 'minimal 1'], [11, 'hanya tersedia 10 bungkus (@50 pcs)']]);

it('menolak stok 0, jenis arsip, dan barang pinjaman', function () {
    $habis = ($this->barang)('Sleeve', 0);
    $arsip = ($this->barang)('Solasi', 5, ['is_active' => false]);
    $pinjaman = Asset::factory()->create();

    expect(fn () => ($this->ajukan)(1, null, $habis))->toThrow(WorkflowException::class, 'Sleeve habis')
        ->and(fn () => ($this->ajukan)(1, null, $arsip))->toThrow(WorkflowException::class, 'tidak dapat diminta')
        ->and(fn () => $this->minta->request($this->student, 'x', [$pinjaman->catalog_item_id => 1]))->toThrow(WorkflowException::class, 'tidak dapat diminta')
        ->and(fn () => app(BorrowingWorkflow::class)->request($this->student, 'x', now()->addDay(), [$this->rj45->catalog_item_id => 1]))
        ->toThrow(WorkflowException::class, 'tidak dapat dipinjam');
});

it('menegakkan max_per_request saat mengajukan dan saat menyetujui', function () {
    $this->rj45->catalogItem->update(['max_per_request' => 4]);
    expect(fn () => ($this->ajukan)(5))->toThrow(WorkflowException::class, 'maksimal 4 bungkus (@50 pcs) per permintaan');

    $borrowing = ($this->ajukan)(4);
    // Batasnya diturunkan setelah diajukan.
    $this->rj45->catalogItem->update(['max_per_request' => 2]);
    expect(fn () => ($this->setujui)($borrowing, 3))->toThrow(WorkflowException::class, 'maksimal 2');
    expect(($this->setujui)($borrowing, 2)->status)->toBe(BorrowingStatus::Approved);
});

it('tidak mengizinkan Toolman menaikkan jumlah di atas permintaan, juga di database', function () {
    $borrowing = ($this->ajukan)(3);

    expect(fn () => ($this->setujui)($borrowing, 4))->toThrow(WorkflowException::class, 'tidak boleh melebihi yang diminta')
        ->and(fn () => ($this->setujui)($borrowing, -1))->toThrow(WorkflowException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('borrowing_items')->update(['quantity_approved' => 4])))
        ->toThrow(QueryException::class, 'borrowing_items_approved_check');
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::PendingApproval)
        ->and($borrowing->items()->sole()->quantity_approved)->toBeNull();
});

it('tidak menyetujui melebihi yang tersedia, dikurangi yang sudah disetujui', function () {
    $a = ($this->ajukan)(8);
    $b = ($this->ajukan)(8, User::factory()->create());
    ($this->setujui)($a, 8);

    expect(fn () => ($this->setujui)($b, 3))->toThrow(WorkflowException::class, 'hanya tersedia 2 bungkus (@50 pcs)');
    expect(fn () => ($this->ajukan)(3, User::factory()->create()))->toThrow(WorkflowException::class, 'hanya tersedia 2 bungkus');
    expect(($this->setujui)($b, 2)->status)->toBe(BorrowingStatus::Approved);
});

it('memberi sebagian barang, dan menolak bila semuanya 0', function () {
    $kabel = ($this->barang)('Kabel UTP', 5, [], 'roll', null);
    $borrowing = $this->minta->request($this->student, 'Praktik', [$this->rj45->catalog_item_id => 2, $kabel->catalog_item_id => 1]);
    $items = $borrowing->items()->pluck('id', 'catalog_item_id');
    $jumlah = fn (int $rj, int $utp): array => [$items[$this->rj45->catalog_item_id] => $rj, $items[$kabel->catalog_item_id] => $utp];

    expect(fn () => $this->minta->approve($borrowing, $this->toolman, $jumlah(0, 0)))->toThrow(WorkflowException::class, 'Gunakan Tolak');
    expect(fn () => $this->minta->approve($borrowing, $this->toolman, []))->toThrow(WorkflowException::class, 'Isi jumlah');

    $this->minta->approve($borrowing, $this->toolman, $jumlah(2, 0));
    $this->minta->handover($borrowing, $this->toolman);

    expect($kabel->fresh()->quantity)->toBe(5)->and(($this->saldo)())->toBe(8)
        ->and($borrowing->items()->pluck('item_status', 'catalog_item_id')->all())->toBe([
            $this->rj45->catalog_item_id => BorrowingItemStatus::Completed, $kabel->catalog_item_id => BorrowingItemStatus::Rejected,
        ])
        ->and(StockMovement::where('type', 'handover')->count())->toBe(1);
});

it('menolak permintaan dengan alasan tanpa mengubah stok', function () {
    $borrowing = ($this->ajukan)(3);
    app(BorrowingWorkflow::class)->reject($borrowing, $this->toolman, 'Dipakai ujian');

    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Rejected)->and(($this->saldo)())->toBe(10);
});

it('tidak menyerahkan dua kali dari objek lama', function () {
    $borrowing = ($this->setujui)(($this->ajukan)(6), 6);
    $lama = Borrowing::find($borrowing->id);

    $this->minta->handover($borrowing, $this->toolman);
    expect(fn () => $this->minta->handover($lama, $this->toolman))->toThrow(WorkflowException::class, 'tidak sedang menunggu diambil');

    expect(($this->saldo)())->toBe(4)->and(StockMovement::where('type', 'handover')->count())->toBe(1);
});

it('menolak serah-terima bila stok turun setelah disetujui, tanpa penulisan sebagian', function () {
    $a = ($this->setujui)(($this->ajukan)(6), 6);
    $b = ($this->setujui)(($this->ajukan)(4, User::factory()->create()), 4);
    $this->stock->correct($this->rj45, $this->toolman, 10, 7, 'Tiga bungkus basah');

    $this->minta->handover($a, $this->toolman);
    expect(fn () => $this->minta->handover($b, $this->toolman))->toThrow(WorkflowException::class, 'Stok Konektor RJ45 tidak cukup, sisa 1 bungkus (@50 pcs)');

    expect(($this->saldo)())->toBe(1)->and($b->fresh()->status)->toBe(BorrowingStatus::Approved)
        ->and($b->items()->sole()->item_status)->toBe(BorrowingItemStatus::Approved);
    ($this->cocok)();
});

it('mengunci saldo sehingga dua serah-terima bersamaan tidak membuat stok negatif', function () {
    // Koneksi kedua adalah petugas lain. Datanya harus tersimpan sungguhan supaya terlihat kedua koneksi.
    config(['database.connections.pgsql_lain' => config('database.connections.pgsql')]);
    $lain = DB::connection('pgsql_lain');
    $kategori = $lain->table('categories')->insertGetId(['name' => 'Tes bersamaan', 'is_active' => true]);
    $katalog = $lain->table('catalog_items')->insertGetId([
        'category_id' => $kategori, 'name' => 'Kabel bersamaan', 'tracking_mode' => 'quantity', 'unit' => 'roll',
        'is_consumable' => true, 'is_returnable' => false,
    ]);
    $lain->table('stock_balances')->insert(['catalog_item_id' => $katalog, 'quantity' => 5, 'unit' => 'roll']);

    // Berjalan setelah transaksi tes dibatalkan, jadi barisnya sudah tidak terkunci.
    $this->beforeApplicationDestroyed(function () use ($lain, $kategori, $katalog): void {
        while ($lain->transactionLevel() > 0) {
            $lain->rollBack();
        }
        $lain->table('stock_balances')->where('catalog_item_id', $katalog)->delete();
        $lain->table('catalog_items')->where('id', $katalog)->delete();
        $lain->table('categories')->where('id', $kategori)->delete();
        $lain->disconnect();
    });

    $borrowing = $this->minta->request($this->student, 'Praktik', [$katalog => 3]);
    // Disetujui langsung di tabel, karena approve() akan menahan kunci saldo sampai tes selesai.
    $borrowing->items()->sole()->update(['quantity_approved' => 3, 'item_status' => BorrowingItemStatus::Approved]);
    $borrowing->update(['status' => BorrowingStatus::Approved]);

    $lain->beginTransaction();
    expect($lain->table('stock_balances')->where('catalog_item_id', $katalog)->lockForUpdate()->value('quantity'))->toBe(5);

    // Serah-terima kedua harus menunggu yang pertama. Batas tunggu dipendekkan supaya terlihat sebagai galat.
    DB::statement("SET LOCAL lock_timeout = '300ms'");
    expect(fn () => $this->minta->handover($borrowing, $this->toolman))->toThrow(QueryException::class, 'lock timeout');

    $lain->table('stock_balances')->where('catalog_item_id', $katalog)->update(['quantity' => 1]);
    $lain->commit();

    expect(fn () => $this->minta->handover($borrowing, $this->toolman))->toThrow(WorkflowException::class, 'tidak cukup, sisa 1 roll');
    expect(StockBalance::where('catalog_item_id', $katalog)->value('quantity'))->toBe(1)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Approved);
});

it('menolak saldo negatif dan pergerakan yang tidak sah di database', function () {
    expect(fn () => DB::transaction(fn () => DB::table('stock_balances')->update(['quantity' => -1])))
        ->toThrow(QueryException::class, 'stock_balances_quantity_check');

    $sisip = fn (array $isi) => fn () => DB::transaction(fn () => DB::table('stock_movements')->insert([
        'catalog_item_id' => $this->rj45->catalog_item_id, 'created_by' => $this->toolman->id, 'created_at' => now(), ...$isi,
    ]));
    expect($sisip(['type' => 'add', 'quantity' => -1]))->toThrow(QueryException::class, 'stock_movements_quantity_check')
        ->and($sisip(['type' => 'correction', 'quantity' => -1]))->toThrow(QueryException::class, 'stock_movements_note_check')
        ->and($sisip(['type' => 'handover', 'quantity' => -1]))->toThrow(QueryException::class, 'stock_movements_handover_check')
        ->and($sisip(['type' => 'add', 'quantity' => 1, 'created_by' => null]))->toThrow(QueryException::class, 'stock_movements_actor_check')
        ->and($sisip(['type' => 'initial', 'quantity' => 1, 'source_reference' => 'AWAL-Konektor RJ45']))->toThrow(QueryException::class, 'stock_movements_initial_source_unique');
});

it('memblokir Minta karena sanksi, dan tetap menyimpan waktu mulainya', function () {
    $flow = app(BorrowingWorkflow::class);
    $unit = Asset::factory()->create();
    $pinjam = $flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $item = $pinjam->items()->sole();
    $flow->approve($pinjam, $this->toolman, [$item->id => $unit->id], now()->addHour());
    $flow->checkout($pinjam, $this->toolman);

    $this->travel(2)->hours();
    // Lewat tenggat dan belum kembali.
    expect(fn () => ($this->ajukan)(1))->toThrow(WorkflowException::class, 'dulu, sudah terlambat');

    $flow->receive($pinjam, $this->toolman, [$item->id]);
    ($this->katalog)()->call('pilihTab', 'minta')
        ->call('tambahMinta', $this->rj45->catalog_item_id)
        ->assertSet('keranjangMinta', [])->assertNotified('Belum bisa meminta');
    expect(fn () => ($this->ajukan)(1))->toThrow(WorkflowException::class, 'pernah terlambat');

    expect(BorrowingSanction::sole()->starts_at)->not->toBeNull()
        ->and(Borrowing::where('type', 'request')->count())->toBe(0);
});

it('menampilkan tab Pinjam dan Minta dengan satuan dan kemasan', function () {
    ($this->barang)('Sleeve', 0);
    $pinjaman = Asset::factory()->create();
    $namaPinjaman = $pinjaman->catalogItem()->value('name');

    ($this->katalog)()->assertSee($namaPinjaman)->assertDontSee('Konektor RJ45')
        ->call('pilihTab', 'minta')
        ->assertSee('Konektor RJ45')->assertSee('Tersedia 10 bungkus (@50 pcs)')
        ->assertSee('Sleeve')->assertSee('Habis')->assertDontSee($namaPinjaman);
});

it('mengajukan Minta lewat layar dan menolak stok 0', function () {
    $habis = ($this->barang)('Sleeve', 0);

    ($this->katalog)()->call('pilihTab', 'minta')
        ->call('tambahMinta', $habis->catalog_item_id)->assertSet('keranjangMinta', [])
        ->call('tambahMinta', $this->rj45->catalog_item_id)
        ->callAction('ajukanMinta', ["jumlah_{$this->rj45->catalog_item_id}" => 11, 'purpose' => 'Praktik'])
        ->assertHasFormErrors(["jumlah_{$this->rj45->catalog_item_id}"]);
    expect(Borrowing::count())->toBe(0);

    ($this->katalog)()->call('tambahMinta', $this->rj45->catalog_item_id)
        ->callAction('ajukanMinta', ["jumlah_{$this->rj45->catalog_item_id}" => 4, 'purpose' => 'Praktik'])
        ->assertHasNoFormErrors();
    expect((int) Borrowing::sole()->items()->sole()->quantity_requested)->toBe(4);

    Livewire::test(PinjamanSaya::class)
        ->assertSee('4 bungkus (@50 pcs) Konektor RJ45')->assertSee('diminta 4 bungkus (@50 pcs)')
        ->assertDontSee('Waktu kembali yang diminta');
});

it('memproses Minta lewat layar Toolman', function () {
    $borrowing = ($this->ajukan)(5);
    $isian = "jumlah_{$borrowing->items()->sole()->id}";
    ($this->petugas)();

    Livewire::test(AntreanPersetujuan::class)->assertSee('tanpa waktu kembali')->assertSee('5 bungkus (@50 pcs)')
        ->callAction(TestAction::make('tinjau')->table($borrowing), [$isian => 6])->assertHasFormErrors([$isian]);
    Livewire::test(AntreanPersetujuan::class)
        ->callAction(TestAction::make('tinjau')->table($borrowing), [$isian => 2])->assertHasNoFormErrors();
    Livewire::test(AntreanSiapDiambil::class)
        ->callAction(TestAction::make('serahkan')->table($borrowing))->assertHasNoFormErrors();

    expect(($this->saldo)())->toBe(8)->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('menampilkan transaksi tanpa tenggat di semua layar petugas', function () {
    $borrowing = ($this->ajukan)(5);
    ($this->petugas)();

    Livewire::test(ListBorrowings::class)->assertCanSeeTableRecords([$borrowing])->assertSee('Minta');
    Livewire::test(ListBorrowings::class)->filterTable('type', 'loan')->assertCanNotSeeTableRecords([$borrowing]);
    Livewire::test(ListBorrowings::class)->filterTable('type', 'request')->assertCanSeeTableRecords([$borrowing]);
    Livewire::test(ListBorrowings::class)->filterTable('tenggat', 'lewat')->assertCanNotSeeTableRecords([$borrowing]);
    Livewire::test(ViewBorrowing::class, ['record' => $borrowing->id])
        ->assertSee('Diminta 5 bungkus (@50 pcs)')->assertDontSee('Waktu kembali yang disetujui');
    Livewire::test(ViewUser::class, ['record' => $this->student->id])->assertSee('5 bungkus (@50 pcs)');
    $this->get('/admin/meja')->assertOk()->assertSee('Stok menipis (0)');

    ($this->setujui)($borrowing, 5);
    expect(app(StudentHistory::class)->borrowedCount($this->student))->toBe(0);
});

it('menambah dan mengoreksi stok lewat menu Stok', function () {
    ($this->petugas)();
    $aksi = fn (string $nama) => TestAction::make($nama)->table($this->rj45);

    Livewire::test(ManageStock::class)->assertCanSeeTableRecords([$this->rj45])->assertSee('10 bungkus (@50 pcs)')
        ->callAction($aksi('tambahStok'), ['quantity' => 5])->assertHasNoFormErrors();
    expect(($this->saldo)())->toBe(15);

    Livewire::test(ManageStock::class)->callAction($aksi('tambahStok'), ['quantity' => 0])->assertHasFormErrors(['quantity']);
    Livewire::test(ManageStock::class)->callAction($aksi('tambahStok'), ['quantity' => 1.5])->assertHasFormErrors(['quantity']);
    Livewire::test(ManageStock::class)->callAction($aksi('koreksiStok'), ['actual' => 12, 'note' => ''])->assertHasFormErrors(['note']);
    Livewire::test(ManageStock::class)->callAction($aksi('koreksiStok'), ['actual' => 12, 'note' => 'Hitung ulang'])->assertHasNoFormErrors();

    expect(($this->saldo)())->toBe(12)
        ->and(StockMovement::where('type', 'correction')->sole())->quantity->toBe(-3)->note->toBe('Hitung ulang')
        ->and(AuditLog::whereIn('action', ['stock.added', 'stock.corrected'])->count())->toBe(2);
    Livewire::test(ManageStock::class)->mountAction($aksi('riwayatStok'))->assertMountedActionModalSee(['Hitung ulang', '+5 bungkus (@50 pcs)', 'Stok awal']);
    ($this->cocok)();
});

it('mewajibkan catatan koreksi dan menolak hitungan dari saldo lama', function () {
    expect(fn () => $this->stock->correct($this->rj45, $this->toolman, 10, 8, '  '))->toThrow(WorkflowException::class, 'Catatan koreksi wajib')
        ->and(fn () => $this->stock->correct($this->rj45, $this->toolman, 9, 8, 'x'))->toThrow(WorkflowException::class, 'Saldo baru saja berubah')
        ->and(fn () => $this->stock->correct($this->rj45, $this->toolman, 10, -1, 'x'))->toThrow(WorkflowException::class)
        ->and(fn () => $this->stock->correct($this->rj45, $this->toolman, 10, 10, 'x'))->toThrow(WorkflowException::class, 'sama dengan saldo')
        ->and(fn () => $this->stock->add($this->rj45, $this->toolman, -3))->toThrow(WorkflowException::class);
    expect(($this->saldo)())->toBe(10)->and(StockMovement::count())->toBe(1);
});

it('tidak bisa mengubah atau menghapus pergerakan stok', function () {
    $gerak = StockMovement::sole();
    $admin = User::factory()->role(RoleName::Admin)->create();

    foreach ([$admin, $this->toolman, $this->kaprog] as $user) {
        foreach (['update', 'delete'] as $hak) {
            expect($user->can($hak, $gerak))->toBeFalse()->and($user->can($hak, $this->rj45))->toBeFalse();
        }
        expect($user->can('create', StockMovement::class))->toBeFalse()->and($user->can('deleteAny', StockMovement::class))->toBeFalse();
    }
    expect(fn () => $gerak->update(['quantity' => 99]))->toThrow(LogicException::class)
        ->and(fn () => $gerak->fresh()->delete())->toThrow(LogicException::class)
        ->and(StockMovement::sole()->quantity)->toBe(10);

    ($this->petugas)($admin);
    foreach (['edit', 'delete'] as $aksi) {
        Livewire::test(ManageStock::class)
            ->call('mountAction', $aksi, [], ['table' => true, 'recordKey' => (string) $this->rj45->id])
            ->assertSet('mountedActions', [])->call('callMountedAction');
    }
    expect(StockMovement::count())->toBe(1);
});

it('membatasi Kaprog hanya membaca stok, Toolman tidak bisa meminta, dan siswa tidak bisa membukanya', function () {
    ($this->petugas)($this->kaprog);
    $this->get('/admin/stok')->assertOk()->assertSee('Konektor RJ45');

    $halaman = Livewire::test(ManageStock::class)->assertActionVisible(TestAction::make('riwayatStok')->table($this->rj45));
    foreach (['tambahStok', 'koreksiStok'] as $aksi) {
        $halaman->assertActionHidden(TestAction::make($aksi)->table($this->rj45))
            ->call('mountAction', $aksi, [], ['table' => true, 'recordKey' => (string) $this->rj45->id])
            ->assertSet('mountedActions', [])->call('callMountedAction');
    }

    $borrowing = ($this->ajukan)(2);
    foreach ([$this->kaprog, $this->student] as $user) {
        expect(fn () => $this->stock->add($this->rj45, $user, 1))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->stock->correct($this->rj45, $user, 10, 1, 'x'))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->minta->approve($borrowing, $user, [$borrowing->items()->sole()->id => 1]))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->minta->handover($borrowing, $user))->toThrow(AuthorizationException::class);
    }
    expect(fn () => ($this->ajukan)(1, $this->toolman))->toThrow(AuthorizationException::class)
        ->and(Gate::forUser($this->student)->allows('viewAny', StockBalance::class))->toBeFalse();
    $this->actingAs($this->student)->get('/admin/stok')->assertRedirect('/siswa');
});

it('menampilkan Stok menipis menurut ambang', function () {
    $tepat = ($this->barang)('Tepat ambang', 5, ['low_stock_threshold' => 5]);
    $bawah = ($this->barang)('Di bawah ambang', 4, ['low_stock_threshold' => 5]);
    $nol = ($this->barang)('Ambang nol', 0, ['low_stock_threshold' => 0]);
    $atas = ($this->barang)('Di atas ambang', 6, ['low_stock_threshold' => 5]);
    $tanpa = ($this->barang)('Tanpa ambang', 0);
    $arsip = ($this->barang)('Arsip', 0, ['low_stock_threshold' => 5, 'is_active' => false]);
    ($this->petugas)();

    Livewire::test(AntreanStokMenipis::class)
        ->assertSee('Stok menipis (3)')
        ->assertCanSeeTableRecords([$nol, $bawah, $tepat], inOrder: true)
        ->assertCanNotSeeTableRecords([$atas, $tanpa, $arsip])
        ->callAction(TestAction::make('tambahStok')->table($tepat), ['quantity' => 1])->assertHasNoFormErrors();
    Livewire::test(AntreanStokMenipis::class)->assertSee('Stok menipis (2)')->assertCanNotSeeTableRecords([$tepat]);
});

it('mengatur batas dan ambang di Katalog', function () {
    ($this->petugas)();
    Livewire::test(ManageCatalogItems::class)
        ->assertSee('10 bungkus (@50 pcs)')
        ->callAction(TestAction::make('edit')->table($this->rj45->catalogItem()->first()), ['max_per_request' => 3, 'low_stock_threshold' => 2])
        ->assertHasNoFormErrors();

    expect($this->rj45->catalogItem()->first())->max_per_request->toBe(3)->low_stock_threshold->toBe(2)->is_consumable->toBeTrue();
});

it('menolak aset untuk jenis habis pakai', function () {
    expect(fn () => app(AssetRegistry::class)->create([
        'catalog_item_id' => $this->rj45->catalog_item_id, 'location_id' => Location::factory()->create()->id,
        'inventory_number' => 'TES-1', 'condition_status' => ConditionStatus::Good, 'operational_status' => OperationalStatus::Ready,
    ], $this->toolman))->toThrow(WorkflowException::class, 'menu Stok');
    expect(Asset::count())->toBe(0);
});

it('tidak menyentuh stok nyata saat demo-reset, termasuk serah-terimanya', function () {
    $this->stock->add($this->rj45, $this->toolman, 5);
    $borrowing = ($this->setujui)(($this->ajukan)(6), 6);
    $this->minta->handover($borrowing, $this->toolman);
    $this->stock->correct($this->rj45, $this->toolman, 9, 8, 'Hitung ulang');

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();

    expect(Borrowing::find($borrowing->id))->not->toBeNull()->and(($this->saldo)())->toBe(8)
        ->and(StockMovement::where('catalog_item_id', $this->rj45->catalog_item_id)->orderBy('id')->pluck('type')->map->value->all())->toBe(['initial', 'add', 'handover', 'correction']);
    ($this->cocok)();
});
