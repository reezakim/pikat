<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/** P47: aksi massal "Jadikan bisa dipinjam" dan "Jadikan terpasang tetap", dan tanda khusus guru per unit. */
beforeEach(function () {
    $this->registry = app(AssetRegistry::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->jenis = CatalogItem::factory()->create(['name' => 'Router']);
    $this->unit = function (array $data = []): Asset {
        $aset = Asset::factory()->for($this->jenis, 'catalogItem')->create();
        $aset->forceFill(['operational_status' => OperationalStatus::PermanentPlacement, ...$data])->save();

        return $aset;
    };
    $this->layar = function () {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);

        return Livewire::test(ManageAssets::class);
    };
});

it('membuka unit terpasang tetap, melewati yang tidak memenuhi syarat, dan mencatat auditnya', function () {
    $layak = collect([($this->unit)(), ($this->unit)(['condition_status' => ConditionStatus::Fair]), ($this->unit)(['needs_verification' => true])]);
    $terikat = ($this->unit)(['operational_status' => OperationalStatus::Ready]);
    $siswa = User::factory()->create();
    $flow = app(BorrowingWorkflow::class);
    $pinjaman = $flow->request($siswa, 'Praktik', now()->addDay(), [$this->jenis->id => 1]);
    $flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $terikat->id], now()->addDay());
    $dilewati = [
        ($this->unit)(['condition_status' => ConditionStatus::Damaged]), ($this->unit)(['condition_status' => ConditionStatus::Unknown]),
        ($this->unit)(['condition_status' => ConditionStatus::Unknown]), ($this->unit)(['is_active' => false]),
        ($this->unit)(['operational_status' => OperationalStatus::Ready]), $terikat,
    ];
    $ids = [...$layak->pluck('id'), ...collect($dilewati)->pluck('id'), 999999];

    $hasil = $this->registry->makeBorrowable($ids, true, $this->toolman);
    expect($hasil['changed'])->toBe(3)->and($hasil['skipped'])->toEqualCanonicalizing([
        'Sudah dihapus' => 1, 'Kondisi Rusak berat' => 1, 'Kondisi Belum diperiksa' => 2, 'Diarsipkan' => 1, 'Status Tersedia' => 1, 'Terikat peminjaman' => 1,
    ]);
    $layak->each(fn (Asset $aset) => expect($aset->refresh())->operational_status->toBe(OperationalStatus::Ready)->khusus_guru->toBeTrue());
    expect($layak->last()->needs_verification)->toBeTrue()
        ->and($layak->last()->allocationBlockReason())->toContain('diverifikasi')
        ->and($terikat->fresh()->khusus_guru)->toBeFalse()
        ->and($pinjaman->items()->sole()->item_status)->toBe(BorrowingItemStatus::Approved);

    $audit = AuditLog::where('action', 'asset.updated')->get();
    expect($audit)->toHaveCount(3)
        ->and($audit->first()->user_id)->toBe($this->toolman->id)
        ->and($audit->first()->before_data)->toMatchArray(['operational_status' => 'permanent_placement', 'khusus_guru' => false])
        ->and($audit->first()->after_data)->toMatchArray(['operational_status' => 'ready', 'khusus_guru' => true]);

    // Kebalikannya. Tanda khusus guru dibiarkan.
    $balik = $this->registry->makePermanent($ids, $this->toolman);
    expect($balik['changed'])->toBe(4)->and($balik['skipped'])->toMatchArray(['Terikat peminjaman' => 1, 'Diarsipkan' => 1])
        ->and($layak->first()->fresh())->operational_status->toBe(OperationalStatus::PermanentPlacement)->khusus_guru->toBeTrue();
});

it('membuka untuk siswa juga bila dipilih', function () {
    $unit = ($this->unit)(['khusus_guru' => true]);
    $this->registry->makeBorrowable([$unit->id], false, $this->toolman);

    expect($unit->fresh())->khusus_guru->toBeFalse()->operational_status->toBe(OperationalStatus::Ready);
});

it('hanya untuk Toolman dan Admin di luar ruang demo', function () {
    $unit = ($this->unit)();

    foreach ([RoleName::Student, RoleName::Teacher, RoleName::Kaprog] as $peran) {
        $siapa = User::factory()->role($peran)->create();
        expect(fn () => $this->registry->makeBorrowable([$unit->id], true, $siapa))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->registry->makePermanent([$unit->id], $siapa))->toThrow(AuthorizationException::class);
    }

    $demo = User::factory()->role(RoleName::Toolman)->make();
    $demo->demo_room_id = 1;
    expect(fn () => $this->registry->makeBorrowable([$unit->id], true, $demo))->toThrow(AuthorizationException::class);

    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->role(RoleName::Kaprog)->create());
    Livewire::test(ManageAssets::class)->assertTableBulkActionHidden('bisaDipinjam')->assertTableBulkActionHidden('terpasangTetap');
});

it('menjalankan aksi massal dari menu Aset dengan bawaan khusus guru dan melaporkan hitungannya', function () {
    $units = collect([($this->unit)(), ($this->unit)(), ($this->unit)(['condition_status' => ConditionStatus::Unknown])]);

    ($this->layar)()->mountTableBulkAction('bisaDipinjam', $units->all())->assertTableBulkActionDataSet(['untuk' => 'guru'])
        ->callMountedTableBulkAction()->assertHasNoTableBulkActionErrors()->assertNotified('2 unit diubah, 1 dilewati');
    expect(Asset::where('khusus_guru', true)->where('operational_status', OperationalStatus::Ready)->count())->toBe(2);

    ($this->layar)()->callTableBulkAction('terpasangTetap', $units->take(2)->all())->assertNotified('2 unit diubah');
    expect(Asset::where('operational_status', OperationalStatus::PermanentPlacement)->count())->toBe(3);
});

it('menyelesaikan ratusan unit sekaligus', function () {
    $ids = Asset::factory()->count(400)->for($this->jenis, 'catalogItem')->create(['operational_status' => OperationalStatus::PermanentPlacement])->pluck('id')->all();

    expect($this->registry->makeBorrowable($ids, true, $this->toolman))->toBe(['changed' => 400, 'skipped' => []])
        ->and(AuditLog::where('action', 'asset.updated')->count())->toBe(400);
});

it('mengubah tanda per unit lewat formulir, dan menampilkannya sebagai lencana dan saringan', function () {
    $unit = ($this->unit)(['operational_status' => OperationalStatus::Ready]);
    $lain = ($this->unit)(['operational_status' => OperationalStatus::Ready]);

    ($this->layar)()->callTableAction('edit', $unit, ['khusus_guru' => true])->assertHasNoTableActionErrors()
        ->assertSee(Asset::MARK_TEACHER)
        ->filterTable('khusus_guru', true)->assertCanSeeTableRecords([$unit])->assertCanNotSeeTableRecords([$lain]);
    expect($unit->fresh()->khusus_guru)->toBeTrue()
        ->and(AuditLog::where('action', 'asset.updated')->sole()->after_data)->toBe(['khusus_guru' => true])
        ->and((new Asset(['khusus_guru' => true]))->khusus_guru)->toBeFalsy();
});

it('mengecualikan beberapa kategori dan tipe sekaligus', function () {
    $lemari = CatalogItem::factory()->create(['name' => 'Lemari']);
    [$router, $kotak] = [($this->unit)(), Asset::factory()->for($lemari, 'catalogItem')->create()];

    ($this->layar)()->filterTable('kecuali', ['kategori' => [$lemari->category_id]])
        ->assertCanSeeTableRecords([$router])->assertCanNotSeeTableRecords([$kotak])
        ->filterTable('kecuali', ['kategori' => [$lemari->category_id, $this->jenis->category_id]])->assertCountTableRecords(0);
});
