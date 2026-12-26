<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ComponentStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\KelengkapanBelumKembali;
use App\Notifications\KelengkapanSelesai;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\LoanComponents;
use App\Services\SanctionService;
use App\Services\StudentAccess;
use App\Support\BlokirPinjam;
use App\Support\Kelengkapan;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const ADAPTOR = [['nama' => 'Adaptor', 'jumlah' => 1]];

/** P42: kelengkapan dicatat saat diserahkan, dicek saat kembali. */
beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->parts = app(LoanComponents::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create(['name' => 'Budi']);
    $this->other = User::factory()->create();

    $this->jenis = function (string $nama, int $unit, ?array $kelengkapan, array $data = []): CatalogItem {
        $jenis = CatalogItem::factory()->create(['name' => $nama, 'kelengkapan' => $kelengkapan, ...$data]);
        Asset::factory()->count($unit)->for($jenis, 'catalogItem')->create();

        return $jenis;
    };
    $this->setujui = function (CatalogItem $jenis, int $jumlah = 1, ?User $siswa = null): Borrowing {
        $pinjaman = $this->flow->request($siswa ?? $this->student, 'Praktik', now()->addDay(), [$jenis->id => $jumlah]);
        $unit = Asset::query()->allocatable()->where('catalog_item_id', $jenis->id)->orderBy('id')->take($jumlah)->pluck('id');

        return $this->flow->approve($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->combine($unit)->all(), now()->addDay());
    };
    $this->serahkan = fn (CatalogItem $jenis, int $jumlah = 1, ?User $siswa = null): Borrowing => $this->flow->checkout(($this->setujui)($jenis, $jumlah, $siswa), $this->toolman);
    /** @return list<int> */
    $this->bagian = fn (Borrowing $pinjaman): array => BorrowingComponent::query()->whereIn('borrowing_item_id', $pinjaman->items()->pluck('id'))->orderBy('id')->pluck('id')->all();
    /** Semua unit diterima, dengan hasil yang sama untuk tiap kelengkapan. */
    $this->terima = fn (Borrowing $pinjaman, string $hasil = 'pending_verification', array $isi = []): Borrowing => $this->flow->receive(
        $pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all(), array_fill_keys(($this->bagian)($pinjaman), ['status' => $hasil, ...$isi]),
    );
    $this->layak = fn (Borrowing $pinjaman) => $this->flow->inspect($pinjaman->items()->first(), $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    $this->petugas = function (string $layar, array $isi = []) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);

        return Livewire::test($layar, $isi);
    };
    $this->siswa = function (string $halaman) {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test($halaman);
    };

    $this->switch = ($this->jenis)('Switch', 3, ADAPTOR);
});

/* Alur */

it('menahan unit dan siswanya sampai adaptor diterima susulan', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    $unit = $pinjaman->items()->first()->asset;
    expect(BorrowingComponent::sole())->component_name_snapshot->toBe('Adaptor')->issued_quantity->toBe(1)->verification_status->toBe(ComponentStatus::Pending);

    ($this->terima)($pinjaman);
    expect($unit->fresh()->operational_status)->toBe(OperationalStatus::PendingInspection)
        ->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::ReturnReceived)
        ->and(fn () => ($this->layak)($pinjaman))->toThrow(WorkflowException::class, "{$unit->inventory_number}: Adaptor belum kembali. Selesaikan dulu lewat Kelengkapan");

    $pesan = "Bawa ke Toolman: Adaptor {$unit->inventory_number} ({$pinjaman->transaction_number}). Belum bisa pinjam atau minta sampai ini beres.";
    expect(fn () => $this->flow->request($this->student, 'Praktik', now()->addDay(), [$this->switch->id => 1]))->toThrow(WorkflowException::class, $pesan)
        ->and(fn () => app(ConsumableWorkflow::class)->request($this->student, 'Praktik', [$this->switch->id => 1]))->toThrow(WorkflowException::class, $pesan)
        ->and($this->student->notifications()->where('type', KelengkapanBelumKembali::class)->sole()->data)
        ->toMatchArray(['title' => 'Bawa 1 barang ini ke Toolman', 'body' => $pesan]);

    $this->parts->receiveLate($pinjaman, $this->toolman, ($this->bagian)($pinjaman));
    expect(BorrowingComponent::sole())->verification_status->toBe(ComponentStatus::Matched)->returned_quantity->toBe(1)->resolved_by->toBe($this->toolman->id)->resolved_at->not->toBeNull()
        ->and($this->student->notifications()->where('type', KelengkapanSelesai::class)->sole()->data['title'])->toBe('Kelengkapan sudah diterima')
        ->and(AuditLog::where('action', 'borrowing.components_received')->sole()->user_id)->toBe($this->toolman->id);

    ($this->layak)($pinjaman);
    expect($unit->fresh()->operational_status)->toBe(OperationalStatus::Ready)->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
    expect($this->flow->request($this->student, 'Praktik', now()->addDay(), [$this->switch->id => 1])->exists)->toBeTrue();
});

it('menutup tanpa kelengkapan dengan alasan, lalu peminjam berikutnya mulai dari 0', function () {
    $this->switch->assets()->orderBy('id')->skip(1)->take(5)->get()->each->update(['is_active' => false]);
    $pinjaman = ($this->serahkan)($this->switch);
    ($this->terima)($pinjaman);

    expect(fn () => $this->parts->close($pinjaman, $this->toolman, ($this->bagian)($pinjaman), '  '))->toThrow(WorkflowException::class, 'Alasan menutup tanpa kelengkapan wajib diisi.');
    $this->parts->close($pinjaman, $this->toolman, ($this->bagian)($pinjaman), 'Sudah dicari di lab');

    expect(BorrowingComponent::sole())->verification_status->toBe(ComponentStatus::MissingConfirmed)->returned_quantity->toBe(0)->notes->toBe('Ditutup: Sudah dicari di lab')
        ->and(AuditLog::where('action', 'borrowing.components_closed')->sole()->after_data['reason'])->toBe('Sudah dicari di lab')
        ->and(app(SanctionService::class)->state($this->student))->toBeNull()->and(BorrowingSanction::count())->toBe(0);
    ($this->layak)($pinjaman);

    // Dua peminjam berturut-turut: yang tidak ikut diserahkan tidak menghapus keterangannya.
    foreach ([$this->other, $this->student] as $siswa) {
        $berikut = ($this->setujui)($this->switch, 1, $siswa);
        $item = $berikut->items()->with('catalogItem')->get();
        expect($this->parts->defaults($item)[$item->first()->id][0])->toMatchArray(['jumlah' => 1, 'bawaan' => 0, 'catatan' => 'Terakhir tercatat tidak ada']);

        $this->flow->checkout($berikut, $this->toolman);
        expect($berikut->items()->first()->components()->sole())->issued_quantity->toBe(0)->required_quantity->toBe(1);
        $this->flow->receive($berikut, $this->toolman, $berikut->items()->pluck('id')->all());
        ($this->layak)($berikut);
    }

    // Setelah adaptornya ada lagi dan diserahkan, jumlah bawaannya kembali seperti Katalog.
    $lagi = ($this->setujui)($this->switch);
    $this->flow->checkout($lagi, $this->toolman, null, [$lagi->items()->value('id') => ADAPTOR]);
    ($this->terima)($lagi, 'matched');
    ($this->layak)($lagi);
    $item = ($this->setujui)($this->switch, 1, $this->other)->items()->with('catalogItem')->get();
    expect($this->parts->defaults($item)[$item->first()->id][0])->toMatchArray(['bawaan' => 1, 'catatan' => null]);
});

it('tidak menilai terlambat karena adaptor kurang, dan tepat satu sanksi bila unitnya memang terlambat', function () {
    $tepat = ($this->serahkan)($this->switch);
    ($this->terima)($tepat);
    expect(BorrowingSanction::count())->toBe(0)->and(app(SanctionService::class)->attempt($this->student)->jenis)->toBe(BlokirPinjam::KELENGKAPAN);

    $telat = ($this->serahkan)($this->switch, 1, $this->other);
    $this->travel(2)->days();
    ($this->terima)($telat);
    $this->parts->receiveLate($telat, $this->toolman, ($this->bagian)($telat));
    expect(BorrowingSanction::sole()->user_id)->toBe($this->other->id);
});

it('tidak memulai sanksi yang menunggu selama kelengkapannya belum selesai', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    $this->travel(2)->days();
    ($this->terima)($pinjaman);
    $sanksi = app(SanctionService::class);

    expect($sanksi->attempt($this->student)->jenis)->toBe(BlokirPinjam::KELENGKAPAN)
        ->and($sanksi->state($this->student)->jenis)->toBe(BlokirPinjam::KELENGKAPAN)
        ->and(BorrowingSanction::sole()->starts_at)->toBeNull();

    $this->parts->receiveLate($pinjaman, $this->toolman, ($this->bagian)($pinjaman));
    expect($sanksi->attempt($this->student)->jenis)->toBe(BlokirPinjam::BERJALAN)->and(BorrowingSanction::sole()->starts_at)->not->toBeNull();
});

it('mendahulukan barang lewat tenggat, dan tidak menahan bila config dimatikan', function () {
    ($this->terima)(($this->serahkan)($this->switch));
    $sanksi = app(SanctionService::class);

    config(['pikat.tahan_kelengkapan' => false]);
    expect($sanksi->attempt($this->student))->toBeNull();
    $lain = ($this->serahkan)($this->switch);
    config(['pikat.tahan_kelengkapan' => true]);

    $this->travel(2)->days();
    expect($lain->fresh()->isPastDue())->toBeTrue()->and($sanksi->attempt($this->student)->jenis)->toBe(BlokirPinjam::LEWAT_TENGGAT);
});

it('membiarkan unit yang lengkap diperiksa walau unit lain tertahan', function () {
    $pinjaman = ($this->serahkan)($this->switch, 2);
    [$satu, $dua] = $pinjaman->items()->with('asset')->orderBy('id')->get()->all();
    $this->flow->receive($pinjaman, $this->toolman, [$satu->id, $dua->id], [
        $satu->components()->value('id') => ['status' => 'matched'], $dua->components()->value('id') => ['status' => 'pending_verification'],
    ]);

    // Satu yang siap: "Periksa" langsung ke unitnya, dan yang tertahan disebut.
    ($this->petugas)(AntreanPemeriksaan::class)
        ->assertSee("Adaptor belum kembali: {$dua->asset->inventory_number}")
        ->assertTableActionHidden('periksaSekaligus', $pinjaman)->assertTableActionVisible('periksa', $pinjaman)->assertTableActionVisible('kelengkapan', $pinjaman)
        ->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->assertMountedActionModalSee("{$dua->asset->inventory_number}: Adaptor belum kembali")
        ->fillForm(['condition' => 'good'])->callMountedAction()->assertHasNoFormErrors();

    expect($satu->asset->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($dua->asset->fresh()->operational_status)->toBe(OperationalStatus::PendingInspection)
        ->and($satu->fresh()->item_status)->toBe(BorrowingItemStatus::Completed)->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::ReturnReceived)
        ->and(fn () => $this->flow->inspectMany($pinjaman, $this->toolman, [$dua->id], ConditionStatus::Good))->toThrow(WorkflowException::class, 'Adaptor belum kembali');
});

it('tetap meminjamkan jenis yang kelengkapannya belum diisi, dan mengecek yang diketik Toolman', function () {
    $pc = ($this->jenis)('PC Rakitan', 2, null);
    $polos = ($this->serahkan)($pc);
    expect(BorrowingComponent::count())->toBe(0);
    $this->flow->receive($polos, $this->toolman, $polos->items()->pluck('id')->all());
    ($this->layak)($polos);
    expect($polos->fresh()->status)->toBe(BorrowingStatus::Completed);

    $pinjaman = ($this->setujui)($pc);
    $item = $pinjaman->items()->with('asset')->first();
    ($this->petugas)(AntreanSiapDiambil::class)->mountAction(TestAction::make('serahkan')->table($pinjaman))
        ->assertMountedActionModalSee(['Kelengkapan jenis ini belum diisi', $item->asset->inventory_number])
        ->fillForm(['tambahan' => [['unit' => [$item->id], 'nama' => 'Kabel power', 'jumlah' => 1]]])
        ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Barang diserahkan');
    expect($item->components()->sole())->component_name_snapshot->toBe('Kabel power')->required_quantity->toBe(1)
        ->and($pc->fresh()->kelengkapan)->toBeNull()
        ->and(fn () => $this->flow->receive($pinjaman, $this->toolman, [$item->id]))->toThrow(WorkflowException::class, "{$item->asset->inventory_number}: Kabel power belum dicek.");
});

it('menyimpan salinan, jadi mengubah Katalog tidak mengubah transaksi lama', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    $this->switch->update(['kelengkapan' => [['nama' => 'Kabel konsol', 'jumlah' => 2]]]);

    expect(BorrowingComponent::sole()->component_name_snapshot)->toBe('Adaptor');
    ($this->terima)($pinjaman, 'matched');
    ($this->layak)($pinjaman);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('menyelesaikan pinjaman yang sudah berjalan sebelum migrasi', function () {
    $dipinjam = ($this->serahkan)($this->switch);
    $diterima = ($this->serahkan)($this->switch, 1, $this->other);
    BorrowingComponent::query()->delete();

    foreach ([$dipinjam, $diterima] as $pinjaman) {
        $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
        ($this->layak)($pinjaman);
        expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
    }
});

it('mencatat yang rusak dan yang kembali sebagian', function () {
    $jenis = ($this->jenis)('Projector', 1, [['nama' => 'Kabel', 'jumlah' => 3], ['nama' => 'Remote', 'jumlah' => 1]]);
    $pinjaman = ($this->serahkan)($jenis);
    [$kabel, $remote] = ($this->bagian)($pinjaman);
    $terima = fn (array $hasil) => $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all(), $hasil);
    $lengkap = ['status' => 'matched'];

    expect(fn () => $terima([$kabel => $lengkap]))->toThrow(WorkflowException::class, 'Remote belum dicek')
        ->and(fn () => $terima([$kabel => $lengkap, $remote => ['status' => 'damaged']]))->toThrow(WorkflowException::class, 'Tulis catatan kerusakannya')
        ->and(fn () => $terima([$kabel => ['status' => 'pending_verification', 'kembali' => 3], $remote => $lengkap]))->toThrow(WorkflowException::class, 'harus 0 sampai 2')
        ->and(fn () => $terima([$kabel => ['status' => 'missing_confirmed'], $remote => $lengkap]))->toThrow(WorkflowException::class, 'Kabel belum dicek')
        ->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);

    $terima([$kabel => ['status' => 'pending_verification', 'kembali' => 2], $remote => ['status' => 'damaged', 'catatan' => 'Tutup baterai patah']]);
    expect(BorrowingComponent::find($kabel))->returned_quantity->toBe(2)->problem()->toBe('Kabel belum kembali (1 dari 3)')
        ->and(BorrowingComponent::find($remote))->returned_quantity->toBe(0)->notes->toBe('Tutup baterai patah');

    $this->parts->close($pinjaman, $this->toolman, [$kabel, $remote], 'Tidak ada pengganti');
    expect(BorrowingComponent::find($remote)->notes)->toBe('Tutup baterai patah | Ditutup: Tidak ada pengganti');
    ($this->layak)($pinjaman);

    $item = ($this->setujui)($jenis, 1, $this->other)->items()->with('catalogItem')->get();
    expect(array_column($this->parts->defaults($item)[$item->first()->id], 'bawaan', 'nama'))->toBe(['Kabel' => 2, 'Remote' => 0]);
});

it('menolak aksi kelengkapan dari siswa dan dari transaksi lain', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    $lain = ($this->serahkan)($this->switch, 1, $this->other);
    ($this->terima)($pinjaman);
    ($this->terima)($lain);
    $id = ($this->bagian)($pinjaman);

    expect(fn () => $this->parts->receiveLate($pinjaman, $this->student, $id))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->parts->close($pinjaman, $this->student, $id, 'Sudah'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->parts->close($pinjaman, $this->student, $id, ''))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->parts->receiveLate($pinjaman, $this->toolman, ($this->bagian)($lain)))->toThrow(WorkflowException::class, 'sudah diselesaikan')
        ->and(BorrowingComponent::query()->unresolved()->count())->toBe(2);

    $this->parts->receiveLate($pinjaman, $this->toolman, $id);
    expect(fn () => $this->parts->close($pinjaman, $this->toolman, $id, 'Terlambat'))->toThrow(WorkflowException::class, 'sudah diselesaikan');
});

/* Jendela petugas */

it('mengisi jumlah dari Katalog saat menyerahkan dan bisa dikurangi', function () {
    $pinjaman = ($this->setujui)($this->switch, 2);
    [$satu, $dua] = $pinjaman->items()->with('asset')->orderBy('id')->get()->all();
    $isian = fn (BorrowingItem $item): string => "bagian_{$item->id}_".substr(md5('adaptor'), 0, 12);

    ($this->petugas)(AntreanSiapDiambil::class)->mountAction(TestAction::make('serahkan')->table($pinjaman))
        ->assertSchemaStateSet([$isian($satu) => 1, $isian($dua) => 1])
        ->assertMountedActionModalSee([$satu->asset->inventory_number, $dua->asset->inventory_number])
        ->fillForm([$isian($dua) => 2])->callMountedAction()->assertHasFormErrors([$isian($dua)])
        ->fillForm([$isian($dua) => 0, 'tambahan' => [['unit' => [$satu->id], 'nama' => ' adaptor ', 'jumlah' => 1]]])
        ->callMountedAction()->assertNotified('Belum bisa diproses');
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Approved)->and(BorrowingComponent::count())->toBe(0);

    ($this->petugas)(AntreanSiapDiambil::class)->mountAction(TestAction::make('serahkan')->table($pinjaman))
        ->fillForm([$isian($dua) => 0])->callMountedAction()->assertHasNoFormErrors();
    expect($satu->components()->sole()->issued_quantity)->toBe(1)->and($dua->components()->sole()->issued_quantity)->toBe(0)
        ->and($pinjaman->fresh()->load('items.components', 'items.asset')->componentLines())
        ->toBe([$satu->asset->inventory_number => '1 Adaptor', $dua->asset->inventory_number => 'Adaptor tidak ikut diserahkan']);
});

it('mewajibkan tiap kelengkapan dicek di jendela Terima kembali, kosong dari awal', function () {
    $pinjaman = ($this->serahkan)($this->switch, 2);
    [$satu, $dua] = $pinjaman->items()->with(['asset', 'components'])->orderBy('id')->get()->all();
    [$a, $b] = [$satu->components->sole()->id, $dua->components->sole()->id];
    $layar = ($this->petugas)(AntreanDipinjam::class)->mountAction(TestAction::make('terima')->table($pinjaman))
        ->assertSchemaStateSet(["terima_{$satu->id}" => true, "terima_{$dua->id}" => true])
        ->assertMountedActionModalSee(['Semua lengkap', 'Belum kembali', 'Rusak'])->assertMountedActionModalDontSee('hilang');

    // Tanpa atribut required, supaya pesan di bawah yang tampil dan bukan pesan bawaan browser.
    $layar->assertMountedActionModalDontSeeHtml('required="required"')->assertMountedActionModalDontSeeHtml('aria-required="true"');
    $layar->callMountedAction()->assertHasFormErrors(["alasan_{$a}", "alasan_{$b}"])
        ->assertMountedActionModalSee("{$satu->asset->inventory_number}, Adaptor belum dicek. Centang bila lengkap, atau pilih Belum kembali atau Rusak.");
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);

    $layar->fillForm(["lengkap_{$a}" => true, "alasan_{$b}" => 'damaged'])->callMountedAction()->assertHasNoFormErrors(["alasan_{$a}"])->assertHasFormErrors(["catatan_{$b}"]);
    // Unit yang belum dibawa tidak perlu dicek kelengkapannya.
    $layar->fillForm(["terima_{$dua->id}" => false])->callMountedAction()->assertHasNoFormErrors()->assertNotified('Barang diterima');
    expect($satu->fresh()->item_status)->toBe(BorrowingItemStatus::ReturnReceived)->and($dua->fresh()->item_status)->toBe(BorrowingItemStatus::Issued)
        ->and(BorrowingComponent::find($a)->verification_status)->toBe(ComponentStatus::Matched)->and(BorrowingComponent::find($b)->verification_status)->toBe(ComponentStatus::Pending);
});

it('menyelesaikan kelengkapan dari antrean pemeriksaan', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    ($this->terima)($pinjaman);
    $id = ($this->bagian)($pinjaman);

    ($this->petugas)(AntreanPemeriksaan::class)
        ->assertTableActionHidden('periksa', $pinjaman)->assertTableActionHidden('periksaSekaligus', $pinjaman)
        ->mountAction(TestAction::make('kelengkapan')->table($pinjaman))
        ->fillForm(['components' => $id, 'hasil' => 'tutup'])->callMountedAction()->assertHasFormErrors(['reason'])
        ->fillForm(['reason' => 'Sudah dicari'])->callMountedAction()->assertHasNoFormErrors()->assertNotified('Kelengkapan ditutup')
        ->assertTableActionVisible('periksa', $pinjaman)->assertTableActionHidden('kelengkapan', $pinjaman);
    expect(BorrowingComponent::sole()->verification_status)->toBe(ComponentStatus::MissingConfirmed);
});

it('membawa catatan saat diterima ke jendela Periksa', function () {
    $pinjaman = ($this->serahkan)($this->switch, 3);
    [$satu, $dua, $tiga] = $pinjaman->items()->with(['asset', 'components'])->orderBy('id')->get()->all();
    $lengkap = fn (BorrowingItem ...$items): array => collect($items)->mapWithKeys(fn (BorrowingItem $item): array => ["lengkap_{$item->components->sole()->id}" => true])->all();

    ($this->petugas)(AntreanDipinjam::class)->mountAction(TestAction::make('terima')->table($pinjaman))
        ->fillForm([...$lengkap($satu, $dua, $tiga), 'kondisi' => [['unit' => [$dua->id], 'catatan' => 'Port 3 longgar']]])
        ->callMountedAction()->assertHasNoFormErrors();
    expect($dua->returnInspection()->sole()->notes)->toBe('Port 3 longgar')->and($satu->returnInspection()->sole()->notes)->toBeNull();

    // Unit bercatatan tidak ikut tercentang sebagai layak.
    ($this->petugas)(AntreanPemeriksaan::class)->mountAction(TestAction::make('periksaSekaligus')->table($pinjaman))
        ->assertSchemaStateSet(['items' => [$satu->id, $tiga->id]])->assertMountedActionModalSee('Saat diterima: Port 3 longgar')
        ->fillForm(['condition' => 'good'])->callMountedAction()->assertHasNoFormErrors();

    ($this->petugas)(AntreanPemeriksaan::class)->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->assertSchemaStateSet(['notes' => 'Port 3 longgar'])
        ->fillForm(['condition' => 'fair', 'notes' => null])->callMountedAction()->assertHasNoFormErrors();
    // Pemeriksaan tanpa catatan tidak menghapus catatan saat diterima.
    expect($dua->returnInspection()->sole())->notes->toBe('Port 3 longgar')->completed_at->not->toBeNull();
});

it('menolak catatan untuk unit yang tidak diterima', function () {
    $pinjaman = ($this->serahkan)($this->switch, 2);
    [$satu, $dua] = $pinjaman->items()->orderBy('id')->pluck('id')->all();

    expect(fn () => $this->flow->receive($pinjaman, $this->toolman, [$satu], [], [$dua => 'Retak']))->toThrow(WorkflowException::class, 'Ada catatan untuk unit yang tidak diterima');
});

/* Layar siswa */

it('memberi tahu siswa apa yang ikut dipinjam dan apa yang belum kembali', function () {
    ($this->siswa)(Katalog::class)->assertSee('Termasuk: 1 Adaptor. Wajib kembali lengkap.')
        ->call('tambah', $this->switch->id)->mountAction('ajukan')->assertMountedActionModalSee('Termasuk: 1 Adaptor. Wajib kembali lengkap.');

    $pinjaman = ($this->serahkan)($this->switch);
    ($this->siswa)(PinjamanSaya::class)->assertSee('Bawa adaptornya juga.')->assertDontSee('ke Toolman: ')->assertDontSee('Bawa 1 barang');
    ($this->terima)($pinjaman);
    ($this->siswa)(PinjamanSaya::class)->assertSee(['Bawa 1 barang ini ke Toolman', '1 kelengkapan belum kembali', '1 Adaptor (belum kembali, perlu dicek)'])->assertDontSee('hilang');
    ($this->siswa)(Katalog::class)->assertSee(['Bawa 1 barang ini ke Toolman', 'Belum bisa pinjam atau minta sampai ini beres.'])
        ->call('tambah', $this->switch->id)->assertNotified('Belum bisa meminjam');
});

it('menyebut kelengkapan mengikuti unit bila berbeda dalam satu kelompok', function (?array $lain, ?string $teks) {
    $this->switch->update(['kelompok_siswa' => 'Switch']);
    ($this->jenis)('Switch lain', 1, $lain, ['kelompok_siswa' => 'Switch']);
    $layar = ($this->siswa)(Katalog::class);

    $teks === null ? $layar->assertDontSee('Kelengkapan mengikuti') : $layar->assertSee($teks);
})->with([
    'sama' => [ADAPTOR, null],
    'berbeda' => [[['nama' => 'Kabel', 'jumlah' => 1]], 'Kelengkapan mengikuti unit yang diberikan.'],
    'belum diisi' => [null, 'Kelengkapan mengikuti unit yang diberikan.'],
]);

/* Katalog dan izin */

it('menolak membuka jenis yang kelengkapannya belum diisi lewat formulir Katalog', function () {
    $tutup = ($this->jenis)('PC Rakitan', 1, null, ['is_borrowable' => false]);
    $terbuka = ($this->jenis)('PC Lama', 1, null);
    $ubah = fn (CatalogItem $jenis) => ($this->petugas)(ManageCatalogItems::class)->mountAction(TestAction::make('edit')->table($jenis));

    $ubah($tutup)->assertSchemaStateSet(['status_kelengkapan' => 'belum'])->fillForm(['is_borrowable' => true])->callMountedAction()->assertHasFormErrors(['is_borrowable']);
    expect($tutup->fresh()->is_borrowable)->toBeFalse();
    $ubah($tutup)->fillForm(['is_borrowable' => true, 'status_kelengkapan' => 'tanpa'])->callMountedAction()->assertHasNoFormErrors();
    expect($tutup->fresh())->is_borrowable->toBeTrue()->kelengkapan->toBe([]);

    $ubah($terbuka)->fillForm(['specification' => 'Core i3'])->callMountedAction()->assertHasNoFormErrors();
    expect($terbuka->fresh())->is_borrowable->toBeTrue()->kelengkapan->toBeNull();
    $ubah($terbuka)->fillForm(['status_kelengkapan' => 'ada', 'daftar_kelengkapan' => [['nama' => ' Kabel  power ', 'jumlah' => '2']]])->callMountedAction()->assertHasNoFormErrors();
    expect($terbuka->fresh()->kelengkapan)->toBe([['nama' => 'Kabel power', 'jumlah' => 2]]);
    $ubah($terbuka)->assertSchemaStateSet(['status_kelengkapan' => 'ada']);
});

it('menolak seluruh aksi massal bila ada jenis yang belum diisi, dan menyaringnya', function () {
    $belum = ($this->jenis)('PC Rakitan', 1, null, ['is_borrowable' => false]);
    $siap = ($this->jenis)('Router', 1, [], ['is_borrowable' => false]);

    ($this->petugas)(ManageCatalogItems::class)->callTableBulkAction('bukaUntukSiswa', [$belum, $siap])->assertNotified('Belum bisa diproses');
    expect(CatalogItem::whereKey([$belum->id, $siap->id])->where('is_borrowable', true)->count())->toBe(0)
        ->and(fn () => app(StudentAccess::class)->set([$belum->id, $siap->id], true, $this->toolman))->toThrow(WorkflowException::class, 'Kelengkapan 1 jenis belum diisi: PC Rakitan.');

    ($this->petugas)(ManageCatalogItems::class)->filterTable('tanpa_kelengkapan')->assertCanSeeTableRecords([$belum])->assertCanNotSeeTableRecords([$siap, $this->switch]);
    app(StudentAccess::class)->set([$siap->id], true, $this->toolman);
    expect($siap->fresh()->is_borrowable)->toBeTrue();
});

it('membaca kelengkapan dari teks CSV', function () {
    expect(Kelengkapan::uraikan(''))->toBeNull()->and(Kelengkapan::uraikan('-'))->toBe([])
        ->and(Kelengkapan::uraikan('1 Adaptor; 2 Kabel  power'))->toBe([['nama' => 'Adaptor', 'jumlah' => 1], ['nama' => 'Kabel power', 'jumlah' => 2]])
        ->and(fn () => Kelengkapan::uraikan('Adaptor'))->toThrow(WorkflowException::class, 'kelengkapan harus seperti')
        ->and(fn () => Kelengkapan::uraikan('1 Adaptor; 1 adaptor'))->toThrow(WorkflowException::class, 'ditulis dua kali');
});

/* Data */

it('menjaga jumlah dan status di database', function (array $isi) {
    $item = ($this->serahkan)($this->switch)->items()->first();

    expect(fn () => DB::transaction(fn () => DB::table('borrowing_components')->insert([
        'borrowing_item_id' => $item->id, 'component_name_snapshot' => 'Kabel', 'required_quantity' => 1, 'issued_quantity' => 1, ...$isi,
    ])))->toThrow(QueryException::class);
})->with([
    'kembali lebih banyak' => [['returned_quantity' => 2]],
    'negatif' => [['returned_quantity' => -1]],
    'status tak dikenal' => [['verification_status' => 'hilang']],
    'ditutup tanpa pelaku' => [['verification_status' => 'missing_confirmed']],
]);

it('bisa dimigrasi turun dan naik lagi tanpa mengubah pinjaman', function () {
    $pinjaman = ($this->serahkan)($this->switch);
    $migrasi = require database_path('migrations/2026_12_26_000001_create_borrowing_components_table.php');

    $migrasi->down();
    expect(DB::getSchemaBuilder()->hasTable('borrowing_components'))->toBeFalse()->and(DB::getSchemaBuilder()->hasColumn('catalog_items', 'kelengkapan'))->toBeFalse();
    $migrasi->up();

    expect($this->switch->fresh()->kelengkapan)->toBeNull()->and($pinjaman->fresh()->status)->toBe(BorrowingStatus::Active);
    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    ($this->layak)($pinjaman);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
});
