<?php

use App\Enums\BulkTarget;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Pages\Auth\Login;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\User;
use App\Services\AccountArchive;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\BulkDeletion;
use App\Services\MeaningfulHistory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Zz Admin']);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->siswa = User::factory()->create(['name' => 'Siti Arsip', 'username' => 'siti', 'class_name' => 'XII TKJ 1']);
    $this->arsip = app(AccountArchive::class);

    $this->pinjam = function (User $siswa): Borrowing {
        $unit = Asset::factory()->create();

        return app(BorrowingWorkflow::class)->request($siswa, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);
    };
    $this->masuk = function (string $username) {
        Filament::setCurrentPanel('student');

        return Livewire::test(Login::class)->fillForm(['username' => $username, 'password' => 'kata-sandi-tes'])->call('authenticate');
    };
    $this->nama = fn ($halaman): array => $halaman->instance()->getTableRecords()->pluck('name')->all();
});

it('menghapus akun yang hanya punya riwayat masuk', function () {
    $this->siswa->forceFill(['last_login_at' => now(), 'remember_token' => 'token'])->save();
    DB::table('sessions')->insert(['id' => 'sesi', 'user_id' => $this->siswa->id, 'payload' => '', 'last_activity' => 0]);
    $akun = app(AccountManager::class);
    $akun->changePassword($this->siswa, 'kata-sandi-tes', 'sandi-baru-sekali', $this->siswa);
    $akun->updateProfile($this->siswa, ['name' => 'Siti Baru'], $this->siswa);
    expect(AuditLog::where('user_id', $this->siswa->id)->count())->toBe(2);

    $this->actingAs($this->admin);
    $hapus = TestAction::make('hapus')->table($this->siswa);
    Livewire::test(ManageUsers::class)->assertActionVisible($hapus)
        ->callAction($hapus, ['konfirmasi' => 'siti'])->assertHasNoFormErrors()->assertNotified('Akun dihapus');

    // Catatannya tetap ada, tanpa pelaku, dan masih menunjuk akunnya.
    expect(User::find($this->siswa->id))->toBeNull()->and(DB::table('sessions')->count())->toBe(0)
        ->and(AuditLog::where('subject_id', $this->siswa->id)->whereNull('user_id')->pluck('action')->all())
        ->toEqualCanonicalizing(MeaningfulHistory::OWN_ACCOUNT_AUDITS);
});

it('menahan akun dengan satu peminjaman dan mengarsipkannya', function () {
    $pinjam = ($this->pinjam)($this->siswa);
    $this->actingAs($this->admin);
    $halaman = Livewire::test(ManageUsers::class);

    $halaman->assertActionHidden(TestAction::make('hapus')->table($this->siswa))
        ->mountAction(TestAction::make('arsipkan')->table($this->siswa))
        ->assertMountedActionModalSee('masih ada: peminjaman atau permintaan belum selesai')
        ->fillForm(['alasan' => 'Pindah sekolah'])->callMountedAction()
        ->assertHasNoFormErrors()->assertNotified('Akun diarsipkan');

    $akun = $this->siswa->fresh();
    expect($akun->is_active)->toBeFalse()->and($akun->archived_by)->toBe($this->admin->id)->and($akun->archive_reason)->toBe('Pindah sekolah')
        ->and(fn () => app(AccountManager::class)->delete($this->siswa, $this->admin))->toThrow(WorkflowException::class, MeaningfulHistory::BLOCKED)
        ->and(($this->nama)(Livewire::test(ManageUsers::class)))->not->toContain('Siti Arsip');

    $audit = AuditLog::where('action', 'user.archived')->sole();
    expect($audit->user_id)->toBe($this->admin->id)->and($audit->subject_id)->toBe($akun->id)
        ->and($audit->after_data)->toEqual(['reason' => 'Pindah sekolah'])->and($audit->created_at)->not->toBeNull();

    // Riwayatnya tetap menampilkan namanya.
    expect($pinjam->fresh()->user->name)->toBe('Siti Arsip');
    $this->get('/admin/pengajuan')->assertOk()->assertSee('Siti Arsip');
    $this->get("/admin/pengguna/{$akun->id}/profil")->assertOk()->assertSee('Diarsipkan')->assertSee('Pindah sekolah');
});

it('menolak login akun arsip dengan pesan netral dan mencabut sesinya', function () {
    $lain = User::factory()->create();
    foreach ([$this->siswa, $lain] as $akun) {
        DB::table('sessions')->insert(['id' => "sesi-{$akun->id}", 'user_id' => $akun->id, 'payload' => '', 'last_activity' => 0]);
    }
    $this->siswa->setRememberToken('token-lama');
    $this->siswa->save();

    ($this->masuk)('siti')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($this->siswa);
    auth()->logout();
    $token = $this->siswa->fresh()->remember_token;

    $this->arsip->archive($this->siswa, $this->admin);
    expect(DB::table('sessions')->pluck('id')->all())->toBe(["sesi-{$lain->id}"])
        ->and($this->siswa->fresh()->remember_token)->not->toBe($token)->not->toBe('token-lama');

    $pesan = fn ($halaman): string => $halaman->errors()->first('data.username');
    $arsip = ($this->masuk)('siti')->assertHasFormErrors(['username']);
    $this->assertGuest();
    // Pesannya sama dengan akun yang tidak ada.
    expect($pesan($arsip))->toBe($pesan(($this->masuk)('tidak.ada')))->not->toContain('arsip');
});

it('memulihkan akun dan mewajibkan ganti kata sandi', function () {
    $this->arsip->archive($this->siswa, $this->admin, 'Lulus');
    $this->actingAs($this->admin);

    $halaman = Livewire::test(ManageUsers::class)->set('activeTab', 'arsip');
    expect(($this->nama)($halaman))->toBe(['Siti Arsip']);
    $halaman->assertActionHidden(TestAction::make('arsipkan')->table($this->siswa))
        ->callAction(TestAction::make('pulihkan')->table($this->siswa), ['alasan' => 'Salah arsip'])
        ->assertHasNoFormErrors()->assertNotified('Akun dipulihkan');

    $akun = $this->siswa->fresh();
    expect($akun)->archived_at->toBeNull()->archived_by->toBeNull()->archive_reason->toBeNull()->must_change_password->toBeTrue();

    $audit = AuditLog::where('action', 'user.restored')->sole();
    expect($audit->user_id)->toBe($this->admin->id)->and($audit->after_data)->toEqual(['reason' => 'Salah arsip'])
        ->and($audit->before_data)->toMatchArray(['reason' => 'Lulus', 'archived_by' => $this->admin->id]);

    auth()->logout();
    ($this->masuk)('siti')->assertHasNoFormErrors();
    $this->get('/siswa/katalog')->assertRedirect();
    expect($akun->fresh()->must_change_password)->toBeTrue();
});

it('menolak arsip dan pulih yang tidak berlaku', function () {
    $adminLain = User::factory()->role(RoleName::Admin)->create();

    expect(fn () => $this->arsip->archive($this->admin, $this->admin))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->arsip->restore($this->siswa, $this->admin))->toThrow(WorkflowException::class, 'tidak sedang diarsipkan');

    $this->arsip->archive($this->siswa, $this->admin);
    expect(fn () => $this->arsip->archive($this->siswa, $this->admin))->toThrow(WorkflowException::class, 'sudah diarsipkan');

    // Pelaku diarsipkan selagi sesinya masih memegang data lama.
    User::query()->whereKey($adminLain->id)->update(['archived_at' => now()]);
    expect(fn () => $this->arsip->archive($this->toolman, $adminLain))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->arsip->archive($this->admin, $adminLain))->toThrow(AuthorizationException::class)
        ->and($this->admin->fresh()->is_active)->toBeTrue();
});

it('hanya mengizinkan Admin, juga lewat panggilan langsung', function (RoleName $peran) {
    $pelaku = $peran === RoleName::Toolman ? $this->toolman : $this->kaprog;
    $arsip = User::factory()->inactive()->create(['name' => 'Sudah Arsip']);

    foreach ([
        fn () => $this->arsip->archive($this->siswa, $pelaku),
        fn () => $this->arsip->restore($arsip, $pelaku),
        fn () => $this->arsip->previewClass(['tingkat' => 12], $pelaku),
        fn () => $this->arsip->archiveClass(['tingkat' => 12], '12', $pelaku),
        fn () => app(BulkDeletion::class)->run(BulkTarget::User, [$this->siswa->id], 1, $pelaku),
    ] as $panggil) {
        expect($panggil)->toThrow(AuthorizationException::class);
    }

    $this->actingAs($pelaku);
    $halaman = Livewire::test(ManageUsers::class);
    expect($halaman->instance()->getCachedTabs())->toBe([])->and(($this->nama)($halaman))->toBe(['Siti Arsip']);
    $halaman->assertActionHidden(TestAction::make('arsipkan')->table($this->siswa))->assertActionHidden('arsipkanKelas')
        ->call('mountAction', 'arsipkan', [], ['table' => true, 'recordKey' => (string) $this->siswa->id])
        ->assertSet('mountedActions', [])->call('callMountedAction');
    Livewire::test(ViewUser::class, ['record' => $this->siswa->id])->assertActionHidden('arsipkan');

    expect($this->siswa->fresh()->is_active)->toBeTrue()->and($arsip->fresh()->is_active)->toBeFalse();
})->with([RoleName::Toolman, RoleName::Kaprog]);

it('menyembunyikan akun arsip dari daftar, tab, dan pilihan kelas', function () {
    User::factory()->inactive()->create(['name' => 'Arsip Satu', 'class_name' => 'XII MM 9']);
    User::factory()->role(RoleName::Toolman)->inactive()->create(['name' => 'Arsip Dua']);
    $this->actingAs($this->admin);

    $halaman = Livewire::test(ManageUsers::class);
    expect(($this->nama)($halaman))->not->toContain('Arsip Satu')->not->toContain('Arsip Dua')
        ->and(($this->nama)($halaman->set('activeTab', 'toolman')))->not->toContain('Arsip Dua')
        ->and(($this->nama)($halaman->set('activeTab', 'arsip')))->toEqualCanonicalizing(['Arsip Satu', 'Arsip Dua']);
    $lencana = array_map(fn ($tab) => $tab->getBadge(), $halaman->instance()->getCachedTabs());
    expect($lencana)->toMatchArray(['semua' => '4', 'student' => '1', 'toolman' => '1', 'arsip' => '2']);

    // Isian Kelas menyarankan kelas yang sudah ada, dan Arsipkan kelas menawarkan jurusan yang ada.
    Livewire::test(ManageUsers::class)->mountAction('create')
        ->assertMountedActionModalSee('XII TKJ 1')->assertMountedActionModalDontSee('XII MM 9');
    Livewire::test(ManageUsers::class)
        ->callAction('arsipkanKelas', ['tingkat' => '12', 'jurusan' => 'MM', 'konfirmasi' => '12 MM'])
        ->assertHasFormErrors(['jurusan']);
});

it('mengarsipkan kelas dan melewati siswa dengan pinjaman atau sanksi aktif', function () {
    $siswa = fn (string $nama, string $kelas): User => User::factory()->create(['name' => $nama, 'class_name' => $kelas]);
    $aman = [$this->siswa, $siswa('Aman', '12 tkj 1')];
    $pinjam = $siswa('Pinjam', 'XII TKJ 1');
    ($this->pinjam)($pinjam);
    $sanksi = $siswa('Sanksi', 'XII TKJ 1');
    $lama = $siswa('Pernah Sanksi', 'XII TKJ 1');
    foreach ([[$sanksi, null], [$lama, now()]] as [$akun, $dicabut]) {
        $transaksi = DB::table('borrowings')->insertGetId([
            'transaction_number' => fake()->unique()->uuid(), 'user_id' => $akun->id, 'purpose' => 'tes',
            'requested_at' => now(), 'requested_due_at' => now()->addDay(), 'status' => 'completed',
        ]);
        DB::table('borrowing_sanctions')->insert([
            'user_id' => $akun->id, 'borrowing_id' => $transaksi, 'reason' => 'late', 'triggered_at' => now(),
            ...($dicabut ? ['released_at' => $dicabut, 'released_by' => $this->toolman->id, 'release_reason' => 'tes'] : []),
        ]);
    }
    $luar = [$siswa('Rombel lain', 'XII TKJ 2'), $siswa('Tingkat lain', 'XI TKJ 1'), $siswa('Belum rapi', 'Kelas Demo')];
    $this->actingAs($this->admin);

    Livewire::test(ManageUsers::class)
        ->filterTable('tingkat', ['nilai' => ['12']])->filterTable('rombel', ['nilai' => ['TKJ-1']])
        ->mountAction('arsipkanKelas')
        ->assertMountedActionModalSee(['Nama kelas: 12 TKJ 1', '3 siswa akan diarsipkan, 2 dilewati.', 'Dilewati: Pinjam', 'Dilewati: Sanksi'])
        ->fillForm(['konfirmasi' => '12 tkj 1', 'alasan' => 'Lulus'])->callMountedAction()
        ->assertHasNoFormErrors()->assertNotified('3 siswa kelas 12 TKJ 1 diarsipkan');

    foreach ([...$aman, $lama] as $akun) {
        expect($akun->fresh())->is_active->toBeFalse()->archive_reason->toBe('Lulus');
    }
    foreach ([$pinjam, $sanksi, ...$luar] as $akun) {
        expect($akun->fresh()->is_active)->toBeTrue();
    }
    expect(AuditLog::where('action', 'user.archived')->count())->toBe(3)
        ->and(AuditLog::where('action', 'user.class_archived')->sole()->after_data['skipped'])->toEqualCanonicalizing([$pinjam->id, $sanksi->id]);
});

it('membatalkan arsip kelas bila nama kelas salah, tingkat kosong, atau gagal di tengah', function () {
    foreach ([
        fn () => $this->arsip->archiveClass(['tingkat' => 12], '11', $this->admin),
        fn () => $this->arsip->archiveClass(['tingkat' => 12, 'jurusan' => 'TKJ'], '12', $this->admin),
        fn () => $this->arsip->archiveClass([], '', $this->admin),
        fn () => $this->arsip->archiveClass(['tingkat' => 12, 'rombel' => '1'], '12 1', $this->admin),
        fn () => $this->arsip->archiveClass(['tingkat' => 10], '10', $this->admin),
    ] as $panggil) {
        expect($panggil)->toThrow(WorkflowException::class);
    }

    User::factory()->create(['class_name' => 'XII TKJ 2']);
    AuditLog::creating(function (AuditLog $audit): void {
        if ($audit->action === 'user.class_archived') {
            throw new RuntimeException('gagal di tengah');
        }
    });
    expect(fn () => $this->arsip->archiveClass(['tingkat' => 12], '12', $this->admin))->toThrow(RuntimeException::class)
        ->and(User::query()->archived()->count())->toBe(0)->and(AuditLog::count())->toBe(0);
});

it('menghapus massal hanya akun tanpa riwayat dan bukan akun sendiri', function () {
    ($this->pinjam)($this->siswa);
    $bersih = User::factory()->create(['username' => 'salah.buat']);
    $bersih->forceFill(['avatar_path' => 'avatars/a.jpg'])->save();
    Storage::disk('local')->put('avatars/a.jpg', 'x');

    $layanan = app(BulkDeletion::class);
    $ids = [$this->siswa->id, $bersih->id, $this->admin->id];
    expect($layanan->preview(BulkTarget::User, $ids, $this->admin)['held'])->toHaveCount(2)
        ->and($layanan->preview(BulkTarget::User, $ids, $this->admin)['held'][$this->admin->id]['reason'])->toContain('akun Anda sendiri');

    $hasil = $layanan->run(BulkTarget::User, $ids, 1, $this->admin);

    expect($hasil['deleted'])->toBe(1)->and(User::find($bersih->id))->toBeNull()->and(User::find($this->siswa->id))->not->toBeNull();
    Storage::disk('local')->assertMissing('avatars/a.jpg');
    expect(AuditLog::where('action', BulkDeletion::AUDIT_ACTION)->sole()->before_data)->toEqual(['ids' => [$bersih->id], 'names' => ['salah.buat']]);

    User::query()->whereKey($this->admin->id)->update(['archived_at' => now()]);
    $lagi = User::factory()->create();
    expect(fn () => $layanan->run(BulkTarget::User, [$lagi->id], 1, $this->admin))->toThrow(AuthorizationException::class);
});

it('memakai satu definisi riwayat untuk hapus tunggal, daftar, dan hapus massal', function () {
    $berriwayat = $this->siswa;
    ($this->pinjam)($berriwayat);
    $bersih = User::factory()->create();
    $riwayat = app(MeaningfulHistory::class);

    foreach ([[$berriwayat, true], [$bersih, false]] as [$akun, $harapan]) {
        $baris = $riwayat->addAccountFlag(User::query())->findOrFail($akun->id);
        $massal = array_filter($riwayat->reasons(BulkTarget::User, [$akun->id])) !== [];
        expect([$riwayat->accountHasHistory($akun), $riwayat->accountShown($baris), $massal])->toBe([$harapan, $harapan, $harapan]);
    }
    expect(file_exists(app_path('Services/AccountHistory.php')))->toBeFalse();
});

it('memindahkan akun nonaktif lama menjadi arsip', function () {
    $migrasi = require database_path('migrations/2026_12_01_000012_replace_inactive_accounts_with_archive.php');
    $migrasi->down();
    expect(Schema::hasColumn('users', 'is_active'))->toBeTrue();
    DB::table('users')->where('id', $this->siswa->id)->update(['is_active' => false]);

    $migrasi->up();

    expect(Schema::hasColumn('users', 'is_active'))->toBeFalse()
        ->and($this->siswa->fresh()->is_active)->toBeFalse()->and($this->siswa->fresh()->archive_reason)->toContain('Nonaktif sebelum fitur arsip')
        ->and(User::query()->active()->count())->toBe(3);

    // Rollback mengembalikan status nonaktifnya.
    $migrasi->down();
    expect(DB::table('users')->where('is_active', false)->pluck('id')->all())->toBe([$this->siswa->id]);
    $migrasi->up();
});
