<?php

use App\Enums\ConditionStatus;
use App\Enums\RoleName;
use App\Filament\Support\LoncengPikat;
use App\Livewire\SaklarSuara;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\BarangTerlambat;
use App\Notifications\KelengkapanBelumKembali;
use App\Notifications\KelengkapanSelesai;
use App\Notifications\KerusakanDiteruskan;
use App\Notifications\MasukanBaru;
use App\Notifications\PemberitahuanPikat;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PengajuanDitolak;
use App\Notifications\PermintaanDiserahkan;
use App\Notifications\PesanBaru;
use App\Notifications\SanksiDicabut;
use App\Notifications\SanksiDijatuhkan;
use App\Notifications\TambahWaktuDiminta;
use App\Notifications\TambahWaktuDisetujui;
use App\Notifications\TambahWaktuDitolak;
use App\Notifications\WaktuKembaliLewat;
use App\Services\BorrowingWorkflow;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications as LoncengPanel;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->siswa = User::factory()->create();
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->admin = User::factory()->role(RoleName::Admin)->create();
});

it('memberi setiap kelas notifikasi jenis suara yang benar', function (string $kelas, string $suara) {
    $notifikasi = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();

    expect($notifikasi)->toBeInstanceOf(PemberitahuanPikat::class)
        ->and($notifikasi->suara())->toBe($suara);
})->with([
    'pengajuan baru' => [PengajuanBaru::class, 'penting'],
    'tambah waktu diminta' => [TambahWaktuDiminta::class, 'penting'],
    'kerusakan diteruskan' => [KerusakanDiteruskan::class, 'penting'],
    'barang terlambat' => [BarangTerlambat::class, 'lembut'],
    'pengajuan disetujui' => [PengajuanDisetujui::class, 'lembut'],
    'pengajuan ditolak' => [PengajuanDitolak::class, 'lembut'],
    'permintaan diserahkan' => [PermintaanDiserahkan::class, 'lembut'],
    'tambah waktu disetujui' => [TambahWaktuDisetujui::class, 'lembut'],
    'tambah waktu ditolak' => [TambahWaktuDitolak::class, 'lembut'],
    'sanksi dijatuhkan' => [SanksiDijatuhkan::class, 'lembut'],
    'sanksi dicabut' => [SanksiDicabut::class, 'lembut'],
    'kelengkapan belum kembali' => [KelengkapanBelumKembali::class, 'lembut'],
    'kelengkapan selesai' => [KelengkapanSelesai::class, 'lembut'],
    'pesan baru' => [PesanBaru::class, 'lembut'],
    'masukan baru' => [MasukanBaru::class, 'lembut'],
    'waktu kembali lewat' => [WaktuKembaliLewat::class, 'lembut'],
]);

it('mencakup semua kelas notifikasi di daftar suara', function () {
    expect(glob(app_path('Notifications/*.php')))->toHaveCount(17);
});

it('menyimpan kunci suara di data notifikasi database', function () {
    $flow = app(BorrowingWorkflow::class);
    $barang = CatalogItem::factory()->create(['name' => 'Switch Cisco']);
    $unit = Asset::factory()->for($barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);

    $pinjaman = $flow->request($this->siswa, 'Praktik', now()->addDays(2), [$barang->id => 1]);
    $flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $unit->id], now()->addDays(2));

    $data = fn (User $user, string $jenis) => DatabaseNotification::query()->whereMorphedTo('notifiable', $user)->where('type', $jenis)->sole()->data;

    expect($data($this->toolman, PengajuanBaru::class)['suara'])->toBe('penting')
        ->and($data($this->siswa, PengajuanDisetujui::class)['suara'])->toBe('lembut');
});

it('menyalakan suara untuk Toolman, Kaprog, dan Admin, dan mematikannya untuk siswa', function () {
    expect($this->toolman->suaraNotifikasiAktif())->toBeTrue()
        ->and($this->kaprog->suaraNotifikasiAktif())->toBeTrue()
        ->and($this->admin->suaraNotifikasiAktif())->toBeTrue()
        ->and($this->siswa->suaraNotifikasiAktif())->toBeFalse()
        ->and($this->siswa->notification_sound)->toBeNull();
});

it('mendahulukan pilihan pengguna di atas bawaan peran', function () {
    $this->siswa->forceFill(['notification_sound' => true])->save();
    $this->toolman->forceFill(['notification_sound' => false])->save();

    expect($this->siswa->fresh()->suaraNotifikasiAktif())->toBeTrue()
        ->and($this->toolman->fresh()->suaraNotifikasiAktif())->toBeFalse();
});

it('menyimpan saklar Suara notifikasi dan membacanya kembali', function (string $peran, bool $awal) {
    $pengguna = $this->{$peran};
    $this->actingAs($pengguna);

    Livewire::test(SaklarSuara::class)->assertSet('aktif', $awal)
        ->call('ubah')
        ->assertSet('aktif', ! $awal)
        ->assertDispatched('pikat-suara-diubah', aktif: ! $awal);

    expect($pengguna->fresh()->notification_sound)->toBe(! $awal);
    Livewire::test(SaklarSuara::class)->assertSet('aktif', ! $awal)->call('ubah')->assertSet('aktif', $awal);
    expect($pengguna->fresh()->notification_sound)->toBe($awal);
})->with([
    'siswa' => ['siswa', false],
    'toolman' => ['toolman', true],
    'kaprog' => ['kaprog', true],
    'admin' => ['admin', true],
]);

it('menolak saklar tanpa login', function () {
    Livewire::test(SaklarSuara::class)->assertForbidden();
});

it('memasang saklar, tombol Coba suara, dan skrip suara di kedua panel', function (string $peran, string $alamat, string $aktif, string $coba) {
    $pengguna = $this->{$peran};

    $this->actingAs($pengguna)->get($alamat)->assertOk()
        ->assertSee('Suara notifikasi')
        ->assertSee('Coba suara')
        ->assertSee('name="pikat-suara"', false)
        ->assertSee('data-aktif="'.$aktif.'"', false)
        ->assertSee('data-pengguna="'.$pengguna->id.'"', false)
        ->assertSee('data-coba="'.$coba.'"', false)
        ->assertSee('/build/assets/pikat-suara-', false);
})->with([
    'siswa' => ['siswa', '/siswa/pinjaman', '0', 'lembut'],
    'toolman' => ['toolman', '/admin/meja', '1', 'penting'],
    'kaprog' => ['kaprog', '/admin/ringkasan', '1', 'penting'],
]);

it('tidak memuat suara di halaman login', function () {
    $this->get('/admin/login')->assertOk()->assertDontSee('name="pikat-suara"', false)->assertDontSee('pikat-suara-', false);
});

it('memakai lonceng PIKAT di kedua panel', function (string $panel) {
    expect(Filament::getPanel($panel)->getDatabaseNotificationsLivewireComponent())->toBe(LoncengPikat::class)
        ->and(is_subclass_of(LoncengPikat::class, LoncengPanel::class))->toBeTrue();
})->with(['admin', 'student']);

it('menampilkan tombol lonceng, jumlah belum dibaca, dan polling yang tetap jalan di tab latar', function (string $peran, string $panel) {
    $pengguna = $this->{$peran};
    $pengguna->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'tes', 'data' => ['title' => 'Tes', 'format' => 'filament']]);
    config(['pikat.poll_lonceng_detik' => 20]);

    Filament::setCurrentPanel($panel);
    $this->actingAs($pengguna);

    Livewire::test(LoncengPikat::class)
        ->assertSeeHtml('fi-topbar-database-notifications-btn')
        ->assertSeeHtml('wire:poll.20s.keep-alive')
        ->assertSeeText('1');
})->with([
    'siswa' => ['siswa', 'student'],
    'toolman' => ['toolman', 'admin'],
]);

it('mengirim jumlah belum dibaca dan jenis suara setiap kali lonceng dirender', function () {
    $flow = app(BorrowingWorkflow::class);
    $barang = CatalogItem::factory()->create(['name' => 'Switch Cisco']);
    Asset::factory()->for($barang, 'catalogItem')->create(['condition_status' => ConditionStatus::Good]);
    $pinjaman = $flow->request($this->siswa, 'Praktik', now()->addDays(2), [$barang->id => 1]);
    $this->toolman->notify(new BarangTerlambat($pinjaman->load('items.catalogItem', 'user')));
    $this->toolman->unreadNotifications()->where('type', BarangTerlambat::class)->update(['created_at' => now()->subMinute()]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $lonceng = Livewire::test(LoncengPikat::class)->assertDispatched('pikat-lonceng', function (string $nama, array $isi) {
        return $isi['belum'] === 2
            && $isi['komponen'] !== ''
            && array_column($isi['terbaru'], 'suara') === ['penting', 'lembut']
            && is_int($isi['terbaru'][0]['waktu']);
    });

    $this->toolman->unreadNotifications()->update(['read_at' => now()]);
    $lonceng->call('$refresh')->assertDispatched('pikat-lonceng', fn (string $nama, array $isi) => $isi['belum'] === 0 && $isi['terbaru'] === []);
});

it('tidak melonggarkan CSP: media dari situs sendiri tetap boleh', function () {
    $csp = $this->get('/admin/login')->headers->get('Content-Security-Policy');

    expect($csp)->toBe("frame-ancestors 'none'")->not->toContain('default-src')->not->toContain('media-src');
});

it('membundel kedua berkas suara lewat Vite', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $skrip = $manifest['resources/js/pikat-suara.js'];

    expect($skrip['assets'] ?? [])->toHaveCount(2)
        ->and(collect($skrip['assets'])->every(fn (string $berkas) => str_ends_with($berkas, '.mp3') && is_file(public_path("build/{$berkas}"))))->toBeTrue();
});
