<?php

use App\Enums\RoleName;
use App\Filament\Admin\Pages\ProfilSaya as ProfilPetugas;
use App\Filament\Pages\Auth\Login;
use App\Filament\Student\Pages\ProfilSaya as ProfilSiswa;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Login lewat pintu (panel) tertentu. */
function masukDi(string $pintu, string $username, string $password = 'kata-sandi-tes')
{
    Filament::setCurrentPanel($pintu);

    return Livewire::test(Login::class)
        ->fillForm(['username' => $username, 'password' => $password])
        ->call('authenticate');
}

it('meloginkan akun di pintu mana pun lalu mengarahkannya ke panelnya sendiri', function (string $pintu, RoleName $role, string $tujuan) {
    $user = User::factory()->role($role)->create(['username' => 'budi']);

    masukDi($pintu, 'budi')->assertHasNoFormErrors()->assertRedirect($tujuan);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
    $this->actingAs($user->fresh())->get($tujuan)->assertRedirect(); // ke halaman kerja peran, bukan 403
})->with([
    'siswa di pintu siswa' => ['student', RoleName::Student, '/siswa'],
    'siswa di pintu petugas' => ['admin', RoleName::Student, '/siswa'],
    'admin di pintu petugas' => ['admin', RoleName::Admin, '/admin'],
    'admin di pintu siswa' => ['student', RoleName::Admin, '/admin'],
    'toolman di pintu petugas' => ['admin', RoleName::Toolman, '/admin'],
    'toolman di pintu siswa' => ['student', RoleName::Toolman, '/admin'],
    'kaprog di pintu petugas' => ['admin', RoleName::Kaprog, '/admin'],
    // Kaprog punya kedua panel, jadi pintunya yang menentukan.
    'kaprog di pintu siswa' => ['student', RoleName::Kaprog, '/siswa'],
    'guru di pintu siswa' => ['student', RoleName::Teacher, '/siswa'],
    'guru di pintu petugas' => ['admin', RoleName::Teacher, '/siswa'],
]);

it('memberi pesan identik untuk kata sandi salah, nama tak dikenal, dan akun arsip, apa pun peran dan pintunya', function () {
    User::factory()->create(['username' => 'siswa1']);
    User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman1']);
    User::factory()->role(RoleName::Toolman)->inactive()->create(['username' => 'arsip1']);

    $pesan = [];
    foreach (['student', 'admin'] as $pintu) {
        $pesan[] = masukDi($pintu, 'siswa1', 'salah')->errors()->get('data.username');
        $pesan[] = masukDi($pintu, 'toolman1', 'salah')->errors()->get('data.username');
        $pesan[] = masukDi($pintu, 'tidak-ada', 'salah')->errors()->get('data.username');
        $pesan[] = masukDi($pintu, 'arsip1')->errors()->get('data.username');
    }

    expect($pesan[0])->toHaveCount(1)
        ->and(array_unique(array_map('serialize', $pesan)))->toHaveCount(1);
    $this->assertGuest();
});

it('tetap menolak akun arsip di kedua pintu', function (string $pintu, RoleName $role) {
    User::factory()->role($role)->inactive()->create(['username' => 'budi']);

    masukDi($pintu, 'budi')->assertHasFormErrors(['username'])->assertNoRedirect();

    $this->assertGuest();
})->with([
    ['student', RoleName::Student], ['admin', RoleName::Student],
    ['student', RoleName::Toolman], ['admin', RoleName::Toolman],
]);

it('menghitung batas percobaan login bersama untuk kedua pintu', function () {
    $toolman = User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman1']);

    foreach (range(1, 5) as $ignored) {
        masukDi('student', 'toolman1', 'salah');
    }

    masukDi('admin', 'toolman1')->assertNotified()->assertHasNoFormErrors()->assertNoRedirect();
    masukDi('student', 'toolman1')->assertNotified()->assertNoRedirect();
    $this->assertGuest();

    expect($toolman->fresh()->last_login_at)->toBeNull();
});

it('tetap mewajibkan ganti kata sandi setelah login lewat pintu lain', function (string $pintu, RoleName $role, string $panel, string $profil) {
    $user = User::factory()->role($role)->create(['username' => 'budi']);
    $user->forceFill(['must_change_password' => true])->save();

    masukDi($pintu, 'budi')->assertRedirect("/{$panel}");

    $this->actingAs($user->fresh())->get("/{$panel}")->assertRedirect($profil::getUrl(['action' => 'gantiSandi'], panel: $panel === 'siswa' ? 'student' : 'admin'));
})->with([
    ['student', RoleName::Toolman, 'admin', ProfilPetugas::class],
    ['admin', RoleName::Student, 'siswa', ProfilSiswa::class],
]);

it('memakai alamat tujuan sebelum login hanya bila berada di panel akun itu', function () {
    User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman1']);

    session()->put('url.intended', url('/admin/aset'));
    masukDi('student', 'toolman1')->assertRedirect('/admin/aset');
});

it('tidak membuka open redirect lewat alamat tujuan', function (string $intended) {
    User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman1']);

    session()->put('url.intended', $intended);
    masukDi('admin', 'toolman1')->assertRedirect('/admin');
})->with([
    'situs luar' => 'https://contoh-jahat.test/admin',
    'awalan tanpa garis miring' => fn () => url('/admin').'.contoh-jahat.test/',
    'protokol relatif' => '//contoh-jahat.test/admin',
    'panel lain' => fn () => url('/siswa/katalog'),
    'awalan path mirip' => fn () => url('/administrasi'),
]);

it('mengalihkan pengguna login dari panel lain tetapi mengirim tamu ke login panel itu', function () {
    $this->get('/admin/meja')->assertRedirect('/admin/login');
    $this->get('/siswa/katalog')->assertRedirect('/siswa/login');

    $this->actingAs(User::factory()->create())->get('/admin/meja')->assertRedirect('/siswa');
    $this->actingAs(User::factory()->role(RoleName::Teacher)->create())->get('/admin/meja')->assertRedirect('/siswa');
    $this->actingAs(User::factory()->role(RoleName::Toolman)->create())->get('/siswa/katalog')->assertRedirect('/admin');
    $this->actingAs(User::factory()->role(RoleName::Kaprog)->create())->get('/siswa/katalog')->assertOk();
});

it('mengalihkan pengguna login yang membuka halaman login panel lain', function () {
    $this->actingAs(User::factory()->role(RoleName::Toolman)->create());

    $this->get('/siswa/login')->assertRedirect();
    $this->get('/siswa')->assertRedirect('/admin');
});

it('tetap menampilkan tautan ke pintu lain', function () {
    $this->get('/siswa/login')->assertOk()->assertSee('Masuk untuk meminjam')->assertSee('Petugas sekolah? Masuk di sini')->assertSee(url('/admin/login'));
    $this->get('/admin/login')->assertOk()->assertSee('Siswa atau guru? Masuk di sini')->assertSee(url('/siswa/login'));
});
