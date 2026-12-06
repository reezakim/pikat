<?php

use App\Enums\ConditionStatus;
use App\Enums\ExtensionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ListBorrowings;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\DueExtension;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\DueExtensionService;
use App\Services\StudentHistory;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    // Dipinjam 10.00, tenggat 11.00 WIB (04.00 UTC).
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
    $this->flow = app(BorrowingWorkflow::class);
    $this->extensions = app(DueExtensionService::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi', 'class_name' => 'XI TKJ 1']);
    $this->other = User::factory()->create(['class_name' => 'XI TKJ 2']);
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->unit = Asset::factory()->for($this->laptop, 'catalogItem')->create();

    $this->pinjam = function (): Borrowing {
        $borrowing = $this->flow->request($this->student, 'Praktik', now()->addHour(), [$this->laptop->id => 1]);
        $this->flow->approve($borrowing, $this->toolman, [$borrowing->items()->first()->id => $this->unit->id], now()->addHour());

        return $this->flow->checkout($borrowing, $this->toolman);
    };
    $this->borrowing = ($this->pinjam)();
    $this->wib = fn (string $jam): CarbonImmutable => CarbonImmutable::parse("2026-12-01 {$jam}", 'Asia/Jakarta')->utc();
    $this->minta = fn (string $jam = '13:00', ?User $student = null, ?string $alasan = 'Praktik belum selesai'): DueExtension => $this->extensions
        ->request($this->borrowing, $student ?? $this->student, ($this->wib)($jam), $alasan);
    $this->terima = fn () => $this->flow->receive($this->borrowing, $this->toolman, $this->borrowing->items()->pluck('id')->all());
    $this->tenggat = fn (): string => DB::table('borrowings')->where('id', $this->borrowing->id)->value('approved_due_at');
});

it('menyimpan permintaan tanpa mengubah tenggat', function () {
    $permintaan = ($this->minta)();

    expect($permintaan->status)->toBe(ExtensionStatus::Pending)
        ->and(DB::table('due_extensions')->value('requested_due_at'))->toBe('2026-12-01 06:00:00')
        ->and(($this->tenggat)())->toBe('2026-12-01 04:00:00')
        ->and(AuditLog::where('action', 'extension.requested')->count())->toBe(1);
});

it('tidak bisa diajukan setelah tenggat lewat', function () {
    $this->travelTo(($this->wib)('11:00:01'));

    expect(fn () => ($this->minta)())->toThrow(WorkflowException::class, 'Sudah terlambat, jadi tambah waktu tidak bisa diajukan lagi.');
    expect(DueExtension::count())->toBe(0);
});

it('masih bisa diajukan tepat di tenggat', function () {
    $this->travelTo(($this->wib)('11:00:00'));

    expect(($this->minta)()->status)->toBe(ExtensionStatus::Pending);
});

it('mewajibkan alasan dan tenggat baru setelah tenggat sekarang', function () {
    expect(fn () => ($this->minta)('13:00', null, '  '))->toThrow(WorkflowException::class, 'Alasan tambah waktu');
    expect(fn () => ($this->minta)('11:00'))->toThrow(WorkflowException::class, 'setelah waktu kembali sekarang');
    expect(fn () => ($this->minta)('10:30'))->toThrow(WorkflowException::class, 'setelah waktu kembali sekarang');
    expect(DueExtension::count())->toBe(0);
});

it('hanya untuk barang yang sedang dipinjam', function () {
    ($this->terima)();

    expect(fn () => ($this->minta)())->toThrow(WorkflowException::class, 'sedang dipinjam');
});

it('mengizinkan satu permintaan menunggu per transaksi, juga di database', function () {
    $permintaan = ($this->minta)();

    expect(fn () => ($this->minta)('14:00'))->toThrow(WorkflowException::class, 'menunggu keputusan');

    $baris = collect((array) DB::table('due_extensions')->where('id', $permintaan->id)->first())->except('id')->all();
    expect(fn () => DB::transaction(fn () => DB::table('due_extensions')->insert($baris)))->toThrow(UniqueConstraintViolationException::class);
    expect(DueExtension::count())->toBe(1);
});

it('boleh berkali-kali selama tiap kali disetujui, dan berhenti setelah ditolak', function () {
    $this->extensions->approve(($this->minta)('12:00'), $this->toolman, ($this->wib)('12:00'));
    $this->extensions->approve(($this->minta)('13:00'), $this->toolman, ($this->wib)('13:00'));
    expect(($this->tenggat)())->toBe('2026-12-01 06:00:00');

    $this->extensions->reject(($this->minta)('14:00'), $this->toolman, 'Dipakai kelas lain');
    expect(fn () => ($this->minta)('15:00'))->toThrow(WorkflowException::class, 'ditolak');
});

it('mengubah tenggat saat disetujui dan menyimpan nilai lama, jam boleh diubah Toolman', function () {
    $permintaan = $this->extensions->approve(($this->minta)('13:00'), $this->toolman, ($this->wib)('12:30'));

    $baris = DB::table('due_extensions')->sole();
    expect($baris->previous_due_at)->toBe('2026-12-01 04:00:00')
        ->and($baris->requested_due_at)->toBe('2026-12-01 06:00:00')
        ->and($baris->granted_due_at)->toBe('2026-12-01 05:30:00')
        ->and($baris->decided_by)->toBe($this->toolman->id)
        ->and(($this->tenggat)())->toBe('2026-12-01 05:30:00')
        ->and(AuditLog::where('action', 'extension.approved')->sole()->before_data['approved_due_at'])->toStartWith('2026-12-01T04:00:00');

    expect(fn () => $this->extensions->approve($permintaan, $this->toolman, ($this->wib)('14:00')))->toThrow(WorkflowException::class, 'sudah diputuskan');
    expect(fn () => $this->extensions->reject($permintaan, $this->toolman, 'x'))->toThrow(WorkflowException::class, 'sudah diputuskan');
});

it('menolak tenggat yang diberikan bila tidak setelah tenggat lama atau sudah lewat', function () {
    $permintaan = ($this->minta)('13:00');
    expect(fn () => $this->extensions->approve($permintaan, $this->toolman, ($this->wib)('11:00')))->toThrow(WorkflowException::class);

    $this->travelTo(($this->wib)('12:00:00'));
    expect(fn () => $this->extensions->approve($permintaan, $this->toolman, ($this->wib)('11:30')))->toThrow(WorkflowException::class, 'setelah waktu sekarang');
    expect($permintaan->fresh()->status)->toBe(ExtensionStatus::Pending)->and(($this->tenggat)())->toBe('2026-12-01 04:00:00');

    // Diajukan tepat waktu, jadi boleh disetujui walau tenggat lama sudah lewat.
    $this->extensions->approve($permintaan, $this->toolman, ($this->wib)('13:00'));
    expect(($this->tenggat)())->toBe('2026-12-01 06:00:00');
});

it('tidak terlambat bila diterima sesudah tenggat lama tetapi sebelum tenggat baru', function () {
    $this->extensions->approve(($this->minta)('13:00'), $this->toolman, ($this->wib)('13:00'));
    $this->travelTo(($this->wib)('12:30:00'));
    ($this->terima)();

    expect(BorrowingSanction::count())->toBe(0)
        ->and(app(StudentHistory::class)->late($this->student)->count())->toBe(0);
});

it('terlambat bila diterima sesudah tenggat baru', function () {
    $this->extensions->approve(($this->minta)('13:00'), $this->toolman, ($this->wib)('13:00'));
    $this->travelTo(($this->wib)('13:00:01'));
    ($this->terima)();

    expect(BorrowingSanction::count())->toBe(1);
});

it('menjaga tenggat saat ditolak, dan keterlambatan tetap memicu sanksi', function () {
    $permintaan = $this->extensions->reject(($this->minta)(), $this->toolman, 'Dipakai kelas lain');
    expect($permintaan->decision_note)->toBe('Dipakai kelas lain')
        ->and(($this->tenggat)())->toBe('2026-12-01 04:00:00')
        ->and(AuditLog::where('action', 'extension.rejected')->count())->toBe(1);

    $this->travelTo(($this->wib)('11:30:00'));
    ($this->terima)();
    expect(BorrowingSanction::sole()->user_id)->toBe($this->student->id);
});

it('menolak penerimaan selama ada permintaan yang belum diputuskan', function () {
    $permintaan = ($this->minta)();
    $this->travelTo(($this->wib)('11:30:00'));

    expect(fn () => ($this->terima)())->toThrow(WorkflowException::class, 'Ada permintaan tambah waktu yang belum diputuskan. Putuskan dulu.');
    expect($this->borrowing->fresh()->status->value)->toBe('active')->and(BorrowingSanction::count())->toBe(0);

    $this->extensions->approve($permintaan, $this->toolman, ($this->wib)('13:00'));
    ($this->terima)();
    expect(BorrowingSanction::count())->toBe(0);
});

it('menolak penolakan tanpa alasan', function (?string $alasan) {
    $permintaan = ($this->minta)();

    expect(fn () => $this->extensions->reject($permintaan, $this->toolman, $alasan))->toThrow(WorkflowException::class, 'Alasan penolakan');
    expect($permintaan->fresh()->status)->toBe(ExtensionStatus::Pending);
})->with([null, '', '   ']);

it('hanya mengizinkan Toolman dan Admin memutuskan', function () {
    $permintaan = ($this->minta)();

    foreach ([
        $this->student,
        $this->other,
        User::factory()->role(RoleName::Kaprog)->create(),
        User::factory()->role(RoleName::Toolman)->inactive()->create(),
    ] as $actor) {
        expect(fn () => $this->extensions->approve($permintaan, $actor, ($this->wib)('13:00')))->toThrow(AuthorizationException::class);
        expect(fn () => $this->extensions->reject($permintaan, $actor, 'alasan'))->toThrow(AuthorizationException::class);
    }
    expect($permintaan->fresh()->status)->toBe(ExtensionStatus::Pending);

    $admin = User::factory()->role(RoleName::Admin)->create();
    expect($this->extensions->approve($permintaan, $admin, ($this->wib)('13:00'))->decided_by)->toBe($admin->id);
});

it('melarang mengajukan untuk transaksi orang lain, juga lewat layar', function () {
    foreach ([$this->other, $this->toolman] as $actor) {
        expect(fn () => ($this->minta)('13:00', $actor))->toThrow(AuthorizationException::class);
    }

    Filament::setCurrentPanel('student');
    $this->actingAs($this->other);
    // Livewire mengubah ModelNotFoundException menjadi 404, sama seperti yang diterima browser.
    Livewire::test(PinjamanSaya::class)
        ->assertDontSee($this->borrowing->transaction_number)
        ->mountAction(TestAction::make('tambahWaktu')->arguments(['pinjaman' => $this->borrowing->id]))
        ->assertNotFound();
    expect(DueExtension::count())->toBe(0);
});

it('mengajukan lewat Pinjaman saya dengan tombol yang menambah dari tenggat sekarang', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    $isian = 'mountedActions.0.data.requested_due_at';
    $tombol = fn (string $name): TestAction => TestAction::make($name)->schemaComponent('requested_due_at');

    Livewire::test(PinjamanSaya::class)
        ->assertSee('Ajukan tambah waktu')
        ->mountAction(TestAction::make('tambahWaktu')->arguments(['pinjaman' => $this->borrowing->id]))
        ->assertSet($isian, '2026-12-01 11:00:00')
        ->mountAction($tombol('tambahSetengahJam'))
        ->mountAction($tombol('tambahSatuJam'))
        ->assertSet($isian, '2026-12-01 12:30:00')
        ->fillForm(['reason' => 'Praktik belum selesai'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(DB::table('due_extensions')->value('requested_due_at'))->toBe('2026-12-01 05:30:00');
    Livewire::test(PinjamanSaya::class)->assertSee('menunggu keputusan Toolman')->assertDontSee('Ajukan tambah waktu');
});

it('menolak isian yang tidak setelah tenggat sekarang dan alasan kosong di layar', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    Livewire::test(PinjamanSaya::class)
        ->callAction(TestAction::make('tambahWaktu')->arguments(['pinjaman' => $this->borrowing->id]), ['requested_due_at' => '2026-12-01 11:00', 'reason' => ''])
        ->assertHasFormErrors(['requested_due_at', 'reason']);
    expect(DueExtension::count())->toBe(0);
});

it('menampilkan hasil keputusan kepada siswa', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);

    $this->extensions->approve(($this->minta)('13:00'), $this->toolman, ($this->wib)('12:30'));
    Livewire::test(PinjamanSaya::class)->assertSee('Disetujui sampai Sel, 1 Des 2026 12.30 WIB');

    $this->extensions->reject(($this->minta)('14:00'), $this->toolman, 'Dipakai kelas lain');
    Livewire::test(PinjamanSaya::class)->assertSee('Ditolak: Dipakai kelas lain');
});

it('menampilkan antrean di Meja Toolman dan memutuskan dari sana', function () {
    $permintaan = ($this->minta)('13:00');
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(AntreanTambahWaktu::class)
        ->assertSee(['Tambah waktu menunggu (1)', 'Budi', 'XI TKJ 1', 'Laptop ACER', 'Praktik belum selesai', '11.00 WIB', '13.00 WIB'])
        ->callAction(TestAction::make('tolakTambahWaktu')->table($permintaan), ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);

    Livewire::test(AntreanTambahWaktu::class)
        ->callAction(TestAction::make('setujuiTambahWaktu')->table($permintaan), ['granted_due_at' => '2026-12-01 12:45'])
        ->assertHasNoFormErrors();

    expect(($this->tenggat)())->toBe('2026-12-01 05:45:00');
    Livewire::test(AntreanTambahWaktu::class)->assertSee('Tambah waktu menunggu (0)');
    Livewire::test(ViewBorrowing::class, ['record' => $this->borrowing->id])->assertSee(['Tambah waktu', 'Praktik belum selesai', '12.45 WIB']);
    $this->get('/admin/meja')->assertOk()->assertSee('Tambah waktu menunggu');
});

it('menghapus permintaan saat data demo dikembalikan', function () {
    $this->seed();
    ($this->terima)();
    $this->flow->inspect($this->borrowing->items()->first(), $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    $unit = Asset::firstWhere('inventory_number', 'DEMO-015');
    $this->borrowing = $this->flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $this->flow->approve($this->borrowing, $this->toolman, [$this->borrowing->items()->first()->id => $unit->id], now()->addHour());
    $this->borrowing = $this->flow->checkout($this->borrowing, $this->toolman);
    ($this->minta)();

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(DueExtension::where('borrowing_id', $this->borrowing->id)->count())->toBe(0)->and(Borrowing::find($this->borrowing->id))->toBeNull();
});

it('memakai istilah waktu kembali dan terlambat di layar siswa dan Toolman', function () {
    expect(collect(trans('peminjaman'))->filter(fn (string $teks) => str_contains(mb_strtolower($teks), 'tenggat')))->toBeEmpty();

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    Livewire::test(PinjamanSaya::class)
        ->assertSee(['Waktu kembali', 'Sel, 1 Des 2026 11.00 WIB'])
        ->assertDontSee(['Tenggat', 'Terlambat. Segera kembalikan ke Toolman.']);

    ($this->minta)('13:00');
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    Livewire::test(AntreanTambahWaktu::class)->assertSee('Waktu kembali sekarang: Sel, 1 Des 2026 11.00 WIB. Diminta: Sel, 1 Des 2026 13.00 WIB');
    Livewire::test(ViewBorrowing::class, ['record' => $this->borrowing->id])
        ->assertSee(['Waktu kembali yang diminta', 'Waktu kembali yang disetujui'])->assertDontSee('Tenggat');

    $this->travelTo(($this->wib)('11:00:01'));
    Livewire::test(ListBorrowings::class)->assertSee('Terlambat')->assertDontSee(['Tenggat', 'Lewat tenggat']);

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    Livewire::test(PinjamanSaya::class)->assertSee('Terlambat. Segera kembalikan ke Toolman.')->assertDontSee('Tenggat');
});
