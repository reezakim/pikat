<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Filament\Admin\Clusters\Inventaris;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Resources\AssetResource;
use App\Filament\Admin\Resources\BorrowingResource;
use App\Filament\Admin\Resources\UserResource;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\DueExtensionService;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Livewire\Livewire;

/* 1. SPA Mode & Prefetching */

it('mengaktifkan SPA mode dengan prefetching di kedua panel untuk pengguna biasa', function (string $panelId, RoleName $role) {
    $user = User::factory()->role($role)->create(['pengenalan_dilihat_at' => now()]);
    $this->actingAs($user);

    $panel = Filament::getPanel($panelId);
    Filament::setCurrentPanel($panel);

    expect($panel->hasSpaMode())->toBeTrue()
        ->and($panel->hasSpaPrefetching())->toBeTrue()
        ->and($panel->getSpaUrlExceptions())->not->toBeEmpty();
})->with([
    'panel admin' => ['admin', RoleName::Toolman],
    'panel siswa' => ['student', RoleName::Student],
]);

/* 2. Panel Siswa: Top Navigation, Identitas Aktif, & Tombol Keluar */

it('memakai top navigation di panel siswa dengan identitas peminjam dan tombol Keluar POST', function () {
    $student = User::factory()->create([
        'name' => 'Raka Pratama',
        'class_name' => 'XI TKJ 2',
        'pengenalan_dilihat_at' => now(),
    ]);

    expect(Filament::getPanel('student')->hasTopNavigation())->toBeTrue();

    $html = $this->actingAs($student)->get('/siswa/katalog')
        ->assertOk()
        ->assertSee('Raka Pratama')
        ->assertSee('XI TKJ 2')
        ->assertSee('pikat-keluar-btn', false)
        ->assertSee('Keluar')
        ->assertSee('action="'.url('/siswa/logout').'"', false)
        ->getContent();

    expect($html)->toContain('fi-topbar-nav-groups')
        ->and($html)->toContain('name="_token"');

    // Tombol Keluar memanggil endpoint POST logout standar Filament.
    $this->actingAs($student)->post('/siswa/logout')->assertRedirect();
    $this->assertGuest();
});

it('menampilkan keterangan peran pada topbar siswa untuk Guru dan Kaprog', function (RoleName $role, string $keterangan) {
    $user = User::factory()->role($role)->create(['name' => 'Bu Sari']);

    $this->actingAs($user)->get('/siswa/katalog')
        ->assertOk()
        ->assertSee('Bu Sari')
        ->assertSee($keterangan)
        ->assertSee('pikat-keluar-btn', false);
})->with([
    'guru' => [RoleName::Teacher, 'Guru'],
    'kaprog' => [RoleName::Kaprog, 'Kaprog'],
]);

/* 3. Command Palette / Global Search (Khusus Admin, Patuh Policy) */

it('mengaktifkan Global Search dengan Ctrl+K hanya di panel admin dan menonaktifkannya di panel siswa', function () {
    $admin = Filament::getPanel('admin');
    $student = Filament::getPanel('student');

    expect($admin->getGlobalSearchProvider())->not->toBeNull()
        ->and($admin->getGlobalSearchKeyBindings())->toContain('ctrl+k', 'command+k')
        ->and($student->getGlobalSearchProvider())->toBeNull();

    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->actingAs($toolman)->get('/admin/meja')->assertOk()->assertSee('fi-global-search', false);

    $this->flushSession();
    $siswa = User::factory()->create(['pengenalan_dilihat_at' => now()]);
    $this->actingAs($siswa)->get('/siswa/katalog')->assertOk()->assertDontSee('fi-global-search', false);
});

it('mencari aset, pengajuan, dan pengguna melalui Global Search untuk Toolman sambil mematuhi Policy', function () {
    $admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin Rahasia', 'username' => 'admin.rahasia']);
    $toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Budi', 'username' => 'toolman.budi']);
    $siswa = User::factory()->create(['name' => 'Raka Pratama', 'username' => 'raka.tkj', 'class_name' => 'XI TKJ 2']);
    $arsip = User::factory()->inactive()->create(['name' => 'Raka Arsip', 'username' => 'raka.arsip', 'class_name' => 'XI TKJ 2']);

    $catalog = CatalogItem::factory()->create(['name' => 'MikroTik hEX RB750Gr3', 'model' => 'RB750Gr3']);
    $asset = Asset::factory()->for($catalog, 'catalogItem')->create(['inventory_number' => 'TKJ-RTR-777']);
    $borrowing = app(BorrowingWorkflow::class)->request($siswa, 'Praktik routing', now()->addDay(), [$catalog->id => 1]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($toolman);

    // Cari aset berdasarkan nomor inventaris dan model.
    $asetHasil = AssetResource::getGlobalSearchResults('TKJ-RTR-777');
    expect($asetHasil)->toHaveCount(1)
        ->and((string) $asetHasil->first()->title)->toBe('TKJ-RTR-777')
        ->and($asetHasil->first()->url)->toContain('/admin/aset');
    $this->get($asetHasil->first()->url)->assertOk();

    expect(AssetResource::getGlobalSearchResults('RB750Gr3'))->toHaveCount(1);

    // Cari pengajuan berdasarkan kode dan peminjam.
    $pinjamHasil = BorrowingResource::getGlobalSearchResults($borrowing->transaction_number);
    expect($pinjamHasil)->toHaveCount(1)
        ->and($pinjamHasil->first()->url)->toBe(BorrowingResource::getUrl('view', ['record' => $borrowing], panel: 'admin'));
    $this->get($pinjamHasil->first()->url)->assertOk();

    expect(BorrowingResource::getGlobalSearchResults('Raka Pratama'))->toHaveCount(1);

    // Cari pengguna: Toolman hanya melihat siswa/guru aktif, bukan Admin dan bukan akun arsip.
    $userHasil = UserResource::getGlobalSearchResults('Raka');
    expect($userHasil)->toHaveCount(1)
        ->and((string) $userHasil->first()->title)->toBe('Raka Pratama')
        ->and($userHasil->first()->url)->toBe(UserResource::getUrl('profil', ['record' => $siswa], panel: 'admin'));
    $this->get($userHasil->first()->url)->assertOk();

    expect(UserResource::getGlobalSearchResults('Admin Rahasia'))->toBeEmpty()
        ->and(UserResource::getGlobalSearchResults('Raka Arsip'))->toBeEmpty();

    // Komponen Livewire GlobalSearch berjalan normal tanpa error.
    Livewire::test(GlobalSearch::class)
        ->set('search', 'TKJ-RTR-777')
        ->assertSee('TKJ-RTR-777');
});

it('mematuhi Policy Kaprog pada Global Search: tidak menampilkan Pengajuan maupun akun petugas', function () {
    $admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin Inti', 'username' => 'admin.inti']);
    $kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Bu Kaprog']);
    $siswa = User::factory()->create(['name' => 'Dina Lestari', 'username' => 'dina.tkj', 'class_name' => 'XII TKJ 1']);

    $catalog = CatalogItem::factory()->create(['name' => 'Switch Cisco 2960']);
    $asset = Asset::factory()->for($catalog, 'catalogItem')->create(['inventory_number' => 'TKJ-SWC-901']);
    $borrowing = app(BorrowingWorkflow::class)->request($siswa, 'Praktik VLAN', now()->addDay(), [$catalog->id => 1]);

    Filament::setCurrentPanel('admin');
    $this->actingAs($kaprog);

    expect(AssetResource::canGloballySearch())->toBeTrue()
        ->and(UserResource::canGloballySearch())->toBeTrue()
        ->and(BorrowingResource::canGloballySearch())->toBeFalse()
        ->and(UserResource::getGlobalSearchResults('Admin Inti'))->toBeEmpty();

    $hasilAset = AssetResource::getGlobalSearchResults('TKJ-SWC-901');
    expect($hasilAset)->toHaveCount(1);
    $this->get($hasilAset->first()->url)->assertOk();

    $hasilSiswa = UserResource::getGlobalSearchResults('Dina Lestari');
    expect($hasilSiswa)->toHaveCount(1);
    $this->get($hasilSiswa->first()->url)->assertOk();

    // GlobalSearch Livewire tidak membocorkan nomor transaksi pengajuan kepada Kaprog (hasil kosong).
    Livewire::test(GlobalSearch::class)
        ->set('search', $borrowing->transaction_number)
        ->assertDontSee('fi-global-search-result-link', false)
        ->assertSee('data-has-results="true"', false);
});

it('mengizinkan Admin melihat akun petugas dan arsip melalui Global Search', function () {
    $admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Super Admin', 'username' => 'super.admin']);
    $toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Toolman Satu', 'username' => 'toolman.satu']);

    Filament::setCurrentPanel('admin');
    $this->actingAs($admin);

    $hasil = UserResource::getGlobalSearchResults('toolman.satu');
    expect($hasil)->toHaveCount(1)
        ->and((string) $hasil->first()->title)->toBe('Toolman Satu')
        ->and($hasil->first()->url)->toContain('/admin/pengguna');
    $this->get($hasil->first()->url)->assertOk();
});

/* 4. Arsitektur Menu 4 Domain, Filament Clusters, & Live Badge Meja Kerja */

it('mengelompokkan Inventaris dan Pengaturan ke Filament Clusters tanpa mengubah URL resource lama', function () {
    expect(Filament::getPanel('admin')->getClusters())->toContain(Inventaris::class, Pengaturan::class);

    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->actingAs($toolman)->get('/admin/inventaris')->assertRedirect('/admin/katalog');
    $this->actingAs($toolman)->get('/admin/pengaturan')->assertRedirect('/admin/kategori');

    // Sub-tab horizontal cluster tampil di halaman inventaris Toolman.
    $this->actingAs($toolman)->get('/admin/aset')
        ->assertOk()
        ->assertSee('Katalog')
        ->assertSee('Unit Aset')
        ->assertSee('Stok');

    $this->flushSession();
    $kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->actingAs($kaprog)->get('/admin/inventaris')->assertRedirect('/admin/aset');
    $this->actingAs($kaprog)->get('/admin/pengaturan')->assertRedirect('/admin/pengguna');
});

it('menghitung live navigation badge pada Meja Kerja sesuai antrean yang menunggu tindakan Toolman', function () {
    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $siswa = User::factory()->create();
    $flow = app(BorrowingWorkflow::class);

    Filament::setCurrentPanel('admin');
    $this->actingAs($toolman);

    expect(MejaToolman::getNavigationBadge())->toBeNull();

    // 1) Pengajuan baru (PendingApproval) -> badge = 1
    $unit1 = Asset::factory()->create();
    $p1 = $flow->request($siswa, 'Praktik 1', now()->addDay(), [$unit1->catalog_item_id => 1]);
    expect(MejaToolman::getNavigationBadge())->toBe('1');

    // 2) Disetujui / Siap diambil (Approved) -> tetap dihitung (total = 1)
    $flow->approve($p1, $toolman, [$p1->items()->sole()->id => $unit1->id], now()->addDay());
    expect(MejaToolman::getNavigationBadge())->toBe('1');

    // 3) Sedang dipinjam (Active) tanpa tambah waktu -> tidak menunggu tindakan langsung (badge = null)
    $flow->checkout($p1, $toolman);
    expect(MejaToolman::getNavigationBadge())->toBeNull();

    // 4) Permintaan tambah waktu (Pending) -> badge = 1
    $ext = app(DueExtensionService::class)->request($p1, $siswa, now()->addDays(2), 'Belum selesai');
    expect(MejaToolman::getNavigationBadge())->toBe('1');

    // 5) Pengajuan kedua menunggu persetujuan -> badge = 2
    $unit2 = Asset::factory()->create();
    $p2 = $flow->request($siswa, 'Praktik 2', now()->addDay(), [$unit2->catalog_item_id => 1]);
    expect(MejaToolman::getNavigationBadge())->toBe('2');

    // 6) Putuskan tambah waktu p1 (badge turun jadi 1), lalu terima kembali p1 (menunggu pemeriksaan -> badge = 2)
    app(DueExtensionService::class)->approve($ext, $toolman, now()->addDays(2));
    expect(MejaToolman::getNavigationBadge())->toBe('1');

    $flow->receive($p1->fresh(), $toolman, [$p1->items()->sole()->id]);
    // p1 menunggu pemeriksaan (+1) + p2 pending approval (+1) = 2
    expect(MejaToolman::getNavigationBadge())->toBe('2');

    $flow->inspect($p1->items()->sole(), $toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port patah');
    // p1 selesai diperiksa (-1), namun kini punya FollowUp Open (+1) -> tetap 2
    expect(MejaToolman::getNavigationBadge())->toBe('2');
});

/* 5. Redesign Halaman Login 50/50 Split & Editorial UI Motion T568B */

it('merender halaman Login split 50/50 full-viewport dengan kartu simulasi 3 fase, strip T568B, logo resmi, dan tanpa SVG wireframe', function (string $path) {
    $html = $this->get($path)
        ->assertOk()
        ->assertSee('pikat-login-split', false)
        ->assertSee('Peminjaman Alat')
        ->assertSee('Bengkel TKJ')
        ->assertSee('ambil alat di meja Toolman')
        ->assertSee('pikat-t568b-strip', false)
        ->assertSee('pikat-login-sim-card', false)
        ->assertSee('Diajukan')
        ->assertSee('MikroTik hEX')
        ->assertSee('Menunggu persetujuan Toolman')
        ->assertSee('Disetujui')
        ->assertSee('TKJ-RTR-003')
        ->assertSee('Siap diambil di meja Toolman')
        ->assertSee('Selesai & Keluar')
        ->assertSee('Sesi PC meja Toolman otomatis aman')
        ->assertDontSee('loket', false)
        ->assertSee('pikat-login-sim-progress', false)
        ->assertSee('brand/logo-smkn1katapang.png', false)
        ->assertSee('brand/logo-tjkt.png', false)
        // Tanpa header simulasi atas, ilustrasi wireframe RJ45, tombol pause, teks ngarang, atau Ingat saya:
        ->assertDontSee('Simulasi status peminjaman')
        ->assertDontSee('T568B · TKJ')
        ->assertDontSee('pikat-login-sim-head', false)
        ->assertDontSee('pikat-rj45-stage', false)
        ->assertDontSee('pikat-jeda-rj45', false)
        ->assertDontSee('Jeda animasi alur peminjaman', false)
        ->assertDontSee('Izin terbit')
        ->assertDontSee('Beri kode')
        ->assertDontSee('loan-flow-grid', false)
        ->assertDontSee('Ingat saya')
        ->assertDontSee('data.remember')
        ->getContent();

    expect(substr_count($html, 'pikat-t568b-wire'))->toBe(8)
        ->and(substr_count($html, 'pikat-login-sim-pill '))->toBe(3)
        ->and($html)->not->toContain('┌')
        ->and($html)->not->toContain('┐')
        ->and($html)->not->toContain('└')
        ->and($html)->not->toContain('┘');
})->with(['/siswa/login', '/admin/login']);

/* 6. Fondasi Token CSS */

it('memuat token desain P1 pada public/css/pikat.css', function () {
    $css = file_get_contents(public_path('css/pikat.css'));

    expect($css)
        ->toContain('--pk-page: #F4F6F9')
        ->toContain('--pk-surface: #FFFFFF')
        ->toContain('--pk-surface-muted: #F8FAFC')
        ->toContain('--pk-deep: #064E77')
        ->toContain('--pk-tint: #DCEAF5')
        ->toContain('--pk-gold: #F2B705')
        ->toContain('prefers-reduced-motion');
});
