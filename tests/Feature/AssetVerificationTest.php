<?php

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Student\Pages\Katalog;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->registry = app(AssetRegistry::class);
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create();
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop Tes']);

    $this->unit = function (array $data = [], bool $verifikasi = false): Asset {
        $unit = Asset::factory()->for($this->laptop, 'catalogItem')->create($data);
        $unit->forceFill(['needs_verification' => $verifikasi])->save();

        return $unit->refresh();
    };
    $this->katalog = function () {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test(Katalog::class);
    };
    $this->layar = function (?User $user = null) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($user ?? $this->toolman);

        return Livewire::test(ManageAssets::class);
    };
});

dataset('tersembunyi', [
    'perlu verifikasi' => [[], true, 'perlu diverifikasi'],
    'penempatan tetap' => [['operational_status' => 'permanent_placement'], false, 'terpasang tetap'],
    'verifikasi mengalahkan penempatan tetap' => [['operational_status' => 'permanent_placement'], true, 'perlu diverifikasi'],
]);

it('tidak menghitung unit tersembunyi di katalog siswa', function (array $data, bool $verifikasi, string $pesan) {
    ($this->unit)();
    ($this->unit)($data, $verifikasi);

    ($this->katalog)()->assertSee('Laptop Tes')->assertSee('Tersedia 1 dari 1 unit')
        ->call('pilihTab', 'minta')->assertDontSee('Laptop Tes');
    expect(Asset::query()->allocatable()->count())->toBe(1)
        ->and(CatalogItem::withAvailableCount()->find($this->laptop->id)->available_count)->toBe(1);
})->with('tersembunyi');

it('menyembunyikan jenis yang semua unitnya tersembunyi dan menolak pengajuannya', function (array $data, bool $verifikasi, string $pesan) {
    ($this->unit)($data, $verifikasi);

    ($this->katalog)()->assertDontSee('Laptop Tes')
        ->call('tambah', $this->laptop->id)->assertSet('keranjang', []);
    expect(fn () => $this->flow->request($this->student, 'x', now()->addDay(), [$this->laptop->id => 1]))
        ->toThrow(WorkflowException::class, 'tidak dapat dipinjam');
})->with('tersembunyi');

it('menolak alokasi dan serah-terima unit tersembunyi', function (array $data, bool $verifikasi, string $pesan) {
    $baik = ($this->unit)();
    $tersembunyi = ($this->unit)($data, $verifikasi);

    $pinjam = $this->flow->request($this->student, 'x', now()->addDay(), [$this->laptop->id => 1]);
    $item = $pinjam->items()->sole();
    expect(fn () => $this->flow->approve($pinjam, $this->toolman, [$item->id => $tersembunyi->id], now()->addDay()))
        ->toThrow(WorkflowException::class, $pesan);

    $this->flow->approve($pinjam, $this->toolman, [$item->id => $baik->id], now()->addDay());
    $baik->forceFill([...$data, 'needs_verification' => $verifikasi])->save();
    expect(fn () => $this->flow->checkout($pinjam, $this->toolman))->toThrow(WorkflowException::class, $pesan);
})->with('tersembunyi');

it('menurunkan penanda, mengubah kondisi, dan mencatat audit', function () {
    $unit = ($this->unit)(['notes' => 'Kondisi belum diverifikasi fisik.', 'condition_status' => 'good'], true);

    ($this->layar)()->callAction(TestAction::make('verifikasi')->table($unit), ['condition' => 'fair', 'note' => 'Engsel longgar'])
        ->assertHasNoFormErrors();

    expect($unit->fresh())->needs_verification->toBeFalse()->condition_status->toBe(ConditionStatus::Fair)
        ->operational_status->toBe(OperationalStatus::Ready)
        ->notes->toBe("Kondisi belum diverifikasi fisik.\nVerifikasi: Engsel longgar")
        ->and($unit->fresh()->allocationBlockReason())->toBeNull();

    $log = AuditLog::where('action', 'asset.verified')->sole();
    expect($log->user_id)->toBe($this->toolman->id)->and($log->subject_id)->toBe($unit->id)
        ->and($log->before_data)->toMatchArray(['needs_verification' => true, 'condition_status' => 'good'])
        ->and($log->after_data)->toMatchArray(['needs_verification' => false, 'condition_status' => 'fair', 'note' => 'Engsel longgar']);
});

it('tetap tidak meminjamkan unit yang diverifikasi rusak berat', function (string $status, OperationalStatus $hasil) {
    $unit = ($this->unit)(['operational_status' => $status], true);
    $this->registry->verify($unit, $this->toolman, ConditionStatus::Damaged);

    expect($unit->fresh())->condition_status->toBe(ConditionStatus::Damaged)->operational_status->toBe($hasil)
        ->and($unit->fresh()->allocationBlockReason())->not->toBeNull()
        ->and(Asset::query()->allocatable()->count())->toBe(0);
})->with([
    ['ready', OperationalStatus::Unusable],
    ['unusable', OperationalStatus::Unusable],
    ['permanent_placement', OperationalStatus::PermanentPlacement],
]);

it('menolak verifikasi kedua dan kondisi yang tidak sah', function () {
    $unit = ($this->unit)([], true);
    expect(fn () => $this->registry->verify($unit, $this->toolman, ConditionStatus::Unknown))->toThrow(WorkflowException::class);

    $this->registry->verify($unit, $this->toolman, ConditionStatus::Good);
    expect(fn () => $this->registry->verify($unit, $this->toolman, ConditionStatus::Fair))->toThrow(WorkflowException::class, 'sudah diverifikasi');
    ($this->layar)()->assertActionHidden(TestAction::make('verifikasi')->table($unit));
});

it('menolak Kaprog dan siswa memverifikasi, juga lewat panggilan langsung', function () {
    $unit = ($this->unit)([], true);

    foreach ([$this->kaprog, $this->student] as $user) {
        expect(fn () => $this->registry->verify($unit, $user, ConditionStatus::Good))->toThrow(AuthorizationException::class);
    }

    ($this->layar)($this->kaprog)->assertCanSeeTableRecords([$unit])->assertSee('Perlu verifikasi')
        ->assertActionHidden(TestAction::make('verifikasi')->table($unit))
        ->call('mountAction', 'verifikasi', [], ['table' => true, 'recordKey' => (string) $unit->id])
        ->assertSet('mountedActions', [])->call('callMountedAction');

    expect($unit->fresh()->needs_verification)->toBeTrue()->and(AntreanVerifikasi::canView())->toBeFalse();
});

it('tidak bisa menurunkan penanda lewat formulir aset', function () {
    $unit = ($this->unit)([], true);
    $this->registry->update($unit, ['notes' => 'x', 'needs_verification' => false], $this->toolman);

    expect($unit->fresh())->needs_verification->toBeTrue()->notes->toBe('x');
});

it('menampilkan antrean Perlu verifikasi di Meja Toolman', function () {
    $perlu = ($this->unit)([], true);
    $biasa = ($this->unit)();
    $arsip = ($this->unit)(['is_active' => false], true);
    ($this->layar)();

    Livewire::test(AntreanVerifikasi::class)->assertSee('Perlu verifikasi (1)')
        ->assertCanSeeTableRecords([$perlu])->assertCanNotSeeTableRecords([$biasa, $arsip])
        ->callAction(TestAction::make('verifikasi')->table($perlu), ['condition' => 'good'])->assertHasNoFormErrors();
    Livewire::test(AntreanVerifikasi::class)->assertSee('Perlu verifikasi (0)');
    $this->get('/admin/meja')->assertOk()->assertSee('Perlu verifikasi (0)');
});

it('menyaring Perlu verifikasi dan Penempatan tetap', function () {
    $biasa = ($this->unit)();
    $perlu = ($this->unit)([], true);
    $tetap = ($this->unit)(['operational_status' => 'permanent_placement']);
    $keduanya = ($this->unit)(['operational_status' => 'permanent_placement'], true);

    ($this->layar)()->assertCanSeeTableRecords([$biasa, $perlu, $tetap, $keduanya]);
    ($this->layar)()->filterTable('perlu_verifikasi', true)
        ->assertCanSeeTableRecords([$perlu, $keduanya])->assertCanNotSeeTableRecords([$biasa, $tetap])->assertCountTableRecords(2);
    ($this->layar)()->filterTable('penempatan_tetap', true)
        ->assertCanSeeTableRecords([$tetap, $keduanya])->assertCanNotSeeTableRecords([$biasa, $perlu])->assertCountTableRecords(2);

    expect($biasa->markers())->toBe([])->and($perlu->markers())->toBe(['Perlu verifikasi'])
        ->and($tetap->markers())->toBe(['Penempatan tetap'])->and($keduanya->markers())->toBe(['Perlu verifikasi', 'Penempatan tetap']);
});

it('tidak menambah kueri menu Aset seiring jumlah baris di halaman', function () {
    $hitung = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->layar)()->set('tableRecordsPerPage', 50);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 10) as $ignored) {
        ($this->unit)([], true);
    }
    $hitung();
    $sedikit = $hitung();

    foreach (range(1, 50) as $nomor) {
        ($this->unit)(['catalog_item_id' => CatalogItem::factory()->create()->id], $nomor % 2 === 0);
    }
    expect($hitung())->toBe($sedikit);
});

it('memakai indeks untuk lokasi dan verifikasi', function () {
    $indeks = collect(DB::select("SELECT indexname FROM pg_indexes WHERE tablename = 'assets'"))->pluck('indexname');

    expect($indeks)->toContain('assets_location_id_index', 'assets_needs_verification_index', 'assets_source_unit_unique');
});

it('mengembalikan penanda aset demo saat demo-reset', function () {
    $this->seed();
    $demo = Asset::firstWhere('inventory_number', 'PIKAT-CMP-201');
    $demo->forceFill(['needs_verification' => true])->save();
    $lain = ($this->unit)([], true);

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();

    expect($demo->fresh()->needs_verification)->toBeFalse()->and($lain->fresh()->needs_verification)->toBeTrue();
});

it('mengatur kode kategori di menu Kategori', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $kategori = Category::factory()->create();
    $ubah = fn (string $kode) => Livewire::test(ManageCategories::class)
        ->callAction(TestAction::make('edit')->table($kategori), ['code' => $kode]);

    $ubah('abc')->assertHasFormErrors(['code']);
    $ubah('ABC')->assertHasNoFormErrors();
    expect($kategori->fresh()->code)->toBe('ABC');
});
