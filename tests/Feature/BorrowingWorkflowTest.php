<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create();
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->units = Asset::factory()->count(3)->for($this->laptop, 'catalogItem')->create();
    $this->router = CatalogItem::factory()->create(['name' => 'Router']);
    $this->routerUnit = Asset::factory()->for($this->router, 'catalogItem')->create();
    $this->due = now()->addDays(2);

    $this->ask = fn (int $quantity = 1, ?User $student = null) => $this->flow
        ->request($student ?? $this->student, 'Praktik jaringan', $this->due, [$this->laptop->id => $quantity]);

    // Dua barang berbeda, karena satu barang paling banyak satu unit per siswa.
    $this->askTwo = fn () => $this->flow
        ->request($this->student, 'Praktik jaringan', $this->due, [$this->laptop->id => 1, $this->router->id => 1]);

    $this->approveWith = function (Borrowing $borrowing, Asset ...$assets) {
        $allocations = $borrowing->items->pluck('id')->combine(collect($assets)->pluck('id'))->all();

        return $this->flow->approve($borrowing, $this->toolman, $allocations, $this->due);
    };
});

it('mencatat pengajuan multi-item tanpa menentukan unit', function () {
    $borrowing = ($this->askTwo)();

    expect($borrowing->items)->toHaveCount(2)
        ->and($borrowing->items->pluck('asset_id')->filter())->toBeEmpty()
        ->and($borrowing->status)->toBe(BorrowingStatus::PendingApproval)
        ->and($borrowing->transaction_number)->toMatch('/^PJM-\d{8}-\d{4,}$/');
});

it('mengizinkan beberapa transaksi aktif untuk satu siswa', function () {
    ($this->approveWith)(($this->ask)(), $this->units[0]);
    $router = $this->flow->request($this->student, 'Praktik', $this->due, [$this->router->id => 1]);
    ($this->approveWith)($router, $this->routerUnit);

    expect(Borrowing::where('status', BorrowingStatus::Approved)->count())->toBe(2);
});

it('menolak pengajuan melebihi unit tersedia', function () {
    $this->units[0]->update(['operational_status' => OperationalStatus::PermanentPlacement]);
    $this->units[1]->update(['condition_status' => ConditionStatus::Damaged]);
    ($this->ask)(1, User::factory()->create());
    $this->units[2]->update(['operational_status' => OperationalStatus::Maintenance]);

    ($this->ask)();
})->throws(WorkflowException::class, 'hanya tersedia 0 unit');

it('menolak tenggat yang sudah lewat, tujuan kosong, dan keranjang kosong', function (Closure $call) {
    expect(fn () => $call($this))->toThrow(WorkflowException::class);
    expect(Borrowing::count())->toBe(0);
})->with([
    'tenggat lewat' => [fn ($t) => $t->flow->request($t->student, 'x', now()->subMinute(), [$t->laptop->id => 1])],
    'tujuan kosong' => [fn ($t) => $t->flow->request($t->student, '  ', $t->due, [$t->laptop->id => 1])],
    'keranjang kosong' => [fn ($t) => $t->flow->request($t->student, 'x', $t->due, [])],
    'jumlah nol' => [fn ($t) => $t->flow->request($t->student, 'x', $t->due, [$t->laptop->id => 0])],
]);

it('tidak mengalokasikan satu aset ke dua transaksi aktif', function () {
    $first = ($this->ask)();
    $second = ($this->ask)(1, User::factory()->create());
    ($this->approveWith)($first, $this->units[0]);

    expect(fn () => ($this->approveWith)($second, $this->units[0]))->toThrow(WorkflowException::class, 'baru saja dialokasikan');
    expect($second->fresh()->status)->toBe(BorrowingStatus::PendingApproval);

    // Tetap terkunci sampai pemeriksaan selesai.
    $this->flow->checkout($first, $this->toolman);
    expect(fn () => ($this->approveWith)($second, $this->units[0]))->toThrow(WorkflowException::class);
    $this->flow->receive($first, $this->toolman, $first->items->pluck('id')->all());
    expect(fn () => ($this->approveWith)($second, $this->units[0]))->toThrow(WorkflowException::class);
});

it('menolak unit yang sama dipilih dua kali dalam satu transaksi', function () {
    ($this->approveWith)(($this->askTwo)(), $this->units[0], $this->units[0]);
})->throws(WorkflowException::class, 'dua kali');

it('menolak unit dari barang lain dan alokasi yang tidak lengkap', function () {
    $borrowing = ($this->askTwo)();

    expect(fn () => ($this->approveWith)($borrowing, $this->units[0], Asset::factory()->create()))->toThrow(WorkflowException::class, 'tidak sesuai');
    expect(fn () => $this->flow->approve($borrowing, $this->toolman, [$borrowing->items[0]->id => $this->units[0]->id], $this->due))
        ->toThrow(WorkflowException::class, 'setiap barang');
});

it('menolak alokasi aset yang tidak layak', function (array $state, string $message) {
    $borrowing = ($this->ask)();
    $this->units[0]->update($state);

    expect(fn () => ($this->approveWith)($borrowing, $this->units[0]))->toThrow(WorkflowException::class, $message);
})->with([
    'terpasang tetap' => [['operational_status' => 'permanent_placement'], 'terpasang tetap'],
    'tidak dapat dipakai' => [['operational_status' => 'unusable'], 'tidak dapat dipakai'],
    'rusak berat' => [['condition_status' => 'damaged'], 'rusak berat'],
    'kondisi belum diperiksa' => [['condition_status' => 'unknown'], 'belum diperiksa'],
    'dalam perbaikan' => [['operational_status' => 'maintenance'], 'dalam perbaikan'],
    'sedang diisi daya' => [['operational_status' => 'charging'], 'diisi daya'],
    'menunggu pemeriksaan' => [['operational_status' => 'pending_inspection'], 'menunggu pemeriksaan'],
    'sedang dipinjam' => [['operational_status' => 'borrowed'], 'sedang dipinjam'],
    'diarsipkan' => [['is_active' => false], 'diarsipkan'],
]);

it('baru mengubah aset menjadi dipinjam saat serah-terima, bukan saat disetujui', function () {
    $borrowing = ($this->approveWith)(($this->ask)(), $this->units[0]);
    expect($this->units[0]->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and(CatalogItem::withAvailableCount()->find($this->laptop->id)->available_count)->toBe(2);

    $this->flow->checkout($borrowing, $this->toolman);
    expect($this->units[0]->fresh()->operational_status)->toBe(OperationalStatus::Borrowed)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Active);
});

it('memeriksa ulang kelayakan saat serah-terima dan membatalkan seluruhnya bila gagal', function () {
    $borrowing = ($this->approveWith)(($this->askTwo)(), $this->units[0], $this->routerUnit);
    $this->routerUnit->update(['condition_status' => ConditionStatus::Damaged]);

    expect(fn () => $this->flow->checkout($borrowing, $this->toolman))->toThrow(WorkflowException::class);
    expect($this->units[0]->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Approved);
});

it('membuat aset tersedia lagi hanya setelah pemeriksaan selesai', function () {
    $borrowing = ($this->approveWith)(($this->ask)(), $this->units[0]);
    $this->flow->checkout($borrowing, $this->toolman);
    $item = $borrowing->items()->first();

    $this->flow->receive($borrowing, $this->toolman, [$item->id]);
    $inspection = $item->returnInspection()->first();

    expect($this->units[0]->fresh()->operational_status)->toBe(OperationalStatus::PendingInspection)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::ReturnReceived)
        ->and($inspection->received_at)->not->toBeNull()
        ->and($inspection->completed_at)->toBeNull();

    $this->travel(3)->hours();
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    $inspection->refresh();

    expect($this->units[0]->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Completed)
        ->and($inspection->completed_at->gt($inspection->received_at))->toBeTrue();
});

it('mengirim aset rusak ke perbaikan dan item ke tindak lanjut', function () {
    $borrowing = ($this->approveWith)(($this->ask)(), $this->units[0]);
    $this->flow->checkout($borrowing, $this->toolman);
    $item = $borrowing->items()->first();
    $this->flow->receive($borrowing, $this->toolman, [$item->id]);

    expect(fn () => $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged))
        ->toThrow(WorkflowException::class, 'Catatan kerusakan');

    $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Engsel patah');

    expect($this->units[0]->fresh())
        ->operational_status->toBe(OperationalStatus::Maintenance)
        ->condition_status->toBe(ConditionStatus::Damaged)
        ->and($item->fresh()->item_status)->toBe(BorrowingItemStatus::FollowUp)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::FollowUp);
});

it('menolak hasil layak dengan kondisi rusak', function () {
    $borrowing = ($this->approveWith)(($this->ask)(), $this->units[0]);
    $this->flow->checkout($borrowing, $this->toolman);
    $item = $borrowing->items()->first();
    $this->flow->receive($borrowing, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Damaged);
})->throws(WorkflowException::class);

it('menyelesaikan transaksi hanya jika semua item selesai', function () {
    $borrowing = ($this->approveWith)(($this->askTwo)(), $this->units[0], $this->routerUnit);
    $this->flow->checkout($borrowing, $this->toolman);
    [$a, $b] = $borrowing->items()->get()->all();

    $this->flow->receive($borrowing, $this->toolman, [$a->id]);
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Active);

    $this->flow->inspect($a, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Active);

    $this->flow->receive($borrowing, $this->toolman, [$b->id]);
    $this->flow->inspect($b, $this->toolman, InspectionResult::Passed, ConditionStatus::Fair);
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('menolak penolakan tanpa alasan', function (?string $reason) {
    $borrowing = ($this->ask)();

    expect(fn () => $this->flow->reject($borrowing, $this->toolman, $reason))->toThrow(WorkflowException::class, 'Alasan penolakan');
    expect($borrowing->fresh()->status)->toBe(BorrowingStatus::PendingApproval);
})->with([null, '', '   ']);

it('mencatat penolakan dengan alasan', function () {
    $borrowing = $this->flow->reject(($this->ask)(), $this->toolman, 'Dipakai ujian');

    expect($borrowing->status)->toBe(BorrowingStatus::Rejected)
        ->and($borrowing->rejection_reason)->toBe('Dipakai ujian')
        ->and($borrowing->items()->pluck('item_status')->unique()->all())->toBe([BorrowingItemStatus::Rejected]);
});

it('menolak langkah yang diulang atau melompat', function () {
    $borrowing = ($this->ask)();
    expect(fn () => $this->flow->checkout($borrowing, $this->toolman))->toThrow(WorkflowException::class);

    ($this->approveWith)($borrowing, $this->units[0]);
    expect(fn () => ($this->approveWith)($borrowing, $this->units[1]))->toThrow(WorkflowException::class);
    expect(fn () => $this->flow->reject($borrowing, $this->toolman, 'x'))->toThrow(WorkflowException::class);

    $this->flow->checkout($borrowing, $this->toolman);
    expect(fn () => $this->flow->checkout($borrowing, $this->toolman))->toThrow(WorkflowException::class);

    $item = $borrowing->items()->first();
    expect(fn () => $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good))->toThrow(WorkflowException::class);

    $this->flow->receive($borrowing, $this->toolman, [$item->id]);
    expect(fn () => $this->flow->receive($borrowing, $this->toolman, [$item->id]))->toThrow(WorkflowException::class);
});

it('hanya mengizinkan Toolman dan Admin memproses', function (RoleName $role, bool $active, bool $allowed) {
    $actor = User::factory()->role($role)->create(['archived_at' => $active ? null : now()]);
    // Siswa berbeda untuk tiap pengajuan, karena barangnya sama.
    $ask = fn () => ($this->ask)(1, User::factory()->create());
    $calls = [
        fn () => $this->flow->approve($a = $ask(), $actor, [$a->items->first()->id => $this->units[0]->id], $this->due),
        fn () => $this->flow->reject($ask(), $actor, 'alasan'),
    ];

    $ready = ($this->approveWith)($ask(), $this->units[1]);
    $calls[] = fn () => $this->flow->checkout($ready, $actor);

    $out = ($this->approveWith)($ask(), $this->units[2]);
    $this->flow->checkout($out, $this->toolman);
    $item = $out->items()->first();
    $calls[] = fn () => $this->flow->receive($out, $actor, [$item->id]);
    $calls[] = function () use ($out, $item, $actor, $allowed) {
        if (! $allowed) {
            $this->flow->receive($out, $this->toolman, [$item->id]);
        }
        $this->flow->inspect($item, $actor, InspectionResult::Passed, ConditionStatus::Good);
    };

    foreach ($calls as $call) {
        $allowed
            ? expect($call)->not->toThrow(Throwable::class)
            : expect($call)->toThrow(AuthorizationException::class);
    }
})->with([
    'toolman' => [RoleName::Toolman, true, true],
    'admin' => [RoleName::Admin, true, true],
    'kaprog' => [RoleName::Kaprog, true, false],
    'siswa' => [RoleName::Student, true, false],
    'toolman nonaktif' => [RoleName::Toolman, false, false],
]);

it('hanya mengizinkan siswa aktif mengajukan', function () {
    ($this->ask)(1, $this->toolman);
})->throws(AuthorizationException::class);

it('menulis audit log untuk setiap langkah', function () {
    $borrowing = ($this->approveWith)(($this->ask)(), $this->units[0]);
    $this->flow->checkout($borrowing, $this->toolman);
    $item = $borrowing->items()->first();
    $this->flow->receive($borrowing, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    expect(AuditLog::orderBy('id')->pluck('action')->all())->toBe([
        'borrowing.requested', 'borrowing.approved', 'borrowing.checked_out', 'borrowing.received', 'borrowing.inspected',
    ]);
});

it('tidak mengizinkan status aset diubah manual saat terikat peminjaman', function () {
    $registry = app(AssetRegistry::class);
    ($this->approveWith)(($this->ask)(), $this->units[0]);

    expect(fn () => $registry->update($this->units[0], ['operational_status' => OperationalStatus::Maintenance], $this->toolman))
        ->toThrow(WorkflowException::class, 'terikat peminjaman');
    expect(fn () => $registry->update($this->units[1], ['operational_status' => OperationalStatus::Borrowed], $this->toolman))
        ->toThrow(WorkflowException::class, 'alur peminjaman');

    $registry->update($this->units[0], ['notes' => 'stiker baru'], $this->toolman);
    expect($this->units[0]->fresh()->notes)->toBe('stiker baru');
});

it('mengembalikan data demo ke kondisi awal', function () {
    $this->seed();
    $asset = Asset::firstWhere('inventory_number', 'DEMO-015');
    $borrowing = $this->flow->request($this->student, 'x', $this->due, [$asset->catalog_item_id => 1]);
    ($this->approveWith)($borrowing, $asset);
    $this->flow->checkout($borrowing, $this->toolman);

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(Borrowing::find($borrowing->id))->toBeNull()
        ->and($asset->fresh()->operational_status)->toBe(OperationalStatus::Ready);

    // Aset di luar data demo yang masih dipinjam tidak boleh ikut terhapus diam-diam.
    $nyata = ($this->approveWith)(($this->ask)(), $this->units[0]);
    $sebelum = Borrowing::count();
    $this->artisan('pikat:demo-reset --force')->assertFailed();
    expect(Borrowing::find($nyata->id))->not->toBeNull()->and(Borrowing::count())->toBe($sebelum);
});

it('menolak demo-reset di production', function () {
    $this->app['env'] = 'production';
    $this->artisan('pikat:demo-reset --force')->assertFailed();
});
