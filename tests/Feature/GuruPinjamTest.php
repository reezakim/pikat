<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Pages\Ringkasan;
use App\Filament\Admin\Resources\BorrowingResource;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\Role;
use App\Models\User;
use App\Notifications\BarangTerlambat;
use App\Notifications\KelengkapanBelumKembali;
use App\Notifications\KerusakanDiteruskan;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PesanBaru;
use App\Notifications\TambahWaktuDisetujui;
use App\Notifications\WaktuKembaliLewat;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\CatalogStatus;
use App\Services\DueExtensionService;
use App\Services\FollowUps;
use App\Services\LoanGroups;
use App\Services\SanctionService;
use App\Support\Keranjang;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** P47: Guru dan Kaprog meminjam lewat alur yang sama dengan siswa, tanpa batas per kelompok dan tanpa penahanan. */
beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->siswa = User::factory()->create(['name' => 'Budi', 'class_name' => 'XI TKJ 1']);
    $this->guru = User::factory()->role(RoleName::Teacher)->create(['name' => 'Bu Guru']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Pak Kaprog']);

    /** Jenis dengan sejumlah unit. $tanda mengisi kolom yang tidak fillable. */
    $this->jenis = function (string $nama, int $unit = 1, array $data = [], array $tanda = []): CatalogItem {
        $jenis = CatalogItem::factory()->create(['name' => $nama, ...$data]);
        ($this->tambahUnit)($jenis, $unit, $tanda);

        return $jenis;
    };
    $this->tambahUnit = fn (CatalogItem $jenis, int $unit, array $tanda = []) => Asset::factory()->count($unit)->for($jenis, 'catalogItem')->create()
        ->each(fn (Asset $aset) => $aset->forceFill($tanda)->save());
    $this->ajukan = fn (User $siapa, CatalogItem $jenis, int $jumlah = 1, $kembali = null): Borrowing => $this->flow
        ->request($siapa, 'Mengajar', $kembali ?? now()->addDay(), [$jenis->id => $jumlah]);
    $this->setujui = fn (Borrowing $pinjaman, iterable $unit, $kembali = null): Borrowing => $this->flow->approve(
        $pinjaman, $this->toolman, $pinjaman->items()->orderBy('id')->pluck('id')->combine(collect($unit)->pluck('id'))->all(), $kembali ?? now()->addDay(),
    );
    $this->pinjamkan = fn (User $siapa, CatalogItem $jenis, $kembali = null): Borrowing => $this->flow->checkout(
        ($this->setujui)(($this->ajukan)($siapa, $jenis, 1, $kembali), $jenis->assets()->allocatable()->take(1)->get(), $kembali), $this->toolman,
    );
    $this->layar = function (User $siapa, string $halaman = Katalog::class, string $panel = 'student') {
        Filament::setCurrentPanel($panel);
        $this->flushSession();
        $this->actingAs($siapa);

        return Livewire::test($halaman);
    };
    /** [nama kartu => "tersedia/total"] */
    $this->kartu = fn (User $siapa): array => app(LoanGroups::class)->cards($siapa)
        ->mapWithKeys(fn ($kartu): array => [$kartu->nama => "{$kartu->tersedia()}/{$kartu->total()}"])->all();
    $this->kabar = fn (User $siapa, string $jenis) => DatabaseNotification::query()->whereMorphedTo('notifiable', $siapa)->where('type', $jenis)->get();
});

dataset('peminjam tanpa batas', [
    'Guru' => fn (): User => $this->guru,
    'Kaprog' => fn (): User => $this->kaprog,
]);

/* Peran */

it('menetapkan siapa peminjam dan siapa petugas', function () {
    $ruang = DB::table('demo_rooms')->insertGetId(['kode' => 'TES', 'last_active_at' => now(), 'created_at' => now()]);
    $kaprogDemo = User::factory()->role(RoleName::Kaprog)->create();
    $kaprogDemo->forceFill(['demo_room_id' => $ruang])->save();

    expect([$this->siswa, $this->guru, $this->kaprog, $this->toolman, $this->admin, $kaprogDemo])->sequence(
        fn ($u) => $u->isBorrower()->toBeTrue()->pinjamSepertiGuru()->toBeFalse()->isStaff()->toBeFalse()->terkenaPenahanan()->toBeTrue(),
        fn ($u) => $u->isBorrower()->toBeTrue()->pinjamSepertiGuru()->toBeTrue()->isStaff()->toBeFalse()->isOperator()->toBeFalse()->terkenaPenahanan()->toBeFalse(),
        fn ($u) => $u->isBorrower()->toBeTrue()->pinjamSepertiGuru()->toBeTrue()->isStaff()->toBeTrue()->isOperator()->toBeFalse()->terkenaPenahanan()->toBeFalse(),
        fn ($u) => $u->isBorrower()->toBeFalse()->isStaff()->toBeTrue(),
        fn ($u) => $u->isBorrower()->toBeFalse()->isStaff()->toBeTrue(),
        fn ($u) => $u->isBorrower()->toBeFalse()->pinjamSepertiGuru()->toBeFalse()->isStaff()->toBeTrue(),
    );
    expect(RoleName::displayOrder())->toBe([RoleName::Student, RoleName::Teacher, RoleName::Toolman, RoleName::Kaprog, RoleName::Admin])
        ->and($this->guru->keteranganPeminjam())->toBe('Guru')
        ->and($this->kaprog->keteranganPeminjam())->toBe('Kaprog')
        ->and($this->siswa->keteranganPeminjam())->toBe('XI TKJ 1')
        ->and(User::factory()->create()->keteranganPeminjam())->toBe('Kelas belum diisi')
        ->and($this->guru->suaraNotifikasiAktif())->toBeTrue()
        ->and($this->siswa->suaraNotifikasiAktif())->toBeFalse();
});

it('menambah peran teacher di database berjalan, melewati yang kosong, dan menolak dibatalkan selama ada Guru', function () {
    $migrasi = require database_path('migrations/2026_12_27_000001_add_teacher_role.php');
    expect(fn () => $migrasi->down())->toThrow(RuntimeException::class, 'Guru');

    $this->guru->forceDelete();
    $migrasi->down();
    expect(Role::where('name', 'teacher')->count())->toBe(0)->and(Role::count())->toBe(4);
    $migrasi->up();
    $migrasi->up();
    expect(Role::where('name', 'teacher')->count())->toBe(1);

    $this->artisan('pikat:setup')->assertSuccessful();
    expect(Role::count())->toBe(5);

    User::query()->delete();
    Role::query()->delete();
    $migrasi->up();
    expect(Role::count())->toBe(0);
});

/* Panel dan izin */

it('memberi Guru satu panel dan Kaprog dua panel yang saling menunjuk', function () {
    $this->actingAs($this->guru)->get('/admin')->assertRedirect('/siswa');
    $this->get('/admin/aset')->assertRedirect('/siswa');
    $this->get('/siswa/katalog')->assertOk()->assertDontSee('Kembali ke Ringkasan');

    expect($this->kaprog->panelSendiri()->getId())->toBe('admin')->and($this->guru->panelSendiri()->getId())->toBe('student');
});

it('menampilkan tautan antar panel hanya kepada Kaprog', function () {
    // Menu disimpan per permintaan, jadi dikosongkan di antara dua permintaan dalam satu tes.
    $buka = function (User $siapa, string $url) {
        app()->forgetScopedInstances();
        $this->flushSession();

        return $this->actingAs($siapa)->get($url)->assertOk();
    };

    $buka($this->kaprog, '/siswa/katalog')->assertSee('Kembali ke Ringkasan');
    $buka($this->kaprog, Ringkasan::getUrl(panel: 'admin'))->assertSee('Pinjam barang');
    $buka($this->toolman, '/admin/meja')->assertDontSee('Pinjam barang');
});

it('membatasi Guru dan Kaprog pada pinjamannya sendiri, tanpa menu Pengajuan', function (User $siapa) {
    $laptop = ($this->jenis)('Laptop', 2);
    $milikku = ($this->ajukan)($siapa, $laptop);
    $orang = ($this->ajukan)($this->siswa, $laptop);

    expect($siapa->can('view', $milikku))->toBeTrue()
        ->and($siapa->can('view', $orang))->toBeFalse()
        ->and($siapa->can('viewAny', Borrowing::class))->toBeFalse()
        ->and(fn () => $this->flow->approve($milikku, $siapa, [], now()->addDay()))->toThrow(AuthorizationException::class);

    ($this->layar)($siapa, PinjamanSaya::class)->assertSee($milikku->transaction_number)->assertDontSee($orang->transaction_number);

    Filament::setCurrentPanel('admin');
    expect(BorrowingResource::canAccess())->toBeFalse();
    $this->get('/admin/pengajuan')->assertStatus($siapa->isTeacher() ? 302 : 403);
    $this->get("/admin/pengajuan/{$milikku->id}")->assertStatus($siapa->isTeacher() ? 302 : 403);
})->with('peminjam tanpa batas');

/* Barang yang terlihat dan bisa dipinjam */

it('tidak membocorkan unit khusus guru ke siswa, juga bila jenisnya terbuka', function () {
    $campur = ($this->jenis)('Proyektor', 2);
    ($this->tambahUnit)($campur, 3, ['khusus_guru' => true]);
    ($this->jenis)('Kamera', 2, [], ['khusus_guru' => true]);
    ($this->jenis)('Printer', 1, ['is_borrowable' => false]);

    // "Kamera" terbuka untuk siswa, tetapi semua unitnya khusus guru.
    expect(($this->kartu)($this->siswa))->toBe(['Proyektor' => '2/2'])
        ->and(($this->kartu)($this->guru))->toBe(['Kamera' => '2/2', 'Printer' => '1/1', 'Proyektor' => '5/5'])
        ->and(($this->kartu)($this->kaprog))->toBe(($this->kartu)($this->guru));

    $nomor = Asset::where('khusus_guru', true)->pluck('inventory_number');
    $katalog = ($this->layar)($this->siswa)->assertSee('Tersedia 2 dari 2 unit')->assertDontSee('Printer');
    $nomor->each(fn (string $satu) => $katalog->assertDontSee($satu));
    $katalog->set('cari', 'Printer')->assertSee('Barang tidak ditemukan');
    ($this->layar)($this->guru)->set('cari', 'Printer')->assertSee('Tersedia 1 dari 1 unit');
});

it('menyembunyikan kategori yang hanya berisi barang guru dari saringan siswa', function () {
    $tertutup = ($this->jenis)('Printer', 1, ['is_borrowable' => false]);
    ($this->jenis)('Laptop');

    ($this->layar)($this->siswa)->assertDontSee($tertutup->category->name);
    ($this->layar)($this->guru)->assertSee($tertutup->category->name);
});

it('menolak barang guru yang diajukan siswa lewat id langsung', function () {
    $tertutup = ($this->jenis)('Printer', 1, ['is_borrowable' => false], ['khusus_guru' => true]);
    $terbuka = ($this->jenis)('Kamera', 1, [], ['khusus_guru' => true]);

    foreach ([$tertutup, $terbuka] as $jenis) {
        expect(fn () => ($this->ajukan)($this->siswa, $jenis))->toThrow(WorkflowException::class);
        ($this->layar)($this->siswa)->call('tambah', $jenis->id)->assertSet('keranjang', []);
    }
    expect(Borrowing::count())->toBe(0);
});

it('hanya memberi unit biasa untuk pengajuan siswa, dan keduanya untuk guru', function () {
    $jenis = ($this->jenis)('Proyektor', 1);
    ($this->tambahUnit)($jenis, 1, ['khusus_guru' => true]);
    [$biasa, $khusus] = [$jenis->assets()->where('khusus_guru', false)->sole(), $jenis->assets()->where('khusus_guru', true)->sole()];

    $siswa = ($this->ajukan)($this->siswa, $jenis);
    $guru = ($this->ajukan)($this->guru, $jenis, 2);

    ($this->layar)($this->toolman, AntreanPersetujuan::class, 'admin')->mountAction(TestAction::make('tinjau')->table($siswa))
        ->assertMountedActionModalSee($biasa->inventory_number)->assertMountedActionModalDontSee($khusus->inventory_number);
    ($this->layar)($this->toolman, AntreanPersetujuan::class, 'admin')->mountAction(TestAction::make('tinjau')->table($guru))
        ->assertMountedActionModalSee([$biasa->inventory_number, $khusus->inventory_number]);

    expect(fn () => ($this->setujui)($siswa, [$khusus]))->toThrow(WorkflowException::class, 'khusus Guru dan Kaprog')
        ->and($siswa->fresh()->status)->toBe(BorrowingStatus::PendingApproval)
        ->and($khusus->fresh()->hasActiveAllocation())->toBeFalse();

    ($this->setujui)($guru, [$biasa, $khusus]);
    expect($guru->fresh()->status)->toBe(BorrowingStatus::Approved);
});

it('tidak mengganggu pinjaman siswa yang berjalan saat unitnya ditandai khusus guru', function () {
    $jenis = ($this->jenis)('Proyektor');
    $pinjaman = ($this->setujui)(($this->ajukan)($this->siswa, $jenis), $jenis->assets);
    $jenis->assets()->update(['khusus_guru' => true]);

    $this->flow->checkout($pinjaman, $this->toolman);
    $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    $this->flow->inspect($pinjaman->items()->sole(), $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed);
});

it('tidak meminjamkan unit yang terpasang tetap, perlu verifikasi, rusak, atau arsip kepada siapa pun', function () {
    $jenis = ($this->jenis)('Router', 1);
    $unit = $jenis->assets()->sole();

    foreach ([
        ['operational_status' => OperationalStatus::PermanentPlacement], ['needs_verification' => true],
        ['condition_status' => ConditionStatus::Damaged, 'operational_status' => OperationalStatus::Unusable], ['is_active' => false],
    ] as $keadaan) {
        $unit->forceFill(['operational_status' => OperationalStatus::Ready, 'needs_verification' => false, 'condition_status' => ConditionStatus::Good, 'is_active' => true])->save();
        $pengajuan = collect([$this->siswa, $this->guru, $this->kaprog])->map(fn (User $siapa) => ($this->ajukan)($siapa, $jenis));
        $unit->forceFill([...$keadaan, 'khusus_guru' => false])->save();

        foreach ([$this->siswa, $this->guru, $this->kaprog] as $siapa) {
            expect(fn () => ($this->ajukan)($siapa, $jenis))->toThrow(WorkflowException::class);
        }
        $pengajuan->each(fn (Borrowing $satu) => expect(fn () => ($this->setujui)($satu, [$unit]))->toThrow(WorkflowException::class));

        expect(($this->kartu)($this->guru))->toBe([]);
        $pengajuan->each(fn (Borrowing $satu) => $this->flow->reject($satu, $this->toolman, 'Tes'));
    }
});

it('menampilkan jenis yang belum punya unit hanya kepada siswa', function () {
    ($this->jenis)('Router', 0);

    expect(($this->kartu)($this->siswa))->toBe(['Router' => '0/0'])
        ->and(($this->kartu)($this->guru))->toBe([])->and(($this->kartu)($this->kaprog))->toBe([]);
});

it('menampilkan peminjam unit khusus guru hanya kepada Guru dan Kaprog, tanpa nama pengguna', function () {
    $jenis = ($this->jenis)('Proyektor', 1);
    ($this->tambahUnit)($jenis, 1, ['khusus_guru' => true]);
    ($this->flow->checkout(($this->setujui)(($this->ajukan)($this->guru, $jenis), [$jenis->assets()->where('khusus_guru', true)->sole()]), $this->toolman));

    $baris = fn (User $siapa): array => array_merge(...array_values(app(CatalogStatus::class)->borrowers(app(LoanGroups::class)->cards($siapa), $siapa)), ...[[]]);
    expect($baris($this->siswa))->toBe([])
        ->and($baris($this->kaprog))->toHaveCount(1)
        ->and($baris($this->kaprog)[0])->toStartWith('Bu Guru, Guru, ')->not->toContain($this->guru->username);
    ($this->layar)($this->siswa)->assertDontSee('Sedang dipinjam')->assertSee('Tersedia 1 dari 1 unit')->assertDontSee('Bu Guru');
});

it('tidak menambah kueri katalog mengikuti jumlah aset', function (User $siapa) {
    $jenis = collect(range(1, 5))->map(fn (int $i) => ($this->jenis)("Barang {$i}", 2));
    $hitung = function () use ($siapa): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->layar)($siapa);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $hitung();
    $awal = $hitung();
    $jenis->each(fn (CatalogItem $satu) => ($this->tambahUnit)($satu, 20, ['khusus_guru' => true]));
    expect($hitung())->toBe($awal);
})->with(['Guru' => fn (): User => $this->guru, 'siswa' => fn (): User => $this->siswa]);

/* Batas jumlah */

it('membatasi siswa 5 unit per kelompok, sedangkan Guru hanya oleh 20 unit sekali ajukan', function (User $siapa) {
    $mouse = ($this->jenis)('Mouse', 22);

    expect(fn () => ($this->ajukan)($this->siswa, $mouse, 6))->toThrow(WorkflowException::class, 'per siswa')
        ->and(fn () => ($this->ajukan)($siapa, $mouse, Keranjang::MAKS_BARANG + 1))->toThrow(WorkflowException::class);
    ($this->ajukan)($this->siswa, $mouse, 5);
    expect(($this->ajukan)($siapa, $mouse, 20)->items()->count())->toBe(20);

    // "Maksimal unit per siswa" juga tidak berlaku.
    $mouse->update(['max_per_request' => 1]);
    expect(app(LoanGroups::class)->cards($siapa)->sole()->batas)->toBeNull()
        ->and(app(LoanGroups::class)->cards($this->siswa)->sole()->batas)->toBe(1);
    ($this->layar)($siapa)->assertDontSee('per siswa')->assertDontSee('sudah penuh')
        ->call('tambah', $mouse->id)->call('tambah', $mouse->id)->call('tambah', $mouse->id)->assertSet('keranjang', [$mouse->id => 3]);
    ($this->layar)($this->siswa)->assertSee('Maksimal 1 unit per siswa.');
})->with('peminjam tanpa batas');

/* Alur penuh */

it('menjalankan alur penuh sampai selesai', function (User $siapa) {
    $jenis = ($this->jenis)('Proyektor', 1, ['is_borrowable' => false], ['khusus_guru' => true]);
    $unit = $jenis->assets()->sole();

    $pinjaman = ($this->ajukan)($siapa, $jenis);
    expect(($this->kabar)($this->toolman, PengajuanBaru::class)->sole()->data['body'])->toContain("{$siapa->name} ({$siapa->keteranganPeminjam()})");
    ($this->setujui)($pinjaman, [$unit]);
    expect(($this->kabar)($siapa, PengajuanDisetujui::class))->toHaveCount(1);

    ($this->layar)($this->toolman, AntreanSiapDiambil::class, 'admin')->assertSee($siapa->keteranganPeminjam())
        ->mountAction(TestAction::make('serahkan')->table($pinjaman))
        ->assertMountedActionModalSee('Kelengkapan jenis ini belum diisi')
        ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Barang diserahkan');

    $tambah = app(DueExtensionService::class);
    $permintaan = $tambah->request($pinjaman->fresh(), $siapa, now()->addDays(3), 'Dipakai lagi');
    $tambah->approve($permintaan, $this->toolman, now()->addDays(3));
    expect(($this->kabar)($siapa, TambahWaktuDisetujui::class))->toHaveCount(1);

    $item = $pinjaman->items()->sole();
    $this->flow->receive($pinjaman, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);
    expect($pinjaman->fresh()->status)->toBe(BorrowingStatus::Completed)
        ->and($unit->fresh()->operational_status)->toBe(OperationalStatus::Ready)
        ->and($unit->fresh()->khusus_guru)->toBeTrue();
})->with('peminjam tanpa batas');

/* Terlambat dan kelengkapan */

it('tidak menahan atau memberi sanksi kepada Guru dan Kaprog yang terlambat', function (User $siapa) {
    $jenis = ($this->jenis)('Laptop', 4);
    $terlambat = ($this->pinjamkan)($siapa, $jenis, now()->addHour());
    $siswa = ($this->pinjamkan)($this->siswa, $jenis, now()->addHour());
    $this->travel(3)->hours();

    $sanksi = app(SanctionService::class);
    expect($sanksi->state($siapa))->toBeNull()->and($sanksi->attempt($siapa))->toBeNull()
        ->and(($this->ajukan)($siapa, $jenis))->toBeInstanceOf(Borrowing::class)
        ->and(fn () => ($this->ajukan)($this->siswa, $jenis))->toThrow(WorkflowException::class);

    foreach ([$terlambat, $siswa] as $pinjaman) {
        $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all());
    }
    expect(BorrowingSanction::pluck('user_id')->all())->toBe([$this->siswa->id])
        ->and($sanksi->attempt($siapa))->toBeNull()
        ->and($sanksi->attempt($this->siswa))->not->toBeNull();
})->with('peminjam tanpa batas');

it('tidak menahan Guru dan Kaprog yang kelengkapannya kurang, dan tidak menulisnya di notifikasi', function (User $siapa) {
    config(['pikat.tahan_kelengkapan' => true]);
    $jenis = ($this->jenis)('Laptop', 4, ['kelengkapan' => [['nama' => 'Charger', 'jumlah' => 1]]]);

    foreach ([$siapa, $this->siswa] as $orang) {
        $pinjaman = ($this->setujui)(($this->ajukan)($orang, $jenis), $jenis->assets()->allocatable()->take(1)->get());
        $item = $pinjaman->items()->sole();
        $this->flow->checkout($pinjaman, $this->toolman, null, [$item->id => [['nama' => 'Charger', 'jumlah' => 1]]]);
        $this->flow->receive($pinjaman, $this->toolman, [$item->id], [$item->components()->sole()->id => ['status' => 'pending_verification', 'kembali' => 0]]);
    }

    expect(($this->ajukan)($siapa, $jenis))->toBeInstanceOf(Borrowing::class)
        ->and(fn () => ($this->ajukan)($this->siswa, $jenis))->toThrow(WorkflowException::class)
        ->and(($this->kabar)($siapa, KelengkapanBelumKembali::class)->sole()->data['body'])->toContain('Charger')->not->toContain('elum bisa')
        ->and(($this->kabar)($this->siswa, KelengkapanBelumKembali::class)->sole()->data['body'])->toContain('elum bisa');
})->with('peminjam tanpa batas');

it('memberi tahu Toolman dan peminjamnya sekali per waktu kembali', function (User $siapa) {
    $pinjaman = ($this->pinjamkan)($siapa, ($this->jenis)('Laptop'), now()->addHour());
    $jumlah = fn (): array => [($this->kabar)($this->toolman, BarangTerlambat::class)->count(), ($this->kabar)($siapa, WaktuKembaliLewat::class)->count()];

    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    expect($jumlah())->toBe([0, 0]);
    $permintaan = app(DueExtensionService::class)->request($pinjaman->fresh(), $siapa, now()->addHours(3), 'Belum selesai');

    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    expect($jumlah())->toBe([1, 1])->and(DatabaseNotification::where('type', WaktuKembaliLewat::class)->count())->toBe(1);

    $isi = ($this->kabar)($siapa, WaktuKembaliLewat::class)->sole()->data;
    expect($isi['title'])->toBe('Waktu kembali sudah lewat')
        ->and($isi['body'])->toContain('Laptop')->toContain('Waktu kembali: ')
        ->and(str_contains($isi['body'], 'sanksi'))->toBe($siapa->isStudent())
        ->and($isi['actions'][0]['url'])->toBe(PinjamanSaya::getUrl(panel: 'student')."#pinjaman-{$pinjaman->id}");

    // Tambah waktu yang diminta sebelum lewat, lalu disetujui setelahnya, punya waktu kembali baru.
    $tambah = app(DueExtensionService::class);
    $tambah->approve($permintaan, $this->toolman, now()->addHour());
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    expect($jumlah())->toBe([1, 1]);

    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();
    expect($jumlah())->toBe([2, 2]);
})->with(['Guru' => fn (): User => $this->guru, 'Kaprog' => fn (): User => $this->kaprog]);

it('memberi tahu siswa yang terlambat beserta akibatnya', function () {
    ($this->pinjamkan)($this->siswa, ($this->jenis)('Laptop'), now()->addHour());
    $this->travel(2)->hours();
    $this->artisan('pikat:periksa-terlambat')->assertSuccessful();

    expect(($this->kabar)($this->siswa, WaktuKembaliLewat::class)->sole()->data['body'])->toContain('Laptop belum kembali.')->toContain('sanksi '.SanctionService::HOURS.' jam')
        ->and(($this->kabar)($this->toolman, BarangTerlambat::class))->toHaveCount(1);
});

/* Kasus kerusakan milik Kaprog sendiri */

it('tidak membiarkan Kaprog menangani kasusnya sendiri', function () {
    $lain = User::factory()->role(RoleName::Kaprog)->create();
    $rusak = function (User $siapa): object {
        $pinjaman = ($this->pinjamkan)($siapa, ($this->jenis)("Laptop {$siapa->name}"));
        $item = $pinjaman->items()->sole();
        $this->flow->receive($pinjaman, $this->toolman, [$item->id]);
        $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Layar retak');

        return app(FollowUps::class)->forward($item->followUp()->sole(), $this->toolman, 'Catatan rahasia', DamageCause::cases()[0], 'Keterangan rahasia');
    };
    $kasus = $rusak($this->kaprog);
    $layanan = app(FollowUps::class);

    expect(($this->kabar)($this->kaprog, KerusakanDiteruskan::class))->toHaveCount(0)
        ->and(($this->kabar)($lain, KerusakanDiteruskan::class))->toHaveCount(1)
        ->and(($this->kabar)($this->admin, KerusakanDiteruskan::class)->sole()->data['body'])->toContain('Admin atau Kaprog lain')
        ->and($this->kaprog->can('handle', $kasus))->toBeFalse()
        ->and($lain->can('handle', $kasus))->toBeTrue()
        ->and($this->admin->can('handle', $kasus))->toBeTrue()
        ->and(fn () => $layanan->sendMessage($kasus, $this->kaprog, 'Halo'))->toThrow(AuthorizationException::class)
        ->and(fn () => $layanan->writeOff($kasus, $this->kaprog, 'Tutup'))->toThrow(AuthorizationException::class);

    $url = FollowUpResource::getUrl('lihat', ['record' => $kasus], panel: 'admin');
    $dugaan = $kasus->suspected_cause->getLabel();
    $this->actingAs($this->kaprog)->get($url)->assertOk()->assertSee('Layar retak')
        ->assertDontSee('Catatan rahasia')->assertDontSee('Keterangan rahasia')->assertDontSee('Dugaan penyebab')->assertDontSee('Tutup tanpa perbaikan');
    $this->flushSession();
    $this->actingAs($lain)->get($url)->assertOk()->assertSee('Catatan rahasia')->assertSee('Keterangan rahasia')->assertSee($dugaan)->assertSee('Tutup tanpa perbaikan');

    $layanan->sendMessage($kasus, $lain, 'Tolong temui saya');
    expect(($this->kabar)($this->kaprog, PesanBaru::class))->toHaveCount(1);

    // Kasus orang lain tetap ditangani seperti biasa, dan Admin tidak ikut diberi tahu.
    $kasusGuru = $rusak($this->guru);
    expect($this->kaprog->can('handle', $kasusGuru))->toBeTrue()
        ->and(($this->kabar)($this->kaprog, KerusakanDiteruskan::class))->toHaveCount(1)
        ->and(($this->kabar)($this->admin, KerusakanDiteruskan::class))->toHaveCount(1);
});

/* Akun */

it('membuat dan mengubah akun Guru tanpa NIS dan kelas, juga bila dikirim paksa', function () {
    $akun = app(AccountManager::class);
    $data = ['name' => 'Bu Ani', 'username' => 'ani', 'password' => 'kata-sandi-baru', 'student_number' => '123', 'class_name' => 'XI TKJ 1'];

    $ani = $akun->create([...$data, 'role_id' => Role::idFor(RoleName::Teacher)], $this->toolman);
    expect($ani)->isTeacher()->toBeTrue()->student_number->toBeNull()->class_name->toBeNull()->must_change_password->toBeTrue();

    $ani->forceFill(['must_change_password' => false])->save();
    $akun->update($ani, ['name' => 'Bu Ani S', 'class_name' => 'X TKJ 1', 'student_number' => '9', 'password' => 'kata-sandi-lain', 'role_id' => Role::idFor(RoleName::Teacher)], $this->toolman);
    expect($ani->fresh())->name->toBe('Bu Ani S')->class_name->toBeNull()->student_number->toBeNull()->must_change_password->toBeTrue();

    // Admin memindahkan siswa menjadi Guru: data siswanya tidak tertinggal.
    $akun->update($this->siswa, ['role_id' => Role::idFor(RoleName::Teacher)], $this->admin);
    expect($this->siswa->fresh())->isTeacher()->toBeTrue()->class_name->toBeNull();

    foreach ([RoleName::Kaprog, RoleName::Admin, RoleName::Toolman] as $peran) {
        expect(fn () => $akun->create([...$data, 'username' => 'x', 'role_id' => Role::idFor($peran)], $this->toolman))->toThrow(AuthorizationException::class);
    }
    expect(fn () => $akun->update($ani, ['name' => 'X'], $this->kaprog))->toThrow(AuthorizationException::class)
        ->and($this->toolman->can('update', $this->kaprog))->toBeFalse()
        ->and($this->toolman->can('archive', $ani))->toBeFalse()
        ->and($this->admin->can('archive', $ani))->toBeTrue()
        ->and($this->kaprog->can('view', $ani))->toBeTrue();
});

it('menyembunyikan NIS dan Kelas di formulir Guru, dan membuka profilnya', function () {
    $layar = ($this->layar)($this->toolman, ManageUsers::class, 'admin');
    $layar->mountAction('create')->assertFormFieldVisible('class_name')
        ->fillForm(['role_id' => Role::idFor(RoleName::Teacher)])->assertFormFieldHidden('class_name')->assertFormFieldHidden('student_number')
        ->fillForm(['name' => 'Pak Dedi', 'username' => 'dedi', 'password' => 'kata-sandi-baru'])->callMountedAction()->assertHasNoFormErrors();
    $dedi = User::firstWhere('username', 'dedi');
    expect($dedi->isTeacher())->toBeTrue();

    $url = fn (User $siapa): string => UserResource::getUrl('profil', ['record' => $siapa], panel: 'admin');
    $this->get($url($dedi))->assertOk()->assertSee('Profil peminjam')->assertDontSee('<dt>NIS</dt>', false)->assertDontSee('<dt>Kelas</dt>', false);
    $this->get($url($this->siswa))->assertOk()->assertSee('<dt>NIS</dt>', false)->assertSee('XI TKJ 1');
    $this->get($url($this->kaprog))->assertNotFound();
});

it('memuat semua peminjam di saringan dan kolom Pengajuan', function () {
    $jenis = ($this->jenis)('Laptop', 3);
    $semua = collect([$this->siswa, $this->guru, $this->kaprog])->mapWithKeys(fn (User $siapa) => [$siapa->id => ($this->ajukan)($siapa, $jenis)]);

    $layar = ($this->layar)($this->toolman, BorrowingResource\Pages\ListBorrowings::class, 'admin')->assertSee('Peminjam')
        ->assertTableColumnHasDescription('user.name', 'Guru', $semua[$this->guru->id])
        ->assertTableColumnHasDescription('user.name', 'XI TKJ 1', $semua[$this->siswa->id]);
    foreach ($semua as $id => $pinjaman) {
        $layar->filterTable('siswa', $id)->assertCanSeeTableRecords([$pinjaman])->assertCountTableRecords(1);
    }
    expect($semua[$this->guru->id]->items()->sole()->item_status)->toBe(BorrowingItemStatus::Requested);
});
