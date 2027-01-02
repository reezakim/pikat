<?php

use App\Console\Commands\ResetBersih;
use App\Enums\RoleName;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountManager;
use App\Services\FreshReset;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

const HOST_RESET = 'pikat.contoh';

/** @return list<string> */
function tabelDihapus(): array
{
    return array_merge(...array_values(FreshReset::DELETED));
}

/** Isi semua tabel yang terdaftar. */
function isiDatabase(): array
{
    return collect([...FreshReset::KEPT, ...tabelDihapus(), ...FreshReset::TEMPORARY])
        ->mapWithKeys(fn (string $tabel): array => [$tabel => DB::table($tabel)->orderByRaw('1')->get()->toJson()])->all();
}

beforeEach(function () {
    config(['app.url' => 'https://'.HOST_RESET.':8443/']);
    Storage::fake('local');
    Storage::fake('public');

    $this->seed();
    $this->artisan('pikat:demo-reset --force')->assertSuccessful();

    $this->admin = User::firstWhere('username', 'admin');
    $this->toolman = User::firstWhere('username', 'toolman');
    $this->kaprog = User::firstWhere('username', 'kaprog');
    $this->siswa = User::firstWhere('username', 'siswa');

    // Transaksi contoh dari demo-reset sudah mengisi pemeriksaan, sanksi, tambah waktu, dan tindak lanjut.
    DB::table('borrowing_components')->insert([
        'borrowing_item_id' => DB::table('borrowing_items')->min('id'), 'component_name_snapshot' => 'Adaptor', 'required_quantity' => 1, 'issued_quantity' => 1,
    ]);
    $unit = Asset::firstWhere('inventory_number', 'DEMO-007');
    DB::table('follow_up_messages')->insert([
        'follow_up_id' => DB::table('follow_ups')->value('id'), 'sender_id' => $this->kaprog->id, 'body' => 'tes', 'created_at' => now(),
    ]);
    DB::table('follow_up_photos')->insert(['follow_up_id' => DB::table('follow_ups')->value('id'), 'path' => 'kerusakan/tes.jpg']);
    Storage::disk('local')->put('kerusakan/tes.jpg', 'x');
    DB::table('photos')->insert(['disk' => 'public', 'path' => 'photos/tes.jpg', 'catalog_item_id' => $unit->catalog_item_id, 'uploaded_by' => $this->toolman->id]);
    DB::table('catalog_items')->where('id', $unit->catalog_item_id)->update(['photo_id' => DB::table('photos')->value('id')]);
    DB::table('sessions')->insert(['id' => 'sesi-tes', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => 0]);
    DB::table('scanner_sessions')->insert([
        'user_id' => $this->admin->id, 'token_hash' => str_repeat('b', 64), 'channel_key' => str_repeat('c', 48), 'expires_at' => now()->addHours(8),
    ]);
    DB::table('cache')->insert(['key' => 'kunci', 'value' => 'x', 'expiration' => 0]);
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'tes', 'notifiable_type' => User::class, 'notifiable_id' => $this->kaprog->id, 'data' => '{}',
    ]);
    // Milik Admin, yang akunnya dipertahankan: langganannya tetap harus hilang.
    DB::table('push_subscriptions')->insert([
        'user_id' => $this->admin->id, 'perangkat' => (string) Str::uuid(), 'endpoint' => 'https://fcm.googleapis.com/tes', 'endpoint_hash' => str_repeat('a', 64),
        'p256dh' => 'x', 'auth' => 'x', 'nama_perangkat' => 'Android, Chrome',
    ]);
    DB::table('jobs')->insert(['queue' => 'push', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]);
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'push', 'payload' => '{}', 'exception' => '']);
    DB::table('rekap_penanda_tangan')->insert(['peran' => 'waka_sarpras', 'nama' => 'Budi Karangan']);
    DB::table('cache_locks')->insert(['key' => 'kunci', 'owner' => 'x', 'expiration' => 0]);

    foreach ([$this->admin, $this->siswa] as $akun) {
        $akun->forceFill(['avatar_path' => "avatars/{$akun->id}-tes.jpg"])->save();
        Storage::disk(AccountManager::AVATAR_DISK)->put($akun->avatar_path, 'x');
    }
    Storage::disk('public')->put('photos/tes.jpg', 'x');

    $this->reset = fn (array $opsi = []) => $this->artisan('pikat:reset-bersih', $opsi);
    $this->yakin = fn (array $opsi = []) => ($this->reset)(['--yakin' => true, '--konfirmasi-host' => HOST_RESET, ...$opsi]);
});

it('mendaftarkan setiap tabel di tepat satu daftar', function () {
    $terdaftar = [...FreshReset::KEPT, ...tabelDihapus(), ...FreshReset::TEMPORARY];
    $tabel = collect(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'"))->pluck('tablename')->all();

    expect($terdaftar)->toEqualCanonicalizing($tabel)
        ->and(count($terdaftar))->toBe(count(array_unique($terdaftar)));
});

it('mengisi semua tabel yang dihapus, supaya tes di bawah tidak lulus kosong', function () {
    foreach ([...tabelDihapus(), ...FreshReset::TEMPORARY] as $tabel) {
        expect(DB::table($tabel)->count())->toBeGreaterThan(0, $tabel);
    }
});

it('menyisakan hanya Admin dan mengosongkan semua data operasional', function () {
    $nonaktif = User::factory()->role(RoleName::Admin)->inactive()->create(['username' => 'admin.lama']);
    $this->admin->forceFill(['must_change_password' => true])->save();
    $admin = DB::table('users')->whereIn('id', [$this->admin->id, $nonaktif->id])->orderBy('id')->get();
    $peran = DB::table('roles')->orderBy('id')->get();
    $migrasi = DB::table('migrations')->count();

    ($this->reset)()->expectsQuestion(ResetBersih::QUESTION, HOST_RESET)
        ->expectsOutputToContain('pg_dump')->expectsOutputToContain('2 akun Admin tersisa')->assertSuccessful();

    expect(DB::table('users')->orderBy('id')->get())->toEqual($admin)
        ->and(DB::table('roles')->orderBy('id')->get())->toEqual($peran)
        ->and(DB::table('migrations')->count())->toBe($migrasi)->toBeGreaterThan(0);

    foreach ([...array_diff(tabelDihapus(), ['audit_logs']), ...FreshReset::TEMPORARY] as $tabel) {
        expect(DB::table($tabel)->count())->toBe(0, $tabel);
    }
});

it('mengembalikan nomor urut ke 1 tanpa menyentuh nomor urut akun', function () {
    $urutan = fn (string $tabel): object => DB::selectOne('SELECT last_value, is_called FROM '.DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS nama', [$tabel, 'id'])->nama);
    $akun = $urutan('users');

    ($this->yakin)()->assertSuccessful();

    // notifications memakai UUID, jadi tidak punya nomor urut.
    foreach (array_diff(tabelDihapus(), ['audit_logs', 'notifications']) as $tabel) {
        expect($urutan($tabel))->toEqual((object) ['last_value' => 1, 'is_called' => false], $tabel);
    }
    expect(Category::factory()->create()->id)->toBe(1)->and($urutan('users'))->toEqual($akun);
});

it('mempertahankan aset dan katalog dengan --simpan-aset', function () {
    $tabel = array_diff(FreshReset::DELETED[FreshReset::ASSETS], ['photos']);
    $sebelum = collect($tabel)->mapWithKeys(fn (string $nama): array => [$nama => DB::table($nama)->orderBy('id')->get()])->all();

    ($this->yakin)(['--simpan-aset' => true])->assertSuccessful();

    foreach ($sebelum as $nama => $isi) {
        expect($isi)->not->toBeEmpty($nama)->and(DB::table($nama)->orderBy('id')->get())->toEqual($isi, $nama);
    }
    foreach (FreshReset::DELETED as $kelompok => $daftar) {
        foreach ($kelompok === FreshReset::ASSETS ? [] : array_diff($daftar, ['audit_logs']) as $nama) {
            expect(DB::table($nama)->count())->toBe(0, $nama);
        }
    }

    // Fotonya tetap, pengunggah yang dihapus dialihkan ke Admin.
    expect(DB::table('photos')->sole()->uploaded_by)->toBe($this->admin->id)->and(User::pluck('username')->all())->toBe(['admin']);
    Storage::disk('public')->assertExists('photos/tes.jpg');
    // Foto kerusakan ikut kasusnya, bukan ikut aset.
    Storage::disk('local')->assertMissing('kerusakan/tes.jpg');
});

it('memperingatkan unit yang masih dipinjam bila aset dipertahankan', function () {
    Asset::firstWhere('inventory_number', 'DEMO-015')->update(['operational_status' => 'borrowed']);

    ($this->yakin)(['--simpan-aset' => true])->expectsOutputToContain('3 unit berstatus Sedang dipinjam')->assertSuccessful();
    expect(Asset::firstWhere('inventory_number', 'DEMO-015')->operational_status->value)->toBe('borrowed');
});

it('menolak production tanpa izin tanpa mengubah data', function (array $opsi) {
    $sebelum = isiDatabase();
    $this->app['env'] = 'production';

    ($this->yakin)($opsi)->expectsOutputToContain('--izinkan-produksi')->assertFailed();
    expect(isiDatabase())->toBe($sebelum);
})->with(['sungguhan' => [[]], 'dry-run' => [['--dry-run' => true]]]);

it('berjalan di production bila diizinkan', function () {
    $this->app['env'] = 'production';

    ($this->yakin)(['--izinkan-produksi' => true])->assertSuccessful();
    expect(User::count())->toBe(1);
});

it('membatalkan bila host yang diketik salah', function (string $ketikan) {
    $sebelum = isiDatabase();

    ($this->reset)()->expectsQuestion(ResetBersih::QUESTION, $ketikan)->expectsOutputToContain('host tidak cocok')->assertFailed();
    expect(isiDatabase())->toBe($sebelum);
})->with(['salah.contoh', 'PIKAT.contoh', 'pikat.contoh:8443', 'https://pikat.contoh', '']);

it('menolak tanpa pertanyaan bila konfirmasinya tidak lengkap', function (array $opsi) {
    $sebelum = isiDatabase();

    ($this->reset)($opsi)->expectsOutputToContain('--konfirmasi-host')->assertFailed();
    expect(isiDatabase())->toBe($sebelum);
})->with([
    'non-interaktif saja' => [['--no-interaction' => true]],
    'non-interaktif tanpa host' => [['--no-interaction' => true, '--yakin' => true]],
    'non-interaktif tanpa yakin' => [['--no-interaction' => true, '--konfirmasi-host' => HOST_RESET]],
    'non-interaktif host salah' => [['--no-interaction' => true, '--yakin' => true, '--konfirmasi-host' => 'salah.contoh']],
    'yakin tanpa host' => [['--yakin' => true]],
    'yakin host salah' => [['--yakin' => true, '--konfirmasi-host' => 'salah.contoh']],
]);

it('berjalan non-interaktif bila konfirmasinya lengkap', function () {
    ($this->yakin)(['--no-interaction' => true])->assertSuccessful();
    expect(User::count())->toBe(1);
});

it('menolak bila APP_URL tidak punya host', function () {
    config(['app.url' => 'bukan-alamat']);
    ($this->yakin)(['--konfirmasi-host' => ''])->expectsOutputToContain('APP_URL')->assertFailed();
    expect(User::count())->toBe(5);
});

it('tidak mengubah apa pun saat dry-run dan menampilkan hitungan', function () {
    $sebelum = isiDatabase();
    $pinjaman = DB::table('borrowings')->count();

    ($this->reset)(['--dry-run' => true])
        ->expectsOutputToContain('Host APP_URL: '.HOST_RESET)->expectsOutputToContain('pikat_test')
        ->expectsOutputToContain("borrowings: {$pinjaman}")->expectsOutputToContain('users: 4')
        ->expectsOutputToContain('Tidak ada yang diubah')->assertSuccessful();

    expect(isiDatabase())->toBe($sebelum);
    Storage::disk('public')->assertExists('photos/tes.jpg');
});

it('membatalkan semuanya bila gagal di tengah', function () {
    $sebelum = isiDatabase();
    DB::listen(function ($kueri): void {
        if (str_starts_with($kueri->sql, 'delete from "users"')) {
            throw new RuntimeException('gagal buatan');
        }
    });

    ($this->yakin)()->expectsOutputToContain('semuanya dibatalkan')->assertFailed();

    expect(isiDatabase())->toBe($sebelum);
    Storage::disk('public')->assertExists('photos/tes.jpg');
    Storage::disk('local')->assertExists($this->siswa->avatar_path);
});

it('menolak bila CASCADE akan menjalar ke tabel yang dipertahankan', function () {
    DB::statement('ALTER TABLE users ADD COLUMN foto_uji bigint NULL REFERENCES photos (id)');
    $sebelum = isiDatabase();

    ($this->yakin)()->expectsOutputToContain('merujuk tabel yang dihapus (users)')->assertFailed();
    expect(isiDatabase())->toBe($sebelum);
});

it('menolak bila tidak ada Admin aktif', function (string $keadaan) {
    $this->admin->forceFill($keadaan === 'nonaktif' ? ['archived_at' => now()] : ['role_id' => Role::idFor(RoleName::Toolman)])->save();
    $sebelum = isiDatabase();

    ($this->yakin)()->expectsOutputToContain('tidak ada Admin aktif')->assertFailed();
    expect(isiDatabase())->toBe($sebelum);
})->with(['tidak ada Admin', 'nonaktif']);

it('menghapus berkas milik data yang dihapus dan mempertahankan milik Admin', function () {
    ($this->yakin)()->assertSuccessful();

    Storage::disk('local')->assertMissing($this->siswa->avatar_path);
    Storage::disk('public')->assertMissing('photos/tes.jpg');
    Storage::disk('local')->assertMissing('kerusakan/tes.jpg');
    Storage::disk('local')->assertExists($this->admin->avatar_path);
});

it('tidak membatalkan hasil bila berkas gagal dihapus', function (bool $melempar) {
    $disk = Mockery::mock(Filesystem::class);
    $hapus = $disk->shouldReceive('delete')->twice();
    $melempar ? $hapus->andThrow(new RuntimeException('disk mati')) : $hapus->andReturnFalse();
    Storage::set('local', $disk);

    ($this->yakin)()->expectsOutputToContain('2 berkas unggahan gagal dihapus')->assertSuccessful();

    expect(User::pluck('username')->all())->toBe(['admin'])->and(DB::table('borrowings')->count())->toBe(0);
})->with(['melempar galat' => [true], 'mengembalikan false' => [false]]);

it('menulis satu baris audit tanpa data pribadi', function () {
    ($this->yakin)()->assertSuccessful();

    $log = AuditLog::sole();
    expect($log->action)->toBe('reset-bersih dijalankan')->and($log->user_id)->toBeNull()
        ->and(array_keys($log->after_data))->toEqualCanonicalizing(['actor', 'simpan_aset', 'deleted', 'admins'])
        ->and($log->after_data['deleted'][FreshReset::USERS])->toBe(4)
        ->and(json_encode($log->toArray()))->not->toContain($this->siswa->name)->not->toContain('password');
});

it('tidak mencetak sandi, hash, atau data siswa', function () {
    ($this->yakin)()
        ->doesntExpectOutputToContain($this->siswa->name)->doesntExpectOutputToContain($this->siswa->password)
        ->doesntExpectOutputToContain($this->admin->password)->assertSuccessful();
});

it('tidak dijadwalkan dan tidak dirujuk panel atau HTTP', function () {
    $berkas = Finder::create()->files()->name('*.php')
        ->in([app_path('Filament'), app_path('Http'), app_path('Providers'), base_path('routes'), resource_path('views')])
        ->append([base_path('bootstrap/app.php')]);

    foreach ($berkas as $satu) {
        expect(file_get_contents((string) $satu))->not->toContain('reset-bersih')->not->toContain('FreshReset')->not->toContain('ResetBersih');
    }
});
