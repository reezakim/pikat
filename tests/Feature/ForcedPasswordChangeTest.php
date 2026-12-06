<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Pages\ProfilSaya as ProfilPetugas;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Student\Pages\ProfilSaya as ProfilSiswa;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountManager;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function wajibGanti(RoleName $role): User
{
    $user = User::factory()->role($role)->create(['class_name' => 'Kelas Tes']);
    $user->forceFill(['must_change_password' => true])->save();

    return $user;
}

/** Semua snapshot Livewire pada halaman. */
function snapshotHalaman(string $html): array
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $cocok);

    return array_map(fn (string $isi): string => html_entity_decode($isi, ENT_QUOTES), $cocok[1]);
}

dataset('panel', [
    'siswa' => [RoleName::Student, 'student', ProfilSiswa::class, ['/siswa', '/siswa/katalog', '/siswa/pinjaman']],
    'toolman' => [RoleName::Toolman, 'admin', ProfilPetugas::class, ['/admin', '/admin/meja', '/admin/pengguna', '/admin/aset']],
    'kaprog' => [RoleName::Kaprog, 'admin', ProfilPetugas::class, ['/admin', '/admin/ringkasan', '/admin/pengguna']],
    'admin' => [RoleName::Admin, 'admin', ProfilPetugas::class, ['/admin', '/admin/meja', '/admin/pengguna']],
]);

it('menahan semua halaman sampai kata sandi diganti, lalu menurunkan penanda', function (RoleName $role, string $panel, string $profil, array $halaman) {
    $user = wajibGanti($role);
    $this->actingAs($user);
    $tujuan = $profil::getUrl(['action' => 'gantiSandi'], panel: $panel);

    foreach ($halaman as $url) {
        $this->get($url)->assertRedirect($tujuan);
    }
    $this->get($tujuan)->assertOk()->assertSee('Ganti kata sandi dulu');

    Filament::setCurrentPanel($panel);
    Livewire::test($profil)
        ->assertActionHidden('ubahProfil')
        ->callAction('gantiSandi', [
            'current_password' => 'kata-sandi-tes', 'password' => 'sandi-baru-sekali', 'password_confirmation' => 'sandi-baru-sekali',
        ])
        ->assertHasNoFormErrors()
        ->assertActionVisible('ubahProfil');

    expect($user->fresh()->must_change_password)->toBeFalse();
    $this->actingAs($user->fresh())->get(end($halaman))->assertOk();
})->with('panel');

it('tidak menahan akun biasa dan tetap membuka jalan keluar', function () {
    $this->actingAs(User::factory()->create())->get('/siswa/katalog')->assertOk();

    $this->actingAs(wajibGanti(RoleName::Student))->post('/siswa/logout');
    $this->assertGuest();
});

it('menahan permintaan Livewire dari halaman yang sudah terbuka, tetapi tidak dari Profil saya', function () {
    $user = User::factory()->create(['class_name' => 'Kelas Tes']);
    $kirim = function (string $snapshot) {
        // Livewire mengingat rute terakhir yang sudah diperiksa selama prosesnya hidup. Di server tiap permintaan
        // mulai kosong, di tes semua permintaan berbagi satu proses.
        app('livewire')->flushState();

        return $this->postJson(app('livewire')->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
        ], ['X-Livewire' => '1']);
    };
    $snapshotDari = fn (string $path): ?string => collect(snapshotHalaman($this->get("/{$path}")->getContent()))
        ->first(fn (string $isi): bool => json_decode($isi, true)['memo']['path'] === $path);

    $this->actingAs($user);
    $katalog = $snapshotDari('siswa/katalog');
    expect($katalog)->not->toBeNull();
    // Kontrol: tanpa penanda, permintaan yang sama diterima.
    $kirim($katalog)->assertOk();

    $user->forceFill(['must_change_password' => true])->save();
    $this->actingAs($user->fresh());
    $kirim($katalog)->assertRedirect(ProfilSiswa::getUrl(['action' => 'gantiSandi'], panel: 'student'));

    $profil = $snapshotDari('siswa/profil');
    expect($profil)->not->toBeNull();
    $kirim($profil)->assertOk();
});

it('tidak menurunkan penanda dengan kata sandi yang sama atau kata sandi lama yang salah', function () {
    $user = wajibGanti(RoleName::Student);
    $accounts = app(AccountManager::class);

    expect(fn () => $accounts->changePassword($user, 'kata-sandi-tes', 'kata-sandi-tes', $user))->toThrow(WorkflowException::class, 'harus berbeda')
        ->and(fn () => $accounts->changePassword($user, 'salah', 'sandi-baru-sekali', $user))->toThrow(WorkflowException::class, 'lama salah')
        ->and($user->fresh()->must_change_password)->toBeTrue();
});

it('tidak bisa diturunkan lewat pengiriman isian', function () {
    $user = wajibGanti(RoleName::Student);
    $admin = User::factory()->role(RoleName::Admin)->create();
    $accounts = app(AccountManager::class);

    $accounts->updateProfile($user, ['name' => 'Baru', 'must_change_password' => false], $user);
    $accounts->update($user, ['name' => 'Baru', 'must_change_password' => false], $admin);

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('menandai akun yang dibuat atau disetel ulang lewat layar petugas', function (RoleName $role) {
    $petugas = User::factory()->role($role)->create();
    $siswa = User::factory()->create(['class_name' => 'Kelas Tes']);
    Filament::setCurrentPanel('admin');
    $this->actingAs($petugas);

    Livewire::test(ManageUsers::class)
        ->callAction('create', [
            'name' => 'Akun Baru', 'username' => 'akun.baru', 'password' => 'kata-sandi-baru',
            'role_id' => Role::idFor(RoleName::Student), 'class_name' => 'Kelas Tes',
        ])
        ->assertHasNoFormErrors();
    expect(User::firstWhere('username', 'akun.baru')->must_change_password)->toBeTrue();

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($siswa), ['name' => 'Tanpa Sandi'])
        ->assertHasNoFormErrors();
    expect($siswa->fresh()->must_change_password)->toBeFalse();

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($siswa), ['password' => 'sandi-setel-ulang'])
        ->assertHasNoFormErrors();
    expect($siswa->fresh()->must_change_password)->toBeTrue();
})->with([RoleName::Admin, RoleName::Toolman]);

it('menolak Admin menyetel kata sandinya sendiri lewat Kelola Pengguna', function () {
    // Aturan kelas di AccountManager membutuhkan peran Siswa.
    User::factory()->create();
    $admin = User::factory()->role(RoleName::Admin)->create();
    $lama = $admin->password;

    expect(fn () => app(AccountManager::class)->update($admin, ['password' => 'sandi-pilihan-sendiri'], $admin))
        ->toThrow(WorkflowException::class, AccountManager::OWN_PASSWORD);
    expect($admin->fresh())->password->toBe($lama)->must_change_password->toBeFalse();
});

it('menutup foto siswa bagi petugas yang belum mengganti kata sandi', function () {
    Storage::fake('local');
    $siswa = User::factory()->create();
    $toolman = wajibGanti(RoleName::Toolman);

    expect($toolman->can('viewAvatar', $siswa))->toBeFalse()->and($toolman->can('viewAvatar', $toolman))->toBeTrue();
    $this->actingAs($toolman)->get(route('media.avatar', $siswa))->assertForbidden();
});
