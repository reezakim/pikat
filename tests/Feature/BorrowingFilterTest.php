<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ListBorrowings;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->wib = fn (string $waktu): CarbonImmutable => CarbonImmutable::parse($waktu, 'Asia/Jakarta')->utc();

    $this->buat = function (BorrowingStatus $status, BorrowingItemStatus $itemStatus, array $data = [], array $item = []): Borrowing {
        $borrowing = Borrowing::create([
            'transaction_number' => fake()->unique()->uuid(),
            'user_id' => User::factory()->create(['class_name' => 'XI TKJ 1'])->id,
            'purpose' => 'Praktik',
            'requested_at' => now(),
            'requested_due_at' => now()->addDays(3),
            'approved_due_at' => $status === BorrowingStatus::PendingApproval ? null : now()->addDays(3),
            'status' => $status,
            ...$data,
        ]);
        $asset = in_array($itemStatus, [BorrowingItemStatus::Requested, BorrowingItemStatus::Rejected], true) ? null : Asset::factory()->create();
        $borrowing->items()->create([
            'catalog_item_id' => $asset?->catalog_item_id ?? CatalogItem::factory()->create()->id,
            'asset_id' => $asset?->id,
            'tracking_mode_snapshot' => 'individual',
            'item_status' => $itemStatus,
            'quantity_issued' => 1,
            ...$item,
        ]);

        return $borrowing;
    };
    $this->kembali = fn (Borrowing $borrowing, CarbonImmutable $waktu, string $hasil = 'passed') => $borrowing->items()->first()->inspections()
        ->create(['inspection_type' => 'return', 'received_at' => $waktu, 'completed_at' => $waktu, 'overall_result' => $hasil, 'condition_status' => $hasil === 'passed' ? 'good' : 'damaged']);

    $this->ajuan = ($this->buat)(BorrowingStatus::PendingApproval, BorrowingItemStatus::Requested);
    $this->siap = ($this->buat)(BorrowingStatus::Approved, BorrowingItemStatus::Approved);
    $this->aktif = ($this->buat)(BorrowingStatus::Active, BorrowingItemStatus::Issued);
    $this->lewat = ($this->buat)(BorrowingStatus::Active, BorrowingItemStatus::Issued, ['approved_due_at' => now()->subHour()]);
    $this->rusak = ($this->buat)(BorrowingStatus::FollowUp, BorrowingItemStatus::FollowUp, ['approved_due_at' => now()->subHour()]);
    $this->selesai = ($this->buat)(BorrowingStatus::Completed, BorrowingItemStatus::Completed, ['approved_due_at' => now()->subHour()]);
    $this->ditolak = ($this->buat)(BorrowingStatus::Rejected, BorrowingItemStatus::Rejected);

    $this->semua = ['ajuan', 'siap', 'aktif', 'lewat', 'rusak', 'selesai', 'ditolak'];
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    // Setiap pemeriksaan menyebut himpunan lengkap: yang harus tampil dan yang tidak.
    $this->periksa = function ($page, array $tampil) {
        return $page
            ->assertCanSeeTableRecords(array_map(fn (string $nama) => $this->{$nama}, $tampil))
            ->assertCanNotSeeTableRecords(array_map(fn (string $nama) => $this->{$nama}, array_diff($this->semua, $tampil)))
            ->assertCountTableRecords(count($tampil));
    };
    $this->saring = fn (string $nama, mixed $nilai, array $tampil) => ($this->periksa)(
        Livewire::test(ListBorrowings::class)->filterTable($nama, $nilai),
        $tampil,
    );
});

it('menampilkan himpunan yang benar di tiap tab', function (string $tab, array $tampil) {
    ($this->periksa)(Livewire::test(ListBorrowings::class)->set('activeTab', $tab), $tampil);
})->with([
    ['semua', ['ajuan', 'siap', 'aktif', 'lewat', 'rusak', 'selesai', 'ditolak']],
    ['persetujuan', ['ajuan']],
    ['siap', ['siap']],
    ['dipinjam', ['aktif', 'lewat']],
    ['lewat', ['lewat']],
    ['tindak-lanjut', ['rusak']],
]);

it('menghitung jumlah tab dengan satu kueri agregat', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $jumlah = Borrowing::tabCounts();
    DB::disableQueryLog();

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($jumlah)->toBe(['semua' => 7, 'persetujuan' => 1, 'siap' => 1, 'dipinjam' => 2, 'lewat' => 1, 'tindak_lanjut' => 1]);

    $lencana = collect(Livewire::test(ListBorrowings::class)->instance()->getTabs())->map(fn ($tab) => $tab->getBadge())->all();
    expect($lencana)->toBe(['semua' => '7', 'persetujuan' => '1', 'siap' => '1', 'dipinjam' => '2', 'lewat' => '1', 'tindak-lanjut' => '1']);
});

it('tetap menghitung transaksi campuran di Perlu tindak lanjut', function () {
    $asset = Asset::factory()->create();
    $this->aktif->items()->create([
        'catalog_item_id' => $asset->catalog_item_id, 'asset_id' => $asset->id, 'tracking_mode_snapshot' => 'individual',
        'item_status' => BorrowingItemStatus::FollowUp, 'quantity_issued' => 1,
    ]);

    expect(Borrowing::tabCounts()['tindak_lanjut'])->toBe(2);
    ($this->periksa)(Livewire::test(ListBorrowings::class)->set('activeTab', 'tindak-lanjut'), ['rusak', 'aktif']);
});

it('menyaring menurut beberapa status', function () {
    ($this->saring)('status', [BorrowingStatus::Approved->value, BorrowingStatus::Rejected->value], ['siap', 'ditolak']);
});

it('menyaring menurut tenggat', function (string $pilihan, array $tampil) {
    $this->siap->update(['approved_due_at' => ($this->wib)('2026-12-01 23:30')]);
    $this->aktif->update(['approved_due_at' => ($this->wib)('2026-12-02 09:00')]);
    $this->ajuan->update(['requested_due_at' => ($this->wib)('2026-12-01 15:00')]);
    // Awal hari WIB, masih kemarin menurut UTC.
    $this->lewat->update(['approved_due_at' => ($this->wib)('2026-12-01 00:30')]);
    $this->rusak->update(['approved_due_at' => ($this->wib)('2026-11-30 23:30')]);

    ($this->saring)('tenggat', $pilihan, $tampil);
})->with([
    ['hari_ini', ['siap', 'ajuan', 'lewat']],
    ['24_jam', ['siap', 'aktif', 'ajuan']],
    ['lewat', ['lewat']],
]);

it('menyaring menurut rentang tanggal diajukan dalam WIB', function () {
    $this->ajuan->update(['requested_at' => ($this->wib)('2026-11-28 00:00')]);
    $this->siap->update(['requested_at' => ($this->wib)('2026-11-29 23:59')]);
    $this->aktif->update(['requested_at' => ($this->wib)('2026-11-30 00:00')]);
    $this->lewat->update(['requested_at' => ($this->wib)('2026-11-27 23:59')]);

    ($this->saring)('diajukan', ['dari' => '2026-11-28', 'sampai' => '2026-11-29'], ['ajuan', 'siap'])
        ->assertSee('Diajukan dari: 28 Nov 2026');
});

it('menyaring menurut siswa', function () {
    ($this->saring)('siswa', $this->aktif->user, ['aktif']);
});

it('menyaring menurut kelas', function () {
    $this->siap->user->update(['class_name' => 'XII TKJ 2']);

    ($this->saring)('kelas', 'XII TKJ 2', ['siap']);
});

it('menyaring menurut barang', function () {
    ($this->saring)('barang', $this->rusak->items->first()->catalog_item_id, ['rusak']);
});

it('menyaring menurut nomor inventaris', function () {
    $this->aktif->items->first()->asset->update(['inventory_number' => 'PIKAT-XYZ-9']);

    ($this->saring)('inventaris', ['nomor' => 'xyz-9'], ['aktif'])->assertSee('Nomor inventaris: xyz-9');
});

it('menganggap tanda khusus sebagai teks di nomor inventaris', function () {
    ($this->saring)('inventaris', ['nomor' => '%'], []);
});

it('menyaring menurut penyetuju', function () {
    $this->siap->update(['approved_by' => $this->toolman->id]);

    ($this->saring)('penyetuju', $this->toolman, ['siap']);
});

it('menyaring yang terlambat saat dikembalikan', function () {
    ($this->kembali)($this->selesai, now()->toImmutable());
    $this->rusak->update(['approved_due_at' => now()->addHour()]);
    ($this->kembali)($this->rusak, now()->toImmutable(), 'damaged');

    ($this->saring)('terlambat', true, ['selesai']);
});

it('menyaring yang pernah rusak, walau sudah selesai', function () {
    ($this->kembali)($this->selesai, now()->toImmutable(), 'damaged');
    ($this->kembali)($this->aktif, now()->toImmutable());

    ($this->saring)('rusak', true, ['selesai']);
});

it('menyaring yang diajukan setelah batas jam', function () {
    $this->ajuan->items()->update(['after_cutoff' => true]);

    ($this->saring)('batas', true, ['ajuan']);
});

it('menggabungkan tab, filter, dan pencarian', function () {
    $page = Livewire::test(ListBorrowings::class)->set('activeTab', 'dipinjam')->filterTable('siswa', $this->aktif->user);
    ($this->periksa)($page, ['aktif']);

    ($this->periksa)(
        Livewire::test(ListBorrowings::class)->resetTableFilters()->searchTable($this->siap->transaction_number),
        ['siap'],
    );
});

it('mempertahankan filter di sesi dan menyediakan Hapus filter', function () {
    Livewire::test(ListBorrowings::class)->filterTable('status', [BorrowingStatus::Approved->value])->assertSee('Hapus filter');

    $page = ($this->periksa)(Livewire::test(ListBorrowings::class), ['siap']);
    ($this->periksa)($page->removeTableFilters(), $this->semua);
    ($this->periksa)(Livewire::test(ListBorrowings::class), $this->semua);
});

it('melarang siswa dan Kaprog membuka Pengajuan', function () {
    $this->actingAs(User::factory()->role(RoleName::Kaprog)->create())->get('/admin/pengajuan')->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/admin/pengajuan')->assertRedirect('/siswa');
});
