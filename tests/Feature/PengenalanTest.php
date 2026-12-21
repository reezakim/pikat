<?php

use App\Enums\RoleName;
use App\Filament\Student\Pages\ProfilSaya as ProfilSiswa;
use App\Filament\Support\Pengenalan;
use App\Models\User;
use App\Services\RuangDemo;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
 * Pengenalan siswa (P37): sambutan, ganti kata sandi, lalu tur petunjuk. Gerbangnya PIKAT_PENGENALAN (kosong = menyala).
 * Grup "pengenalan-mati" berjalan dengan PIKAT_PENGENALAN=false sejak aplikasi dibuat (tests/TestCase.php).
 */

const PENANDA_PENGENALAN = 'id="pikat-pengenalan-data"';
const ASET_PENGENALAN = '/build/assets/pikat-pengenalan-';
const MIGRASI_PENGENALAN = 'database/migrations/2026_12_19_000001_add_pengenalan_dilihat_at_to_users.php';

function siswaBaru(bool $wajibGanti = false): User
{
    $user = User::factory()->role(RoleName::Student)->create(['class_name' => 'Kelas Tes']);
    $user->forceFill(['must_change_password' => $wajibGanti])->save();

    return $user;
}

describe('gerbang menyala', function () {
    it('menyala bila PIKAT_PENGENALAN kosong atau tidak ada, mati hanya bila false', function (?string $nilai, bool $hasil) {
        $lama = getenv('PIKAT_PENGENALAN');
        $nilai === null ? putenv('PIKAT_PENGENALAN') : putenv("PIKAT_PENGENALAN={$nilai}");
        $_ENV['PIKAT_PENGENALAN'] = $_SERVER['PIKAT_PENGENALAN'] = $nilai;

        try {
            expect((require config_path('pikat.php'))['pengenalan'])->toBe($hasil);
        } finally {
            $lama === false ? putenv('PIKAT_PENGENALAN') : putenv("PIKAT_PENGENALAN={$lama}");
            unset($_ENV['PIKAT_PENGENALAN'], $_SERVER['PIKAT_PENGENALAN']);
        }
    })->with([['', true], [null, true], ['true', true], ['false', false]]);

    it('memuat sambutan dan tur untuk siswa baru, lalu tidak lagi setelah ditandai', function () {
        $siswa = siswaBaru();
        $this->actingAs($siswa);

        $html = $this->get('/siswa/katalog')->assertOk()
            ->assertSee(PENANDA_PENGENALAN, false)
            ->assertSee(ASET_PENGENALAN, false)
            ->assertSee('Selamat datang di PIKAT')
            ->assertSee('Mulai PIKAT')
            ->assertSee('Lewati')
            // Animasi alur dipakai ulang dari tur demo, tanpa simpul Kaprog dan tanpa kata "demo".
            ->assertSee('data-tur-alur', false)
            ->assertSee('Toolman menyetujui')
            ->assertSee('Diperiksa')
            ->assertDontSee('Kaprog menindaklanjuti')
            ->assertDontSee('pikat-tur-data', false)
            ->getContent();

        preg_match('/<div class="pikat-tur-sambutan" data-pengenalan-sambutan.*?<\/div>\s*<\/div>\s*<\/div>/s', $html, $sambutan);
        expect($sambutan[0] ?? '')->not->toBe('')->not->toContain('demo');

        // Tur: enam langkah, dengan label yang sama dengan aplikasi.
        preg_match('/<script type="application\/json" id="pikat-pengenalan-data">(.*?)<\/script>/s', $html, $json);
        $data = json_decode($json[1], true);
        expect(array_column($data['langkah'], 'judul'))->toBe([
            'Katalog', 'Tab Pinjam dan tab Minta', 'Keranjang', 'Pinjaman saya', 'Lonceng notifikasi', 'Menu profil',
        ])->and($data['gantiSandi'])->toBeFalse()->and($data['ulangBaru'])->toBeFalse();

        // Sasaran tiap langkah ada di beranda (label dan kelasnya).
        $this->get('/siswa/katalog')
            ->assertSee('class="pikat-saring"', false)
            ->assertSee("pilihTab('pinjam')", false)->assertSee("pilihTab('minta')", false)
            ->assertSee('pikat-keranjang', false)->assertSee('Keranjang kosong')
            ->assertSee('Pinjaman saya')
            ->assertSee('fi-topbar-database-notifications-btn', false)
            ->assertSee('fi-user-menu-trigger', false)
            ->assertSee('Profil saya')
            ->assertSee('Lihat pengenalan lagi')
            ->assertSee('/pengenalan/ulang', false);

        $this->post(route('pengenalan.tandai'))->assertNoContent();
        expect($siswa->fresh()->pengenalan_dilihat_at)->not->toBeNull();

        $this->actingAs($siswa->fresh())->get('/siswa/katalog')->assertOk()
            ->assertDontSee(PENANDA_PENGENALAN, false)
            ->assertDontSee(ASET_PENGENALAN, false)
            ->assertDontSee('Selamat datang di PIKAT')
            // Menu profil tetap ada untuk memutar ulang.
            ->assertSee('Lihat pengenalan lagi')
            ->assertSee('/pengenalan/ulang', false);
    });

    it('memuat pengenalan untuk siswa lama hasil impor yang belum pernah melihatnya', function () {
        $siswa = siswaBaru();
        expect($siswa->pengenalan_dilihat_at)->toBeNull();

        $this->actingAs($siswa)->get('/siswa/pinjaman')->assertOk()->assertSee(PENANDA_PENGENALAN, false);
    });

    it('menandai satu kali: request berikutnya tidak mengubah waktunya', function () {
        $this->freezeSecond();
        $siswa = siswaBaru();
        $this->actingAs($siswa)->post(route('pengenalan.tandai'))->assertNoContent();
        $pertama = $siswa->fresh()->pengenalan_dilihat_at;

        $this->travel(2)->days();
        $this->post(route('pengenalan.tandai'))->assertNoContent();

        expect($siswa->fresh()->pengenalan_dilihat_at->equalTo($pertama))->toBeTrue();
    });

    it('menampilkan sambutan di halaman ganti kata sandi dan tetap mengunci halaman lain', function () {
        $siswa = siswaBaru(wajibGanti: true);
        $this->actingAs($siswa);
        $profil = ProfilSiswa::getUrl(['action' => 'gantiSandi'], panel: 'student');

        foreach (['/siswa', '/siswa/katalog', '/siswa/pinjaman'] as $url) {
            $this->get($url)->assertRedirect($profil);
        }

        $html = $this->get($profil)->assertOk()
            ->assertSee('Ganti kata sandi dulu')
            ->assertSee(PENANDA_PENGENALAN, false)
            ->assertSee('Selamat datang di PIKAT')
            // Selama wajib ganti kata sandi, menu putar ulang tidak ditawarkan.
            ->assertDontSee('/pengenalan/ulang', false)
            // Jendela ganti kata sandi dibuka skrip setelah sambutan, bukan otomatis di bawahnya.
            ->assertDontSee('wire:init="mountDefaultActions"', false)
            ->getContent();

        preg_match('/id="pikat-pengenalan-data">(.*?)<\/script>/s', $html, $json);
        expect(json_decode($json[1], true)['gantiSandi'])->toBeTrue();

        // Tandai dilihat (Lewati): jendela kembali dibuka otomatis seperti biasa, kunci tetap.
        $this->post(route('pengenalan.tandai'))->assertNoContent();
        $this->actingAs($siswa->fresh())->get($profil)->assertOk()
            ->assertDontSee(PENANDA_PENGENALAN, false)
            ->assertSee('wire:init="mountDefaultActions"', false);
        $this->get('/siswa/katalog')->assertRedirect($profil);
    });

    it('mengarahkan ke beranda setelah kata sandi diganti, lalu tur berlanjut di sana', function () {
        $siswa = siswaBaru(wajibGanti: true);
        $this->actingAs($siswa);
        Filament::setCurrentPanel('student');

        Livewire::test(ProfilSiswa::class)
            ->callAction('gantiSandi', [
                'current_password' => 'kata-sandi-tes', 'password' => 'sandi-baru-sekali', 'password_confirmation' => 'sandi-baru-sekali',
            ])
            ->assertHasNoFormErrors()
            ->assertRedirect('/siswa/katalog');

        $baru = $siswa->fresh();
        expect($baru->must_change_password)->toBeFalse()->and($baru->pengenalan_dilihat_at)->toBeNull();

        $html = $this->actingAs($baru)->get('/siswa/katalog')->assertOk()->assertSee(PENANDA_PENGENALAN, false)->getContent();
        preg_match('/id="pikat-pengenalan-data">(.*?)<\/script>/s', $html, $json);
        expect(json_decode($json[1], true)['gantiSandi'])->toBeFalse();
    });

    it('tidak mengarahkan setelah ganti kata sandi bila pengenalan sudah dilihat', function () {
        $siswa = siswaBaru();
        $siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();
        $this->actingAs($siswa);
        Filament::setCurrentPanel('student');

        Livewire::test(ProfilSiswa::class)
            ->callAction('gantiSandi', [
                'current_password' => 'kata-sandi-tes', 'password' => 'sandi-baru-sekali', 'password_confirmation' => 'sandi-baru-sekali',
            ])
            ->assertHasNoFormErrors()
            ->assertNoRedirect();
    });

    it('tidak pernah memuat pengenalan untuk Toolman, Kaprog, dan Admin', function (RoleName $role, string $url) {
        $petugas = User::factory()->role($role)->create();
        $this->actingAs($petugas);

        $this->get($url)->assertOk()
            ->assertDontSee(PENANDA_PENGENALAN, false)
            ->assertDontSee(ASET_PENGENALAN, false)
            ->assertDontSee('Lihat pengenalan lagi');

        expect(Pengenalan::berhak($petugas))->toBeFalse();
        $this->post(route('pengenalan.tandai'))->assertForbidden();
        $this->post(route('pengenalan.ulang'))->assertForbidden();
        expect($petugas->fresh()->pengenalan_dilihat_at)->toBeNull();
    })->with([
        'toolman' => [RoleName::Toolman, '/admin/meja'],
        'kaprog' => [RoleName::Kaprog, '/admin/ringkasan'],
        'admin' => [RoleName::Admin, '/admin/meja'],
    ]);

    it('tidak memuat pengenalan untuk akun yang diarsipkan atau tamu', function () {
        $this->post('/pengenalan/tandai')->assertRedirect();
        expect(Pengenalan::berhak(User::factory()->role(RoleName::Student)->inactive()->create()))->toBeFalse();
        $this->get('/siswa/login')->assertOk()->assertDontSee(PENANDA_PENGENALAN, false);
    });

    it('memutar ulang dari menu profil tanpa mengubah pengenalan_dilihat_at', function () {
        $this->freezeSecond();
        $siswa = siswaBaru();
        $siswa->forceFill(['pengenalan_dilihat_at' => now()->subDays(3)])->save();
        $waktu = $siswa->fresh()->pengenalan_dilihat_at;
        $this->actingAs($siswa);

        $this->get('/siswa/katalog')->assertDontSee(PENANDA_PENGENALAN, false);

        $this->post(route('pengenalan.ulang'))->assertRedirect('/siswa/katalog');
        $html = $this->get('/siswa/katalog')->assertOk()->assertSee(PENANDA_PENGENALAN, false)->assertSee('Selamat datang di PIKAT')->getContent();
        preg_match('/id="pikat-pengenalan-data">(.*?)<\/script>/s', $html, $json);
        expect(json_decode($json[1], true)['ulangBaru'])->toBeTrue();

        // Halaman berikutnya selama pemutaran ulang: tetap dimuat, tapi tidak mulai dari awal lagi.
        $html = $this->get('/siswa/katalog')->assertSee(PENANDA_PENGENALAN, false)->getContent();
        preg_match('/id="pikat-pengenalan-data">(.*?)<\/script>/s', $html, $json);
        expect(json_decode($json[1], true)['ulangBaru'])->toBeFalse();

        $this->post(route('pengenalan.tandai'))->assertNoContent();
        expect($siswa->fresh()->pengenalan_dilihat_at->equalTo($waktu))->toBeTrue();
        $this->get('/siswa/katalog')->assertDontSee(PENANDA_PENGENALAN, false);
    });

    it('menolak pemutaran ulang lewat GET', function () {
        $this->actingAs(siswaBaru())->get('/pengenalan/ulang')->assertMethodNotAllowed();
    });

    it('menaikkan dan menurunkan migrasi tanpa mengubah data lain', function () {
        $siswa = siswaBaru();
        $siswa->forceFill(['pengenalan_dilihat_at' => now()])->save();
        $sebelum = DB::table('users')->where('id', $siswa->id)->first();

        Artisan::call('migrate:rollback', ['--path' => MIGRASI_PENGENALAN, '--force' => true]);
        expect(Schema::hasColumn('users', 'pengenalan_dilihat_at'))->toBeFalse();
        $tanpa = DB::table('users')->where('id', $siswa->id)->first();
        expect((array) $tanpa)->toBe(collect((array) $sebelum)->except('pengenalan_dilihat_at')->all());

        Artisan::call('migrate', ['--path' => MIGRASI_PENGENALAN, '--force' => true]);
        expect(Schema::hasColumn('users', 'pengenalan_dilihat_at'))->toBeTrue()
            ->and(DB::table('users')->where('id', $siswa->id)->value('pengenalan_dilihat_at'))->toBeNull()
            ->and(DB::table('users')->where('id', $siswa->id)->value('username'))->toBe($siswa->username);
    });
});

describe('akun ruang demo', function () {
    it('mendapat tur demo, tidak mendapat pengenalan', function () {
        $this->seed();
        $ruang = app(RuangDemo::class)->buat('10.0.0.1');
        $siswa = app(RuangDemo::class)->akun($ruang, 'siswa');
        $siswa->forceFill(['must_change_password' => false])->save();

        expect($siswa->pengenalan_dilihat_at)->toBeNull()->and(Pengenalan::berhak($siswa))->toBeFalse();

        $this->actingAs(User::withoutGlobalScopes()->findOrFail($siswa->id))->get('/siswa/katalog')->assertOk()
            ->assertSee('id="pikat-tur-data"', false)
            ->assertDontSee(PENANDA_PENGENALAN, false)
            ->assertDontSee('Lihat pengenalan lagi');
        $this->post(route('pengenalan.tandai'))->assertForbidden();
    });
})->group('ruang-demo');

describe('gerbang mati', function () {
    it('tidak memasang markup, aset, menu, rute, maupun query', function () {
        $siswa = siswaBaru();
        $this->actingAs($siswa);

        expect(Pengenalan::aktif())->toBeFalse()
            ->and(Route::has('pengenalan.tandai'))->toBeFalse()
            ->and(Route::has('pengenalan.ulang'))->toBeFalse();

        $this->get('/siswa/katalog')->assertOk()
            ->assertDontSee(PENANDA_PENGENALAN, false)
            ->assertDontSee(ASET_PENGENALAN, false)
            ->assertDontSee('data-pengenalan', false)
            ->assertDontSee('Lihat pengenalan lagi');
        $this->post('/pengenalan/tandai')->assertNotFound();
        $this->post('/pengenalan/ulang')->assertNotFound();

        $jumlah = 0;
        DB::listen(function () use (&$jumlah): void {
            $jumlah++;
        });
        expect(Pengenalan::render())->toBe('')->and($jumlah)->toBe(0);
    });

    it('membuka jendela ganti kata sandi otomatis seperti biasa', function () {
        $this->actingAs(siswaBaru(wajibGanti: true))
            ->get(ProfilSiswa::getUrl(['action' => 'gantiSandi'], panel: 'student'))->assertOk()
            ->assertSee('wire:init="mountDefaultActions"', false)
            ->assertDontSee(PENANDA_PENGENALAN, false);
    });
})->group('pengenalan-mati');
