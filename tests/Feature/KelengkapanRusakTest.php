<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ComponentStatus;
use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\FollowUpStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ViewFollowUp;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\KerusakanDiteruskan;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Services\FollowUps;
use App\Services\LoanComponents;
use App\Services\SanctionService;
use App\Support\StatusSiswa;
use App\Support\UnitSiswa;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** P42-C: kelengkapan yang rusak dilaporkan ke Kaprog dalam satu langkah. */
beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->parts = app(LoanComponents::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create(['name' => 'Budi']);
    $this->tester = CatalogItem::factory()->create(['name' => 'LAN Tester', 'kelengkapan' => [['nama' => 'Unit utama', 'jumlah' => 1], ['nama' => 'Unit remote', 'jumlah' => 1]]]);
    $this->unit = Asset::factory()->for($this->tester, 'catalogItem')->create();

    $this->serahkan = function (int $jumlah = 1, ?User $siswa = null): Borrowing {
        $pinjaman = $this->flow->request($siswa ?? $this->student, 'Praktik', now()->addDay(), [$this->tester->id => $jumlah]);
        $unit = Asset::query()->allocatable()->orderBy('id')->take($jumlah)->pluck('id');
        $this->flow->approve($pinjaman, $this->toolman, $pinjaman->items()->orderBy('id')->pluck('id')->combine($unit)->all(), now()->addDay());

        return $this->flow->checkout($pinjaman, $this->toolman);
    };
    /** Semua unit diterima dengan hasil per nama kelengkapan. Yang tidak disebut lengkap. */
    $this->terima = function (Borrowing $pinjaman, array $hasil, array $kondisi = []): Borrowing {
        $isi = BorrowingComponent::query()->whereIn('borrowing_item_id', $pinjaman->items()->pluck('id'))->get()
            ->mapWithKeys(fn (BorrowingComponent $satu): array => [$satu->id => ['status' => $hasil[$satu->component_name_snapshot] ?? 'matched', 'catatan' => 'Pin patah']])->all();

        return $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all(), $isi, $kondisi);
    };
    $this->bagian = fn (Borrowing $pinjaman, string $nama = 'Unit remote'): BorrowingComponent => BorrowingComponent::query()
        ->whereIn('borrowing_item_id', $pinjaman->items()->pluck('id'))->where('component_name_snapshot', $nama)->orderBy('id')->firstOrFail();
    $this->rusak = fn (array $hasil = ['Unit remote' => 'damaged']): Borrowing => ($this->terima)(($this->serahkan)(), $hasil);
    $this->lapor = fn (Borrowing $pinjaman, ?array $id = null, ?User $oleh = null, ?DamageCause $sebab = DamageCause::Usage): FollowUp => $this->flow
        ->reportDamage($pinjaman, $oleh ?? $this->toolman, $id ?? [($this->bagian)($pinjaman)->id], $sebab, 'Unit remote: Pin patah.', 'Dicabut terlalu keras');
    $this->layak = fn (array $data = []): Asset => app(AssetRegistry::class)
        ->update($this->unit, ['condition_status' => ConditionStatus::Good, 'operational_status' => OperationalStatus::Ready, ...$data], $this->toolman);
    $this->awal = fn (): array => array_values($this->parts->defaults(($this->serahkan)(1, User::factory()->create())->items()->with('catalogItem')->get()))[0];
    $this->layar = function (string $halaman, User $oleh, string $panel = 'admin', array $isi = []) {
        Filament::setCurrentPanel($panel);
        $this->actingAs($oleh);

        return Livewire::test($halaman, $isi);
    };
});

it('melaporkan remote yang patah dari Serahkan sampai unitnya tersedia lagi', function () {
    $pinjaman = ($this->rusak)();
    $remote = ($this->bagian)($pinjaman);
    expect(app(SanctionService::class)->state($this->student)?->judul)->toBe('Temui Toolman, 1 kelengkapan rusak');

    ($this->layar)(AntreanPemeriksaan::class, $this->toolman)
        ->mountAction(TestAction::make('kelengkapan')->table($pinjaman))
        ->assertMountedActionModalSee(['Rusak, laporkan ke Kaprog', 'Karena cara pemakaian', 'Aus atau rusak sendiri', 'Belum jelas'])
        ->assertActionDataSet(['damage_notes' => 'Unit remote: Pin patah.', 'cause' => null])
        ->setActionData(['hasil' => 'rusak'])->callMountedAction()->assertHasActionErrors(['cause'])
        ->setActionData(['cause' => 'usage', 'statement' => 'Dicabut terlalu keras'])->callMountedAction()->assertHasNoActionErrors()->assertNotified('Dilaporkan ke Kaprog');

    $kasus = FollowUp::sole();
    expect($kasus)->status->toBe(FollowUpStatus::Forwarded)->suspected_cause->toBe(DamageCause::Usage)->student_statement->toBe('Dicabut terlalu keras')
        ->damage_notes->toBe('Unit remote: Pin patah.')->forwarded_by->toBe($this->toolman->id)
        ->and($remote->fresh())->verification_status->toBe(ComponentStatus::DamagedConfirmed)->resolved_by->toBe($this->toolman->id)->returned_quantity->toBe(0)
        ->and($this->unit->fresh())->condition_status->toBe(ConditionStatus::Damaged)->operational_status->toBe(OperationalStatus::Maintenance)
        ->and($pinjaman->items()->sole()->item_status)->toBe(BorrowingItemStatus::FollowUp)
        ->and($pinjaman->items()->sole()->returnInspection()->sole()->completed_at)->not->toBeNull()
        ->and($this->kaprog->notifications()->sole())->type->toBe(KerusakanDiteruskan::class)->data->body->toContain("Unit remote LAN Tester ({$this->unit->inventory_number}) rusak")
        ->and(app(SanctionService::class)->state($this->student))->toBeNull()->and(BorrowingSanction::count())->toBe(0);

    ($this->layar)(ManageAssets::class, $this->toolman)
        ->callAction(TestAction::make('edit')->table($this->unit), ['condition_status' => 'good', 'operational_status' => 'ready'])
        ->assertHasActionErrors(["pengganti.{$remote->id}"])
        ->setActionData(['pengganti' => [$remote->id => '1']])->callMountedAction()->assertHasNoActionErrors();
    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Resolved)->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed)
        ->and($this->unit->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and(AuditLog::where('action', 'followup.resolved')->sole()->after_data['replacements'])->toBe(['Unit remote' => true])
        ->and(array_column(($this->awal)(), 'bawaan'))->toBe([1, 1]);
});

it('memulai Serahkan berikutnya dari yang masih baik bila belum ada penggantinya', function () {
    $pinjaman = ($this->rusak)();
    $remote = ($this->bagian)($pinjaman);
    ($this->lapor)($pinjaman);

    expect(fn () => ($this->layak)())->toThrow(WorkflowException::class, 'Unit remote dilaporkan rusak. Pilih dulu apakah penggantinya sudah ada.')
        ->and($this->unit->fresh()->condition_status)->toBe(ConditionStatus::Damaged)->and(FollowUp::sole()->status)->toBe(FollowUpStatus::Forwarded);

    ($this->layak)(['pengganti' => [$remote->id => '0']]);
    $awal = ($this->awal)();
    expect(array_column($awal, 'bawaan', 'nama'))->toBe(['Unit utama' => 1, 'Unit remote' => 0])
        ->and($awal[1]['catatan'])->toBe('Terakhir tercatat rusak, belum diganti');
});

it('menyimpan perubahan aset lain tanpa menanyakan pengganti selama masih rusak', function () {
    ($this->lapor)(($this->rusak)());

    app(AssetRegistry::class)->update($this->unit, ['notes' => 'Menunggu suku cadang'], $this->toolman);
    expect($this->unit->fresh()->notes)->toBe('Menunggu suku cadang')->and(FollowUp::sole()->status)->toBe(FollowUpStatus::Forwarded);
});

it('mewajibkan penyebab dan catatan, tanpa mengubah apa pun bila ditolak', function () {
    $pinjaman = ($this->rusak)();
    $id = [($this->bagian)($pinjaman)->id];

    expect(fn () => ($this->lapor)($pinjaman, sebab: null))->toThrow(WorkflowException::class, 'Dugaan penyebab wajib dipilih.')
        ->and(fn () => $this->flow->reportDamage($pinjaman, $this->toolman, $id, DamageCause::Unclear, '  '))->toThrow(WorkflowException::class, 'Catatan kerusakan wajib diisi')
        ->and(($this->bagian)($pinjaman)->verification_status)->toBe(ComponentStatus::Damaged)->and(FollowUp::count())->toBe(0);
});

it('hanya mengizinkan Toolman dan Admin melapor', function () {
    $pinjaman = ($this->rusak)();

    foreach ([$this->kaprog, $this->student] as $oleh) {
        expect(fn () => ($this->lapor)($pinjaman, oleh: $oleh))->toThrow(AuthorizationException::class);
    }

    expect(($this->lapor)($pinjaman, oleh: User::factory()->role(RoleName::Admin)->create())->status)->toBe(FollowUpStatus::Forwarded);
});

it('menolak laporan ganda, jadi kasusnya tetap satu', function () {
    $pinjaman = ($this->rusak)();
    ($this->lapor)($pinjaman);

    expect(fn () => ($this->lapor)($pinjaman))->toThrow(WorkflowException::class, 'sudah diselesaikan')
        ->and(FollowUp::count())->toBe(1)->and($this->kaprog->notifications()->count())->toBe(1);
});

it('membuat satu kasus untuk beberapa kelengkapan rusak di satu unit', function () {
    $pinjaman = ($this->rusak)(['Unit utama' => 'damaged', 'Unit remote' => 'damaged']);
    $utama = ($this->bagian)($pinjaman, 'Unit utama');

    expect(fn () => ($this->lapor)($pinjaman))->toThrow(WorkflowException::class, 'Unit utama juga rusak. Pilih sekalian');
    ($this->lapor)($pinjaman, [$utama->id, ($this->bagian)($pinjaman)->id]);
    expect(FollowUp::count())->toBe(1)->and($pinjaman->items()->with('components')->sole()->damagedParts())->toBe('Unit utama dan unit remote');
});

it('menolak bila kelengkapan lain di unit itu belum kembali atau yang dipilih dari dua unit', function () {
    $pinjaman = ($this->rusak)(['Unit utama' => 'pending_verification', 'Unit remote' => 'damaged']);
    expect(fn () => ($this->lapor)($pinjaman))->toThrow(WorkflowException::class, 'Unit utama belum kembali.')->and(FollowUp::count())->toBe(0);

    $utama = ($this->bagian)($pinjaman, 'Unit utama');
    expect(fn () => ($this->lapor)($pinjaman, [$utama->id]))->toThrow(WorkflowException::class);

    // Setelah yang belum kembali beres, laporannya bisa dikirim.
    $this->parts->receiveLate($pinjaman, $this->toolman, [$utama->id]);
    expect(($this->lapor)($pinjaman)->status)->toBe(FollowUpStatus::Forwarded);

    Asset::factory()->count(2)->for($this->tester, 'catalogItem')->create();
    $dua = ($this->terima)(($this->serahkan)(2, User::factory()->create()), ['Unit remote' => 'damaged']);
    $id = BorrowingComponent::query()->unresolved()->whereIn('borrowing_item_id', $dua->items()->pluck('id'))->pluck('id')->all();
    expect(fn () => ($this->lapor)($dua, $id))->toThrow(WorkflowException::class, 'Laporkan satu unit dulu');
});

it('membebaskan siswa dari yang dilaporkan, tetapi tidak dari kelengkapan lain yang belum kembali', function () {
    Asset::factory()->for($this->tester, 'catalogItem')->create();
    $satu = ($this->rusak)();
    // Pengajuan kedua diserahkan sebelum yang pertama kembali, jadi dibuat langsung sebagai unit lain milik siswa yang sama.
    config(['pikat.tahan_kelengkapan' => false]);
    $dua = ($this->terima)(($this->serahkan)(), ['Unit utama' => 'pending_verification']);
    config(['pikat.tahan_kelengkapan' => true]);

    ($this->lapor)($satu);
    $blokir = app(SanctionService::class)->state($this->student);
    expect($blokir->judul)->toBe('Bawa 1 barang ini ke Toolman')->and(array_column($blokir->kelengkapan, 'nama'))->toBe(['Unit utama'])
        ->and($this->student->notifications()->latest('id')->get()->pluck('data.body')->implode(' '))->toContain('rusak. Sudah dilaporkan ke Kaprog. Masih ada yang lain');

    $this->parts->receiveLate($dua, $this->toolman, [($this->bagian)($dua, 'Unit utama')->id]);
    expect(app(SanctionService::class)->state($this->student))->toBeNull();
});

it('memberi tahu siswa tanpa dugaan penyebab, keterangan, atau catatan petugas', function () {
    $pinjaman = ($this->rusak)();
    $kasus = ($this->lapor)($pinjaman);
    $rahasia = ['Karena cara pemakaian', 'usage', 'suspected_cause', 'Dicabut terlalu keras', 'student_statement', 'Pin patah', 'damage_notes'];
    $lengkap = Borrowing::with(['items.catalogItem', 'items.asset.photo', 'items.asset.catalogItem.coverPhoto', 'items.components', 'items.followUp', 'extensions'])->find($pinjaman->id);

    expect(StatusSiswa::untuk($lengkap)->judul)->toBe('Ada kerusakan yang sedang ditangani')->and(UnitSiswa::untuk($lengkap)[0]['lencana']['teks'])->toBe('Unit remote rusak');
    app(FollowUps::class)->sendMessage($kasus, $this->kaprog, 'Temui saya di ruang TKJ');

    foreach ([PinjamanSaya::class, Katalog::class, Pesan::class] as $halaman) {
        $layar = ($this->layar)($halaman, $this->student, 'student');
        $isi = $layar->html().json_encode([$layar->snapshot, $layar->effects]);

        foreach ($rahasia as $teks) {
            expect($isi)->not->toContain($teks);
        }
    }

    expect($this->student->notifications()->get()->toJson())->not->toContain('cara pemakaian')->not->toContain('terlalu keras')->not->toContain('usage')
        ->toContain('Kerusakan dilaporkan ke Kaprog');
    ($this->layar)(PinjamanSaya::class, $this->student, 'student')->assertSee(['Unit remote LAN Tester rusak. Kaprog sudah menanggapi laporan kerusakan.', 'Temui saya di ruang TKJ']);
});

it('menulis kabar sebelum Kaprog menanggapi dan setelah kasusnya selesai', function () {
    $pinjaman = ($this->rusak)();
    ($this->lapor)($pinjaman);
    ($this->layar)(PinjamanSaya::class, $this->student, 'student')->assertSee('Unit remote LAN Tester rusak. Sudah dilaporkan ke Kaprog.')->assertDontSee('ini ke Toolman');

    ($this->layak)(['pengganti' => [($this->bagian)($pinjaman)->id => true]]);
    ($this->layar)(PinjamanSaya::class, $this->student, 'student')->assertSee(['Selesai', 'Unit remote LAN Tester rusak. Barang sudah diperbaiki']);
});

it('menampilkan penyebab dan keterangan siswa kepada Toolman dan Kaprog', function (RoleName $peran) {
    $kasus = ($this->lapor)(($this->rusak)());

    ($this->layar)(ViewFollowUp::class, User::factory()->role($peran)->create(), isi: ['record' => $kasus->id])
        ->assertSee(['Yang rusak', 'Unit remote', 'Karena cara pemakaian', 'Dicabut terlalu keras', 'Unit remote: Pin patah.']);
})->with([RoleName::Toolman, RoleName::Kaprog]);

it('hanya menawarkan laporan rusak bila semua yang dipilih rusak, dan mengisi catatannya', function () {
    $pinjaman = ($this->serahkan)();
    ($this->terima)($pinjaman, ['Unit utama' => 'pending_verification', 'Unit remote' => 'damaged'], [$pinjaman->items()->sole()->id => 'Casing tergores']);
    [$utama, $remote] = [($this->bagian)($pinjaman, 'Unit utama')->id, ($this->bagian)($pinjaman)->id];

    ($this->layar)(AntreanPemeriksaan::class, $this->toolman)->mountAction(TestAction::make('kelengkapan')->table($pinjaman))
        ->assertMountedActionModalDontSee('Rusak, laporkan ke Kaprog')
        ->setActionData(['components' => [$remote]])->assertMountedActionModalSee('Rusak, laporkan ke Kaprog')
        ->assertActionDataSet(['damage_notes' => 'Unit remote: Pin patah. Saat diterima: Casing tergores.'])
        ->setActionData(['hasil' => 'rusak'])
        ->setActionData(['components' => [$utama, $remote]])->assertMountedActionModalDontSee('Rusak, laporkan ke Kaprog')->assertActionDataSet(['hasil' => null]);
});

it('tetap bisa menerima susulan atau menutup kelengkapan yang rusak', function () {
    $pinjaman = ($this->rusak)();
    $this->parts->close($pinjaman, $this->toolman, [($this->bagian)($pinjaman)->id], 'Tidak bisa dipakai');
    expect(($this->bagian)($pinjaman)->verification_status)->toBe(ComponentStatus::MissingConfirmed)->and(FollowUp::count())->toBe(0)
        ->and($pinjaman->items()->sole()->item_status)->toBe(BorrowingItemStatus::ReturnReceived);
});

it('menjaga status dan penyebab di database', function (string $tabel, array $isi) {
    ($this->lapor)(($this->rusak)());

    expect(fn () => DB::transaction(fn () => DB::table($tabel)->update($isi)))->toThrow(QueryException::class);
})->with([
    'penyebab tidak dikenal' => ['follow_ups', ['suspected_cause' => 'siswa_nakal']],
    'tertutup tanpa pelaku' => ['borrowing_components', ['verification_status' => 'damaged_confirmed', 'resolved_by' => null]],
    'diganti padahal tidak rusak' => ['borrowing_components', ['verification_status' => 'matched', 'replaced_at' => '2026-12-26']],
]);

it('bisa dimigrasi turun dan naik lagi, dan berhenti bila sudah ada laporan', function () {
    $migrasi = require database_path('migrations/2026_12_26_000002_report_damaged_components.php');
    $pinjaman = ($this->rusak)();
    $migrasi->down();
    expect(($this->bagian)($pinjaman)->verification_status)->toBe(ComponentStatus::Damaged);
    $migrasi->up();

    ($this->lapor)($pinjaman);
    expect(fn () => $migrasi->down())->toThrow(RuntimeException::class, 'Ada 1 kelengkapan')->and(FollowUp::sole()->suspected_cause)->toBe(DamageCause::Usage);
});
