<?php

use App\Enums\RoleName;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Pages\Auth\Login;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function masuk(string $panel, string $username, string $password = 'kata-sandi-tes')
{
    Filament::setCurrentPanel($panel);

    return Livewire::test(Login::class)
        ->fillForm(['username' => $username, 'password' => $password])
        ->call('authenticate');
}

it('mengizinkan login dan mencatat waktunya', function (string $panel, RoleName $role) {
    $user = User::factory()->role($role)->create(['username' => 'budi']);

    masuk($panel, 'BUDI')->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
})->with([
    ['admin', RoleName::Admin], ['admin', RoleName::Toolman], ['admin', RoleName::Kaprog], ['student', RoleName::Student],
]);

it('menolak login akun arsip', function (string $panel, RoleName $role) {
    User::factory()->role($role)->inactive()->create(['username' => 'budi']);

    masuk($panel, 'budi')->assertHasFormErrors(['username']);

    $this->assertGuest();
})->with([['admin', RoleName::Toolman], ['student', RoleName::Student]]);

it('menolak kata sandi salah di kedua pintu', function () {
    User::factory()->create(['username' => 'siswa1']);

    masuk('student', 'siswa1', 'salah')->assertHasFormErrors(['username']);
    masuk('admin', 'siswa1', 'salah')->assertHasFormErrors(['username']);

    $this->assertGuest();
});

it('mengeluarkan akun yang diarsipkan di tengah sesi', function () {
    $student = User::factory()->create();
    $this->actingAs($student)->get('/siswa/katalog')->assertOk();

    $student->forceFill(['archived_at' => now()])->save();
    $this->actingAs($student->fresh())->get('/siswa/katalog')->assertForbidden();
});

it('mengalihkan siswa dari halaman panel admin mana pun ke panel siswa', function () {
    $this->actingAs(User::factory()->create());

    foreach (['/admin', '/admin/meja', '/admin/ringkasan', '/admin/pengajuan', '/admin/aset', '/admin/katalog', '/admin/kategori', '/admin/lokasi', '/admin/pabrikan', '/admin/pengguna'] as $url) {
        $this->get($url)->assertRedirect('/siswa');
    }
});

it('mengalihkan petugas dari panel siswa ke panel admin', function (RoleName $role) {
    $this->actingAs(User::factory()->role($role)->create());

    foreach (['/siswa', '/siswa/katalog', '/siswa/pinjaman'] as $url) {
        $this->get($url)->assertRedirect('/admin');
    }
})->with([RoleName::Admin, RoleName::Toolman]);

it('mengarahkan tamu ke login dan tidak punya route registrasi', function () {
    $this->get('/admin/meja')->assertRedirect('/admin/login');
    $this->get('/siswa/katalog')->assertRedirect('/siswa/login');

    expect(collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'register')))->toBeEmpty();
});

it('membatasi halaman sesuai peran petugas', function (RoleName $role, array $allowed, array $denied) {
    $this->actingAs(User::factory()->role($role)->create());

    foreach ($allowed as $url) {
        $this->get($url)->assertOk();
    }

    foreach ($denied as $url) {
        $this->get($url)->assertForbidden();
    }
})->with([
    'toolman' => [RoleName::Toolman, ['/admin/meja', '/admin/pengajuan', '/admin/aset', '/admin/katalog', '/admin/kategori', '/admin/lokasi', '/admin/pabrikan', '/admin/pengguna'], ['/admin/ringkasan']],
    'admin' => [RoleName::Admin, ['/admin/meja', '/admin/ringkasan', '/admin/pengajuan', '/admin/aset', '/admin/pengguna'], []],
    'kaprog' => [RoleName::Kaprog, ['/admin/ringkasan', '/admin/aset', '/admin/pengguna', '/admin/profil'], ['/admin/meja', '/admin/pengajuan', '/admin/katalog', '/admin/kategori', '/admin/lokasi', '/admin/pabrikan']],
]);

it('menjadikan halaman kerja sebagai halaman awal tiap peran', function (RoleName $role, string $panel, string $target) {
    $this->actingAs(User::factory()->role($role)->create())->get("/{$panel}")->assertRedirect($target);
})->with([
    [RoleName::Toolman, 'admin', '/admin/meja'],
    [RoleName::Admin, 'admin', '/admin/meja'],
    [RoleName::Kaprog, 'admin', '/admin/ringkasan'],
    [RoleName::Student, 'siswa', '/siswa/katalog'],
    [RoleName::Teacher, 'siswa', '/siswa/katalog'],
    [RoleName::Kaprog, 'siswa', '/siswa/katalog'],
]);

it('hanya menampilkan transaksi milik siswa itu sendiri', function () {
    $asset = Asset::factory()->create();
    $mine = User::factory()->create();
    $other = User::factory()->create();
    $flow = app(BorrowingWorkflow::class);
    $a = $flow->request($mine, 'Tujuan saya', now()->addDay(), [$asset->catalog_item_id => 1]);
    $b = $flow->request($other, 'Rahasia orang lain', now()->addDay(), [$asset->catalog_item_id => 1]);

    $this->actingAs($mine)->get(PinjamanSaya::getUrl(panel: 'student'))
        ->assertOk()->assertSee('Tujuan saya')->assertSee($a->transaction_number)
        ->assertDontSee('Rahasia orang lain')->assertDontSee($b->transaction_number);

    expect($mine->can('view', $a))->toBeTrue()->and($mine->can('view', $b))->toBeFalse();
});

it('membatasi pembuatan akun: Toolman hanya siswa dan Guru, Kaprog dan siswa tidak bisa', function () {
    $accounts = app(AccountManager::class);
    $data = fn (RoleName $role) => [
        'role_id' => User::factory()->role($role)->create()->role_id,
        'name' => 'Baru', 'username' => fake()->unique()->userName(), 'password' => 'kata-sandi-baru',
        'class_name' => 'XI TKJ 1',
    ];
    $toolman = User::factory()->role(RoleName::Toolman)->create();

    expect($accounts->create($data(RoleName::Student), $toolman)->isStudent())->toBeTrue()
        ->and($accounts->create($data(RoleName::Teacher), $toolman)->isTeacher())->toBeTrue();

    foreach ([RoleName::Admin, RoleName::Toolman, RoleName::Kaprog] as $role) {
        expect(fn () => $accounts->create($data($role), $toolman))->toThrow(AuthorizationException::class);
    }

    foreach ([RoleName::Kaprog, RoleName::Student] as $role) {
        $actor = User::factory()->role($role)->create();
        expect(fn () => $accounts->create($data(RoleName::Student), $actor))->toThrow(AuthorizationException::class);
    }

    expect($toolman->can('update', User::factory()->create()))->toBeTrue();

    foreach ([RoleName::Admin, RoleName::Toolman, RoleName::Kaprog] as $role) {
        expect($toolman->can('update', User::factory()->role($role)->create()))->toBeFalse();
    }

    expect(json_encode(AuditLog::all()))->not->toContain('kata-sandi-baru');
});

it('membuat akun siswa lewat layar Toolman', function () {
    Filament::setCurrentPanel('admin');
    User::factory()->create();
    $this->actingAs(User::factory()->role(RoleName::Toolman)->create());

    Livewire::test(ManageUsers::class)
        ->callAction('create', [
            'name' => 'Siti', 'username' => 'Siti.XI', 'password' => 'kata-sandi-baru',
            'role_id' => Role::idFor(RoleName::Student), 'class_name' => 'XI TKJ 1',
        ])
        ->assertHasNoFormErrors();

    expect(User::firstWhere('username', 'siti.xi')?->isStudent())->toBeTrue();
});

it('tidak pernah mengizinkan hapus permanen', function () {
    $admin = User::factory()->role(RoleName::Admin)->create();

    foreach ([Asset::factory()->create(), $admin] as $model) {
        expect($admin->can('delete', $model))->toBeFalse();
    }

    expect($admin->can('delete', new Borrowing))->toBeFalse();
});

it('membatasi percobaan login per akun tanpa mengunci akun lain di IP yang sama', function () {
    $toolman = User::factory()->role(RoleName::Toolman)->create(['username' => 'toolman1']);

    foreach (range(1, 7) as $ignored) {
        masuk('admin', 'korban', 'salah');
    }
    masuk('admin', 'korban', 'salah')->assertNotified()->assertHasNoFormErrors();

    masuk('admin', 'toolman1')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($toolman);
});
