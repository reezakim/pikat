<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Widgets\GrafikBarangTeratas;
use App\Filament\Admin\Widgets\GrafikKondisiAset;
use App\Filament\Admin\Widgets\GrafikMasalah;
use App\Filament\Admin\Widgets\GrafikPeminjaman;
use App\Filament\Admin\Widgets\GrafikStatusAset;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Location;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const GRAFIK = [GrafikStatusAset::class, GrafikKondisiAset::class, GrafikPeminjaman::class, GrafikBarangTeratas::class, GrafikMasalah::class];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->actingAs($this->kaprog);
    Filament::setCurrentPanel('admin');

    $this->data = fn (string $widget): array => (fn () => $this->getData())->call(Livewire::test($widget)->instance());
    $this->angka = fn (string $widget, int $set = 0): array => ($this->data)($widget)['datasets'][$set]['data'];
    $this->label = fn (string $widget): array => array_map(fn (array $label) => implode(' ', $label), ($this->data)($widget)['labels']);

    $this->pinjam = function (Asset $asset): Borrowing {
        $flow = app(BorrowingWorkflow::class);
        $borrowing = $flow->request(User::factory()->create(), 'Praktik', now()->addHour(), [$asset->catalog_item_id => 1]);
        $flow->approve($borrowing, $this->toolman, [$borrowing->items()->first()->id => $asset->id], now()->addHour());

        return $flow->checkout($borrowing, $this->toolman);
    };
    $this->kembalikan = function (Borrowing $borrowing, bool $rusak = false): void {
        $flow = app(BorrowingWorkflow::class);
        $item = $borrowing->items()->first();
        $flow->receive($borrowing, $this->toolman, [$item->id]);
        $rusak
            ? $flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Pecah')
            : $flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    };
});

it('tidak error pada database kosong dan menampilkan kalimat', function (string $widget, string $kalimat) {
    Livewire::test($widget)->assertOk()->assertSee($kalimat);
    expect(($this->data)($widget))->toBe([]);
})->with([
    [GrafikStatusAset::class, 'Belum ada aset aktif.'],
    [GrafikKondisiAset::class, 'Belum ada aset aktif.'],
    [GrafikPeminjaman::class, 'Belum ada peminjaman yang disetujui.'],
    [GrafikBarangTeratas::class, 'Belum ada barang yang dipinjam.'],
    [GrafikMasalah::class, 'Tidak ada keterlambatan atau kerusakan.'],
]);

it('menghitung aset per status dan kondisi, hanya yang aktif, dengan angka di label', function () {
    Asset::factory()->count(2)->create();
    Asset::factory()->create(['operational_status' => OperationalStatus::Maintenance, 'condition_status' => ConditionStatus::Damaged]);
    Asset::factory()->create(['is_active' => false]);

    expect(($this->angka)(GrafikStatusAset::class))->toBe([2, 1])
        ->and(($this->label)(GrafikStatusAset::class))->toBe(['Tersedia: 2', 'Dalam perbaikan: 1'])
        ->and(($this->angka)(GrafikKondisiAset::class))->toBe([2, 1])
        ->and(($this->label)(GrafikKondisiAset::class))->toBe(['Baik: 2', 'Rusak berat: 1']);
});

it('menghitung peminjaman per bulan dalam WIB untuk enam bulan', function () {
    $asset = Asset::factory()->create();
    ($this->pinjam)($asset);
    $lama = fn (string $waktu) => Borrowing::create([
        'transaction_number' => fake()->unique()->uuid(), 'user_id' => User::factory()->create()->id, 'purpose' => 'x', 'status' => 'completed',
        'requested_at' => now(), 'requested_due_at' => now(), 'approved_at' => CarbonImmutable::parse($waktu, 'Asia/Jakarta')->utc(),
    ]);
    // 30 Nov 22.00 UTC sudah 1 Des di WIB, dan 1 Juli 00.30 WIB masih 30 Juni di UTC.
    $lama('2026-12-01 05:00');
    $lama('2026-07-01 00:30');
    $lama('2026-06-30 23:30');

    expect(($this->angka)(GrafikPeminjaman::class))->toBe([1, 0, 0, 0, 0, 2])
        ->and(($this->label)(GrafikPeminjaman::class)[5])->toBe('Des 2026 2');
});

it('mengurutkan lima barang paling sering dipinjam', function () {
    $barang = collect(range(1, 6))->map(fn (int $n) => CatalogItem::factory()->create(['name' => "Barang {$n}"]));
    foreach ($barang as $indeks => $item) {
        foreach (range(1, $indeks + 1) as $ignored) {
            ($this->pinjam)(Asset::factory()->for($item, 'catalogItem')->create());
        }
    }
    // Pengajuan yang belum disetujui tidak dihitung.
    app(BorrowingWorkflow::class)->request(User::factory()->create(), 'x', now()->addHour(), [
        Asset::factory()->for($barang[0], 'catalogItem')->create()->catalog_item_id => 1,
    ]);

    expect(($this->angka)(GrafikBarangTeratas::class))->toBe([6, 5, 4, 3, 2])
        ->and(($this->label)(GrafikBarangTeratas::class)[0])->toBe('Barang 6: 6');
});

it('menghitung keterlambatan dan kerusakan per bulan', function () {
    $tepat = ($this->pinjam)(Asset::factory()->create());
    $terlambat = ($this->pinjam)(Asset::factory()->create());
    ($this->kembalikan)($tepat);
    $this->travel(2)->hours();
    ($this->kembalikan)($terlambat, rusak: true);

    expect(($this->angka)(GrafikMasalah::class, 0))->toBe([0, 0, 0, 0, 0, 1])
        ->and(($this->angka)(GrafikMasalah::class, 1))->toBe([0, 0, 0, 0, 0, 1])
        ->and(($this->label)(GrafikMasalah::class)[5])->toBe('Des 2026 Telat: 1 Rusak: 1');
});

it('mengirim opsi yang bisa dilengkapi chart.js Filament', function (string $widget) {
    Asset::factory()->create();
    $opsi = json_decode(json_encode((fn () => $this->getOptions())->call(Livewire::test($widget)->instance())));

    // Filament menulis properti ke dalam kunci-kunci ini. Nilai selain objek membuat skripnya berhenti dengan
    // TypeError, dan grafik selamanya "memuat".
    foreach ([
        'animation', 'font', 'elements', 'elements.bar',
        'scales', 'scales.x', 'scales.x.border', 'scales.x.grid', 'scales.y', 'scales.y.border', 'scales.y.grid',
        'plugins', 'plugins.tooltip', 'plugins.legend', 'plugins.legend.labels',
    ] as $kunci) {
        $nilai = data_get($opsi, $kunci);
        expect($nilai === null || is_object($nilai))->toBeTrue("Opsi {$kunci} harus objek atau tidak diisi.");
    }

    expect($opsi->animation->duration)->toBe(0);
})->with(GRAFIK);

it('memuat skrip grafik dari aplikasi sendiri, dan berkasnya ada', function () {
    $halaman = $this->get('/admin/ringkasan')->assertOk()->getContent();

    expect($halaman)->toContain('/js/filament/widgets/components/chart.js')
        ->and(file_exists(public_path('js/filament/widgets/components/chart.js')))->toBeTrue()
        ->and(preg_match('#src="https?://(cdn|unpkg|cdnjs)#', $halaman))->toBe(0);
});

it('memakai satu kueri per grafik', function (string $widget) {
    ($this->kembalikan)(($this->pinjam)(Asset::factory()->create()), rusak: true);
    $instance = Livewire::test($widget)->instance();

    DB::flushQueryLog();
    DB::enableQueryLog();
    (fn () => $this->getData())->call($instance);
    DB::disableQueryLog();

    expect(DB::getQueryLog())->toHaveCount(1);
})->with(GRAFIK);

it('tidak menambah kueri halaman Ringkasan seiring jumlah data', function () {
    $hitung = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/ringkasan')->assertOk()->assertSee('Aset per status')->assertSee('Keterlambatan dan kerusakan per bulan');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    ($this->kembalikan)(($this->pinjam)(Asset::factory()->create()), rusak: true);
    $hitung();
    $sedikit = $hitung();

    foreach (range(1, 8) as $nomor) {
        ($this->kembalikan)(($this->pinjam)(Asset::factory()->create()), rusak: $nomor % 2 === 0);
    }

    expect($hitung())->toBe($sedikit);
});

it('melarang siswa dan Toolman melihat grafik, juga bila widget dipanggil langsung', function (RoleName $role, string $widget) {
    $this->actingAs(User::factory()->role($role)->create());

    expect($widget::canView())->toBeFalse();
    Livewire::test($widget)->assertForbidden();
})->with([RoleName::Student, RoleName::Toolman])->with(GRAFIK);

it('mengalihkan siswa dari Aset, Pengajuan, dan Ringkasan ke panel siswa', function (string $url) {
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect('/siswa');
})->with(['/admin/aset', '/admin/pengajuan', '/admin/ringkasan']);

it('menampilkan Aset kepada Kaprog dengan tab, filter, dan detail', function () {
    $lokasi = Location::factory()->create(['name' => 'R. Toolman']);
    $a = Asset::factory()->for($lokasi)->create();
    $b = Asset::factory()->create(['operational_status' => OperationalStatus::Maintenance]);

    Livewire::test(ManageAssets::class)
        ->assertCanSeeTableRecords([$a, $b])
        ->filterTable('operational_status', OperationalStatus::Maintenance->value)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    Livewire::test(ManageAssets::class)->set('activeTab', "lokasi-{$lokasi->id}")->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    Livewire::test(ManageAssets::class)
        ->mountAction(TestAction::make('detail')->table($a))
        ->assertMountedActionModalSee(['Riwayat kerusakan', 'Peminjam sekarang']);

    $this->get('/admin/aset')->assertOk()->assertSee('Aset');
});

it('menolak Kaprog membuat, mengubah, atau menghapus aset, juga lewat permintaan Livewire', function () {
    $asset = Asset::factory()->create(['notes' => 'asli']);
    $registry = app(AssetRegistry::class);

    expect($this->kaprog->can('create', Asset::class))->toBeFalse()
        ->and($this->kaprog->can('update', $asset))->toBeFalse()
        ->and($this->kaprog->can('delete', $asset))->toBeFalse()
        ->and($this->kaprog->can('deleteAny', Asset::class))->toBeFalse()
        ->and(fn () => $registry->update($asset, ['notes' => 'x'], $this->kaprog))->toThrow(AuthorizationException::class)
        ->and(fn () => $registry->create(['notes' => 'x'], $this->kaprog))->toThrow(AuthorizationException::class);

    // Permintaan mentah, tanpa lewat tombol: aksinya tidak boleh terpasang.
    foreach ([
        ['create', [], []],
        ['edit', [], ['table' => true, 'recordKey' => (string) $asset->id]],
        ['delete', [], ['table' => true, 'recordKey' => (string) $asset->id]],
        ['pasangFoto', [], ['table' => true, 'bulk' => true]],
        ['lepasFoto', [], ['table' => true, 'bulk' => true]],
    ] as [$aksi, $argumen, $konteks]) {
        Livewire::test(ManageAssets::class)
            ->set('selectedTableRecords', [(string) $asset->id])
            ->call('mountAction', $aksi, $argumen, $konteks)
            ->assertSet('mountedActions', [])
            ->call('callMountedAction');
    }

    expect(Asset::count())->toBe(1)->and($asset->fresh()->notes)->toBe('asli');
});
