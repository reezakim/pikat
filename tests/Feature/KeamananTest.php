<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Pages\Auth\Login;
use App\Filament\Student\Pages\Katalog;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\PeriksaHost;
use App\Models\Asset;
use App\Models\User;
use App\Services\AccountManager;
use App\Support\Keranjang;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

// Daftar host tepercaya disimpan statis oleh Symfony, jadi dikosongkan lagi setelah tiap tes.
afterEach(fn () => Request::setTrustedHosts([]));

/* Temuan 2: tanpa "Ingat saya" */

it('tidak menampilkan Ingat saya di kedua halaman login', function (string $path) {
    $this->get($path)->assertOk()->assertDontSee('Ingat saya')->assertDontSee('data.remember');
})->with(['/siswa/login', '/admin/login']);

it('tidak membuat cookie ingat saya walau nilainya dikirim paksa dari browser', function (string $pintu) {
    $user = User::factory()->role(RoleName::Toolman)->create(['username' => 'budi']);
    Filament::setCurrentPanel($pintu);

    Livewire::test(Login::class)
        ->fillForm(['username' => 'budi', 'password' => 'kata-sandi-tes'])
        ->set('data.remember', true)
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
    expect(Cookie::hasQueued(auth()->guard('web')->getRecallerName()))->toBeFalse()
        ->and($user->fresh()->remember_token)->toBeNull();
})->with(['student', 'admin']);

/* Temuan 3: unggahan sementara Livewire */

it('menolak unggahan sementara selain foto JPG, PNG, atau WebP sampai 5 MB', function (UploadedFile $berkas) {
    Storage::fake('tmp-for-tests');

    expect(fn () => (new FileUploadController)->validateAndStore([$berkas], 'tmp-for-tests'))->toThrow(ValidationException::class);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('tugas.pdf', 100, 'application/pdf'),
    'svg' => fn () => UploadedFile::fake()->create('gambar.svg', 10, 'image/svg+xml'),
    'gif' => fn () => UploadedFile::fake()->create('animasi.gif', 10, 'image/gif'),
    'zip' => fn () => UploadedFile::fake()->create('arsip.zip', 100, 'application/zip'),
    'jpg 6 MB' => fn () => UploadedFile::fake()->image('besar.jpg', 100, 100)->size(6000),
]);

it('menerima foto JPG, PNG, dan WebP sampai 5 MB sebagai unggahan sementara', function (UploadedFile $berkas) {
    Storage::fake('tmp-for-tests');

    expect((new FileUploadController)->validateAndStore([$berkas], 'tmp-for-tests'))->toHaveCount(1);
})->with([
    'jpg' => fn () => UploadedFile::fake()->image('foto.jpg', 100, 100),
    'png' => fn () => UploadedFile::fake()->image('foto.png', 100, 100),
    'webp' => fn () => UploadedFile::fake()->create('foto.webp', 100, 'image/webp'),
    'jpg 5 MB' => fn () => UploadedFile::fake()->image('pas.jpg', 100, 100)->size(5120),
]);

it('membatasi unggahan sementara 10 kali per menit per akun', function () {
    Storage::fake('tmp-for-tests');
    $this->actingAs(User::factory()->create());
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

    foreach (range(1, 10) as $ke) {
        $this->post($url, ['files' => [UploadedFile::fake()->image("foto{$ke}.jpg", 50, 50)]])->assertOk();
    }

    $this->post($url, ['files' => [UploadedFile::fake()->image('foto11.jpg', 50, 50)]])->assertTooManyRequests();
    expect(config('livewire.temporary_file_upload.max_upload_time'))->toBe(5);
});

/* Temuan 4: akun seeder */

it('mewajibkan kelima akun seeder mengganti kata sandi saat pertama masuk', function () {
    $this->seed();

    $akun = User::whereIn('username', ['admin', 'toolman', 'kaprog', 'guru', 'siswa'])->get();
    expect($akun)->toHaveCount(5)
        ->and($akun->pluck('must_change_password')->all())->each->toBeTrue();
});

/* Temuan 7: kata sandi Admin sendiri */

it('menyembunyikan kata sandi akun sendiri di Pengguna dan mengarahkan ke Profil saya', function () {
    User::factory()->create();
    $admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Admin Lama']);
    $lain = User::factory()->role(RoleName::Admin)->create();
    $sandiLama = $admin->password;
    Filament::setCurrentPanel('admin');
    $this->actingAs($admin);

    Livewire::test(ManageUsers::class)
        ->mountAction(TestAction::make('edit')->table($admin))
        ->assertFormFieldHidden('password')
        ->assertSchemaComponentVisible('sandiSendiri');
    Livewire::test(ManageUsers::class)
        ->mountAction(TestAction::make('edit')->table($lain))
        ->assertFormFieldVisible('password')
        ->assertSchemaComponentHidden('sandiSendiri');

    // Isian tersembunyi tidak ikut disimpan, jadi nama berubah tetapi kata sandi tidak.
    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($admin), ['name' => 'Admin Baru', 'password' => 'sandi-baru-panjang'])
        ->assertHasNoFormErrors();
    expect($admin->fresh())->name->toBe('Admin Baru')->password->toBe($sandiLama)->must_change_password->toBeFalse();

    // Akun Admin lain tetap bisa disetel ulang, dan wajib ganti saat masuk.
    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($lain), ['password' => 'sandi-setel-ulang'])
        ->assertHasNoFormErrors();
    expect($lain->fresh()->must_change_password)->toBeTrue();

    expect(fn () => app(AccountManager::class)->update($admin, ['password' => 'sandi-baru-panjang'], $admin))
        ->toThrow(WorkflowException::class, AccountManager::OWN_PASSWORD);
});

/* Temuan 8: keranjang */

it('mengunci keranjang dari browser', function (string $properti) {
    Filament::setCurrentPanel('student');
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(Katalog::class)->set($properti, [1 => 1]))->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['keranjang', 'keranjangMinta']);

it('membaca keranjang hanya dari id angka dengan jumlah bulat mulai dari 1', function () {
    expect(Keranjang::bersihkan(['abc' => 1, '5' => 9, 7 => 'x', 8 => 0, 9 => -2, 10 => 1.5, 11 => '2', '-3' => 1, '1e3' => 1, '99999999999999999999' => 1, '' => 1]))
        ->toBe([5 => 9])
        // Isi sesi sebelum P41 selalu berjumlah 1.
        ->and(Keranjang::bersihkan([5 => 1, 7 => 1]))->toBe([5 => 1, 7 => 1])
        ->and(Keranjang::bersihkan(array_fill_keys(range(1, 30), 1)))->toHaveCount(Keranjang::MAKS_BARANG)
        ->and(array_sum(Keranjang::bersihkan([1 => 15, 2 => 15])))->toBe(Keranjang::MAKS_BARANG)
        ->and(Keranjang::bersihkan([1 => PHP_INT_MAX]))->toBe([1 => Keranjang::MAKS_BARANG]);
});

it('menolak unit ke-21 di keranjang', function () {
    Filament::setCurrentPanel('student');
    $this->actingAs(User::factory()->create());
    $barang = Asset::factory()->count(Keranjang::MAKS_BARANG + 1)->create()->pluck('catalog_item_id');
    $halaman = Livewire::test(Katalog::class);

    foreach ($barang->take(Keranjang::MAKS_BARANG) as $id) {
        $halaman->call('tambah', $id);
    }

    $halaman->assertCount('keranjang', Keranjang::MAKS_BARANG)
        ->call('tambah', $barang->last())
        ->assertCount('keranjang', Keranjang::MAKS_BARANG)
        ->assertNotified('Keranjang penuh');
});

/* Temuan 10: header keamanan */

it('mengirim header keamanan di semua respons', function (string $path) {
    $this->get($path)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Strict-Transport-Security');
})->with(['/siswa/login', '/admin/login', '/up', '/halaman-tidak-ada']);

it('mengirim HSTS hanya di production lewat HTTPS', function () {
    $hsts = fn (string $url): ?string => app(HeaderKeamanan::class)
        ->handle(Request::create($url), fn () => new Response('ok'))
        ->headers->get('Strict-Transport-Security');

    expect($hsts('https://pikat.contoh.sch.id/siswa/login'))->toBeNull();

    $this->app['env'] = 'production';

    try {
        expect($hsts('http://192.168.10.5:8081/siswa/login'))->toBeNull()
            ->and($hsts('https://pikat.contoh.sch.id/siswa/login'))->toBe('max-age=31536000');
    } finally {
        $this->app['env'] = 'testing';
    }
});

/* Temuan 12: host tepercaya */

it('menolak host selain host APP_URL dan localhost', function () {
    // Laravel melewati pemeriksaan host saat tes, jadi di sini diaktifkan seperti di server.
    $this->app->bind(TrustHosts::class, fn ($app) => new class($app) extends PeriksaHost
    {
        protected function shouldSpecifyTrustedHosts()
        {
            return true;
        }
    });
    config(['app.url' => 'https://pikat.contoh.sch.id']);
    expect(app(Kernel::class)->hasMiddleware(TrustHosts::class))->toBeTrue();

    $this->get('https://pikat.contoh.sch.id/siswa/login')->assertOk();
    $this->get('https://lab.pikat.contoh.sch.id/siswa/login')->assertOk();
    $this->get('http://localhost/up')->assertOk();

    foreach (['http://jahat.contoh/siswa/login', 'http://pikat.contoh.sch.id.jahat.contoh/siswa/login', 'http://localhost.jahat.contoh/up'] as $url) {
        $this->get($url)->assertBadRequest();
    }
});

it('memasang pemeriksa host yang menolak sejak awal', function () {
    expect(app(TrustHosts::class))->toBeInstanceOf(PeriksaHost::class);
});
