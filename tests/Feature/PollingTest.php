<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ListFollowUps;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\RingkasanAset;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Filament\Support\LoncengPikat;
use App\Filament\Support\Polling;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\PengajuanBaru;
use App\Services\BorrowingWorkflow;
use App\Services\FollowUps;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->siswa = User::factory()->create();
    $this->nomor = 0;

    /** Membuat $n pinjaman sampai tahap tertentu, masing-masing dengan barang dan unit sendiri. */
    $this->buat = function (int $n, string $sampai = 'diajukan'): void {
        foreach (range(1, $n) as $_) {
            $this->nomor++;
            $barang = CatalogItem::factory()->create(['name' => "Router {$this->nomor}"]);
            $unit = Asset::factory()->for($barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);
            $pinjaman = $this->flow->request($this->siswa, 'Praktik', now()->addDays(2), [$barang->id => 1]);
            if ($sampai === 'diajukan') {
                continue;
            }

            $item = $pinjaman->items()->sole();
            $this->flow->approve($pinjaman, $this->toolman, [$item->id => $unit->id], now()->addDays(2));
            $this->flow->checkout($pinjaman, $this->toolman);
            if ($sampai === 'dipinjam') {
                continue;
            }

            $this->flow->receive($pinjaman, $this->toolman, [$item->id]);
            $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port mati');
            app(FollowUps::class)->forward(FollowUp::where('borrowing_item_id', $item->id)->sole(), $this->toolman);
        }
    };

    /** Jumlah query untuk satu kali polling ($refresh) komponen. */
    $this->query = function ($komponen): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $komponen->call('$refresh');
        $jumlah = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $jumlah;
    };

    /** Komponen, pengguna, panel, dan tahap data yang membuat barisnya bertambah. */
    $this->layar = [
        'Pinjaman saya' => [PinjamanSaya::class, 'siswa', 'student', 'dipinjam'],
        'Katalog' => [Katalog::class, 'siswa', 'student', 'diajukan'],
        'Antrean persetujuan' => [AntreanPersetujuan::class, 'toolman', 'admin', 'diajukan'],
        'Antrean dipinjam' => [AntreanDipinjam::class, 'toolman', 'admin', 'dipinjam'],
        'Tindak lanjut' => [ListFollowUps::class, 'kaprog', 'admin', 'rusak'],
        'Ringkasan' => [RingkasanAset::class, 'kaprog', 'admin', 'dipinjam'],
    ];
    $this->buka = function (string $nama) {
        [$kelas, $peran, $panel] = $this->layar[$nama];
        Filament::setCurrentPanel($panel);
        $this->actingAs($this->{$peran});

        $komponen = Livewire::test($kelas);

        // Tabel antrean dimuat tertunda. Atribut polling baru ada setelah tabelnya dimuat, sama seperti di browser.
        return method_exists($komponen->instance(), 'loadTable') ? $komponen->call('loadTable') : $komponen;
    };
});

dataset('layar', ['Pinjaman saya', 'Katalog', 'Antrean persetujuan', 'Antrean dipinjam', 'Tindak lanjut', 'Ringkasan']);

it('memasang polling dengan interval dari config', function (string $nama) {
    ($this->buka)($nama)->assertSeeHtml('wire:poll.10s');

    config(['pikat.poll_detik' => 15]);
    ($this->buka)($nama)->assertSeeHtml('wire:poll.15s')->assertDontSeeHtml('wire:poll.10s');
})->with('layar');

it('tidak membiarkan interval di bawah 5 detik', function () {
    putenv('PIKAT_POLL_DETIK=1');
    $config = require config_path('pikat.php');
    putenv('PIKAT_POLL_DETIK');

    expect($config['poll_detik'])->toBe(5);
});

it('memuat penahan polling di browser pada kedua panel', function (string $peran, string $alamat) {
    $this->actingAs($this->{$peran})->get($alamat)->assertOk()->assertSee('js/pikat-polling.js', false);
})->with([
    'siswa' => ['siswa', '/siswa/pinjaman'],
    'toolman' => ['toolman', '/admin/meja'],
]);

it('menahan polling di browser selama modal terbuka atau kursor di kolom isian', function () {
    $skrip = file_get_contents(public_path('js/pikat-polling.js'));

    expect($skrip)->toContain("action.metadata?.type !== 'poll'")
        ->toContain("document.querySelector('.fi-modal-open')")
        ->toContain('action.cancel()');
});

it('menahan polling di server selama ada aksi terpasang', function () {
    expect(Polling::bila((object) ['mountedActions' => [['name' => 'tambahWaktu']]]))->toBeNull()
        ->and(Polling::bila((object) ['mountedActions' => []]))->toBe('10s')
        ->and(Polling::bila(new stdClass))->toBe('10s');
});

it('tidak menimpa isian jendela Ajukan tambah waktu bila polling tetap terkirim', function () {
    ($this->buat)(1, 'dipinjam');
    $pinjaman = Borrowing::sole();

    ($this->buka)('Pinjaman saya')
        ->mountAction(TestAction::make('tambahWaktu')->arguments(['pinjaman' => $pinjaman->id]))
        ->set('mountedActions.0.data.reason', 'Belum selesai praktik')
        ->call('$refresh')
        ->assertActionMounted(TestAction::make('tambahWaktu')->arguments(['pinjaman' => $pinjaman->id]))
        ->assertSet('mountedActions.0.data.reason', 'Belum selesai praktik');
});

it('tidak menutup jendela Ajukan atau mengosongkan keranjang Katalog saat polling', function () {
    $barang = CatalogItem::factory()->create(['name' => 'Switch Cisco']);
    Asset::factory()->for($barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    ($this->buka)('Katalog')->call('tambah', $barang->id)
        ->mountAction('ajukan')
        ->set('mountedActions.0.data.purpose', 'Praktik VLAN')
        ->call('$refresh')
        ->assertActionMounted('ajukan')
        ->assertSet('keranjang', [$barang->id => 1])
        ->assertSet('mountedActions.0.data.purpose', 'Praktik VLAN');
});

it('tetap polling antrean yang kosong, supaya pengajuan pertama muncul', function () {
    expect(Borrowing::count())->toBe(0);

    ($this->buka)('Antrean persetujuan')->assertSeeHtml('wire:poll.10s');
});

it('menampilkan status terbaru di Pinjaman saya setelah diubah dari luar', function () {
    ($this->buat)(1);
    $pinjaman = Borrowing::sole();
    $layar = ($this->buka)('Pinjaman saya')->assertSee('Tunggu persetujuan Toolman')->assertDontSee('Ambil barangnya di Toolman');

    $unit = Asset::sole();
    $this->flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $unit->id], now()->addDays(2));
    $layar->call('$refresh')->assertSee('Ambil barangnya di Toolman');

    $this->flow->checkout($pinjaman->fresh(), $this->toolman);
    $layar->call('$refresh')->assertSee('Kembalikan ')->assertDontSee('Ambil barangnya di Toolman');
});

it('menampilkan ketersediaan terbaru di Katalog setelah unit dipinjam', function () {
    $barang = CatalogItem::factory()->create(['name' => 'Switch Cisco']);
    Asset::factory()->for($barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);
    $layar = ($this->buka)('Katalog')->assertSeeText('Tersedia 1 dari 1 unit');

    $pinjaman = $this->flow->request(User::factory()->create(), 'Praktik', now()->addDays(2), [$barang->id => 1]);
    $this->flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => Asset::sole()->id], now()->addDays(2));

    $layar->call('$refresh')->assertSeeText('Tersedia 0 dari 1 unit');
});

it('menampilkan pengajuan baru di antrean Toolman tanpa memuat ulang', function () {
    $layar = ($this->buka)('Antrean persetujuan');
    ($this->buat)(1);

    $layar->call('$refresh')->assertCanSeeTableRecords(Borrowing::all());
});

it('tidak menambah query per polling saat baris bertambah', function (string $nama) {
    $tahap = $this->layar[$nama][3];
    ($this->buat)(2, $tahap);
    $layar = ($this->buka)($nama);
    $dua = ($this->query)($layar);

    ($this->buat)(4, $tahap);
    $enam = ($this->query)($layar);

    expect($enam)->toBe($dua, "{$nama}: {$dua} query untuk 2 baris, {$enam} untuk 6 baris");
})->with('layar');

it('tidak menambah query lonceng saat notifikasi bertambah', function () {
    ($this->buat)(1);
    $pinjaman = Borrowing::sole();
    $kirim = fn (int $n) => collect(range(1, $n))->each(fn () => $this->toolman->notify(new PengajuanBaru($pinjaman)));
    $kirim(2);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $lonceng = Livewire::test(LoncengPikat::class);
    $dua = ($this->query)($lonceng);

    $kirim(4);
    expect(($this->query)($lonceng))->toBe($dua);
});

it('mengaktifkan lonceng notifikasi di kedua panel', function (string $panel) {
    expect(Filament::getPanel($panel)->hasDatabaseNotifications())->toBeTrue()
        ->and(Filament::getPanel($panel)->getDatabaseNotificationsPollingInterval())->toBe('30s');
})->with(['admin', 'student']);

it('tidak membatasi laju rute Livewire per IP', function () {
    $rute = collect(Route::getRoutes()->getRoutes())
        ->first(fn ($rute) => str_ends_with($rute->uri(), 'livewire/update') || str_contains($rute->uri(), '/update') && str_contains($rute->getName() ?? '', 'livewire'));

    expect($rute)->not->toBeNull()
        ->and(collect($rute->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'throttle')))->toBeEmpty();
});
