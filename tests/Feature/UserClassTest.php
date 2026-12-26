<?php

use App\Enums\RoleName;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountManager;
use App\Services\StudentImport;
use App\Support\CsvSiswa;
use App\Support\Kelas;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Role::firstOrCreate(['name' => RoleName::Student], ['description' => 'Siswa']);
    $this->admin = User::factory()->role(RoleName::Admin)->create(['name' => 'Zz Admin', 'username' => 'zz.admin']);
    $this->siswa = fn (string $nama, ?string $kelas, array $data = []): User => User::factory()
        ->create(['name' => $nama, 'username' => strtolower(str_replace(' ', '.', $nama)), 'class_name' => $kelas, ...$data]);
    $this->halaman = fn () => Livewire::test(ManageUsers::class)->set('tableRecordsPerPage', 50);
    $this->nama = fn ($halaman): array => $halaman->instance()->getTableRecords()->pluck('name')->all();
    $this->kelas = fn (User $user): array => array_values(DB::table('users')->where('id', $user->id)
        ->get(['tingkat', 'jurusan', 'rombel'])->map(fn (stdClass $baris): array => (array) $baris)->sole());
});

it('membaca variasi penulisan kelas', function (string $teks, int $tingkat, string $jurusan, ?string $rombel) {
    expect(Kelas::baca($teks))->not->toBeNull()
        ->tingkat->toBe($tingkat)->jurusan->toBe($jurusan)->rombel->toBe($rombel);
})->with([
    ['X TKJ 1', 10, 'TKJ', '1'],
    ['XI TKJ 1', 11, 'TKJ', '1'],
    ['XII TKJ 3', 12, 'TKJ', '3'],
    ['10 TKJ 1', 10, 'TKJ', '1'],
    ['11 TKJ 2', 11, 'TKJ', '2'],
    ['12 TKJ 3', 12, 'TKJ', '3'],
    ['xi tkj 1', 11, 'TKJ', '1'],
    ['Xi Tkj 1', 11, 'TKJ', '1'],
    ['  XI   TKJ    1  ', 11, 'TKJ', '1'],
    ["XI\tTKJ\u{00A0}1", 11, 'TKJ', '1'],
    ['XI-TKJ-1', 11, 'TKJ', '1'],
    ['XI–TKJ–1', 11, 'TKJ', '1'],
    ['XI.TKJ.1', 11, 'TKJ', '1'],
    ['XI/TKJ/1', 11, 'TKJ', '1'],
    ['XI_TKJ_1', 11, 'TKJ', '1'],
    ['XI TKJ1', 11, 'TKJ', '1'],
    ['11TKJ1', 11, 'TKJ', '1'],
    ['XI TKJ 01', 11, 'TKJ', '1'],
    ['XI TKJ 10', 11, 'TKJ', '10'],
    ['XI TKJ A', 11, 'TKJ', 'A'],
    ['Kelas XI TKJ 1', 11, 'TKJ', '1'],
    ['XI TKJ', 11, 'TKJ', null],
    ['X RPL 2', 10, 'RPL', '2'],
]);

it('tidak menebak kelas yang tidak bisa dibaca dengan pasti', function (?string $teks) {
    expect(Kelas::baca($teks))->toBeNull();
})->with([
    [null], [''], ['   '], ['Kelas Demo'], ['Kelas A'], ['XII'], ['12'], ['XI 1'], ['TKJ 1'], ['IX TKJ 1'], ['XIII TKJ 1'],
    ['13 TKJ 1'], ['9 TKJ 1'], ['100 TKJ 1'], ['XIPA 1'], ['XITKJ1'], ['XI TKJ 0'], ['XI TKJ 123'], ['XI TKJ I'], ['XI TKJ II'],
    ['XI TKJ PINDAHAN'], ['XI TKJ 1 2'], ['XI TKJ 1 lulus'],
    'bukan UTF-8' => ["XI TKJ 1\xB1"], 'sangat panjang' => [str_repeat('X', 255)],
]);

it('mengisi kolom kelas saat akun dibuat, diubah, dan dikosongkan', function () {
    $akun = app(AccountManager::class)->create([
        'name' => 'Siswa Baru', 'username' => 'siswa.baru', 'password' => 'kata-sandi-baru',
        'role_id' => Role::idFor(RoleName::Student), 'class_name' => ' xi  tkj 1 ',
    ], $this->admin);

    expect(($this->kelas)($akun))->toBe([11, 'TKJ', '1'])->and($akun->fresh()->class_name)->toBe('xi  tkj 1');

    app(AccountManager::class)->update($akun, ['class_name' => '12 TKJ 2'], $this->admin);
    expect(($this->kelas)($akun))->toBe([12, 'TKJ', '2']);

    // Kelas lama tidak boleh tertinggal saat kelas barunya tidak terbaca.
    app(AccountManager::class)->update($akun, ['class_name' => 'Kelas Demo'], $this->admin);
    expect(($this->kelas)($akun))->toBe([null, null, null])->and($akun->fresh()->hasUntidyClass())->toBeTrue();
});

it('tidak menerima kolom turunan dari luar', function () {
    $akun = ($this->siswa)('Siswa Satu', 'X TKJ 1');

    app(AccountManager::class)->update($akun, ['tingkat' => 12, 'jurusan' => 'RPL', 'rombel' => '9'], $this->admin);

    expect(($this->kelas)($akun))->toBe([10, 'TKJ', '1']);
});

it('mengisi kolom kelas lewat formulir Pengguna dan menampilkan hasil bacanya', function () {
    $this->actingAs($this->admin);
    $akun = ($this->siswa)('Siswa Satu', 'Kelas Demo');
    $ubah = TestAction::make('edit')->table($akun);

    Livewire::test(ManageUsers::class)
        ->mountAction($ubah)
        ->assertMountedActionModalSee('Tulis seperti XI TKJ 1')
        ->set('mountedActions.0.data.class_name', '11 TKJ 2')
        ->assertMountedActionModalSee('Terbaca: tingkat 11, TKJ 2.')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(($this->kelas)($akun))->toBe([11, 'TKJ', '2']);
});

it('mengisi kolom kelas lewat impor siswa, dan kelas yang tidak terbaca tidak menggagalkan impor', function () {
    $impor = app(StudentImport::class);
    $impor->commit($impor->plan(CsvSiswa::baca(
        "nama_lengkap,kelas,nis\nSiswa Satu,XII TKJ 3,101\nSiswa Dua,10 tkj 1,102\nSiswa Tiga,Kelas Lain,103\n",
    )), 'tes');

    $hasil = fn (string $nis): array => ($this->kelas)(User::firstWhere('username', $nis));
    expect($hasil('101'))->toBe([12, 'TKJ', '3'])
        ->and($hasil('102'))->toBe([10, 'TKJ', '1'])
        ->and($hasil('103'))->toBe([null, null, null])
        ->and(User::firstWhere('username', '102')->class_name)->toBe('10 tkj 1');
});

it('migrasi mengisi data lama tanpa mengubah kolom lain', function () {
    $lama = [
        ['XI TKJ 1', [11, 'TKJ', '1']],
        ['  xii   tkj 2 ', [12, 'TKJ', '2']],
        ['10 TKJ 3', [10, 'TKJ', '3']],
        ['Kelas Demo', [null, null, null]],
        [str_repeat('é', 255), [null, null, null]],
        ['', [null, null, null]],
        [null, [null, null, null]],
    ];
    $akun = [];

    foreach ($lama as $nomor => [$teks]) {
        $akun[$nomor] = ($this->siswa)("Siswa {$nomor}", null);
        DB::table('users')->where('id', $akun[$nomor]->id)->update(['class_name' => $teks, 'updated_at' => '2026-01-01 00:00:00']);
    }

    $migrasi = require database_path('migrations/2026_12_01_000010_add_class_columns_to_users_table.php');
    $migrasi->down();
    expect(Schema::hasColumns('users', ['tingkat']))->toBeFalse();
    $sebelum = DB::table('users')->orderBy('id')->get();
    $migrasi->up();

    foreach ($lama as $nomor => [, $harapan]) {
        expect(($this->kelas)($akun[$nomor]))->toBe($harapan);
    }

    $sesudah = DB::table('users')->orderBy('id')->get()->map(fn (stdClass $baris) => (object) collect((array) $baris)->except(['tingkat', 'jurusan', 'rombel'])->all());
    expect($sesudah)->toEqual($sebelum);
});

it('mengurutkan peran, tingkat, jurusan, rombel, lalu nama', function () {
    $this->actingAs($this->admin);
    User::factory()->role(RoleName::Kaprog)->create(['name' => 'Aa Kaprog']);
    User::factory()->role(RoleName::Toolman)->create(['name' => 'Aa Toolman']);
    ($this->siswa)('Aa Belum', 'Kelas Demo');
    ($this->siswa)('Aa Duabelas', 'XII TKJ 1');
    ($this->siswa)('Aa Rombel Sepuluh', 'XI TKJ 10');
    ($this->siswa)('Bb Rombel Dua', '11 TKJ 2');
    ($this->siswa)('Bb Nama', 'XI TKJ 1');
    ($this->siswa)('Aa Nama', 'xi tkj 1');
    ($this->siswa)('Zz Rpl', 'XI RPL 5');
    ($this->siswa)('Zz Sepuluh', 'X TKJ 3');

    // Nama sengaja berlawanan dengan urutan kelas.
    $siswa = ['Zz Sepuluh', 'Zz Rpl', 'Aa Nama', 'Bb Nama', 'Bb Rombel Dua', 'Aa Rombel Sepuluh', 'Aa Duabelas'];
    $halaman = ($this->halaman)();
    expect(($this->nama)($halaman))->toBe([...$siswa, 'Aa Belum', 'Aa Toolman', 'Aa Kaprog', 'Zz Admin']);

    $halaman->call('sortTable', 'class_name');
    expect(array_slice(($this->nama)($halaman), 0, 7))->toBe($siswa);

    // Menurun: rombel dan jurusan ikut dibalik, kelas belum rapi tetap di bawah kelas yang terbaca.
    $halaman->call('sortTable', 'class_name');
    expect(array_slice(($this->nama)($halaman), 0, 7))
        ->toBe(['Aa Duabelas', 'Aa Rombel Sepuluh', 'Bb Rombel Dua', 'Aa Nama', 'Bb Nama', 'Zz Rpl', 'Zz Sepuluh']);
});

it('menyaring tingkat, jurusan, dan rombel, tunggal maupun gabungan', function (array $saring, array $tampil) {
    $this->actingAs($this->admin);
    ($this->siswa)('A', 'X TKJ 1');
    ($this->siswa)('B', '10 tkj 2');
    ($this->siswa)('C', 'XI TKJ 1');
    ($this->siswa)('D', 'XII TKJ 3');
    ($this->siswa)('E', 'XII RPL 1');
    ($this->siswa)('F', 'Kelas Demo');

    $halaman = ($this->halaman)();

    foreach ($saring as $nama => $nilai) {
        $halaman->filterTable($nama, is_array($nilai) ? ['nilai' => $nilai] : $nilai);
    }

    expect(($this->nama)($halaman))->toEqualCanonicalizing($tampil);
    $halaman->assertCountTableRecords(count($tampil));
})->with([
    'tingkat 10' => [['tingkat' => ['10']], ['A', 'B']],
    'tingkat 10 dan 11' => [['tingkat' => ['10', '11']], ['A', 'B', 'C']],
    'jurusan RPL' => [['jurusan' => ['RPL']], ['E']],
    'rombel TKJ 1' => [['rombel' => ['TKJ-1']], ['A', 'C']],
    'rombel TKJ 1 dan TKJ 3' => [['rombel' => ['TKJ-1', 'TKJ-3']], ['A', 'C', 'D']],
    'rombel RPL 1 bukan TKJ 1' => [['rombel' => ['RPL-1']], ['E']],
    'tingkat dan rombel' => [['tingkat' => ['10'], 'rombel' => ['TKJ-1']], ['A']],
    'tingkat dan jurusan' => [['tingkat' => ['12'], 'jurusan' => ['TKJ']], ['D']],
    'ketiganya' => [['tingkat' => ['11', '12'], 'jurusan' => ['TKJ'], 'rombel' => ['TKJ-1', 'TKJ-3']], ['C', 'D']],
    'gabungan tanpa hasil' => [['tingkat' => ['10'], 'jurusan' => ['RPL']], []],
    'belum rapi' => [['belum_rapi' => true], ['F']],
    'nilai di luar pilihan' => [['tingkat' => ['99999999', "1' OR '1'='1"]], []],
    'rombel tanpa pemisah' => [['rombel' => ['TKJ']], []],
]);

it('menyaring tanpa tombol Terapkan dan hanya menawarkan kelas yang ada di data', function () {
    $this->actingAs($this->admin);
    ($this->siswa)('A', 'X TKJ 10');
    ($this->siswa)('B', 'XI TKJ 2');
    ($this->siswa)('C', 'Kelas Demo');

    $halaman = ($this->halaman)();
    $opsi = fn (string $nama): array => array_map(strval(...), array_values(
        $halaman->instance()->getTableFiltersForm()->getComponentByStatePath($nama)->getChildSchema()->getFlatFields()['nilai']->getOptions(),
    ));

    expect($halaman->instance()->getTable()->hasDeferredFilters())->toBeFalse()
        ->and($opsi('tingkat'))->toBe(['10', '11', '12'])
        ->and($opsi('jurusan'))->toBe(['TKJ'])
        ->and($opsi('rombel'))->toBe(['TKJ 2', 'TKJ 10']);

    $halaman->assertSee('TKJ 10')->assertSee(UserResource::BELUM_RAPI);
});

it('menampilkan tab peran dengan jumlah yang benar hanya untuk Admin', function () {
    $this->actingAs($this->admin);
    User::factory()->role(RoleName::Toolman)->create(['name' => 'Toolman A']);
    ($this->siswa)('Siswa A', 'X TKJ 1');
    ($this->siswa)('Siswa B', 'X TKJ 1');

    $halaman = ($this->halaman)();
    $tabs = $halaman->instance()->getCachedTabs();
    $jumlah = fn (): array => array_map(fn ($tab) => [$tab->getLabel(), $tab->getBadge()], $halaman->instance()->getCachedTabs());

    expect(array_keys($tabs))->toBe(['semua', 'student', 'teacher', 'toolman', 'kaprog', 'admin', 'arsip'])
        ->and($jumlah())->toBe([
            'semua' => ['Semua', '4'], 'student' => ['Siswa', '2'], 'teacher' => ['Guru', '0'], 'toolman' => ['Toolman', '1'],
            'kaprog' => ['Kaprog', '0'], 'admin' => ['Admin', '1'], 'arsip' => ['Arsip', '0'],
        ]);

    foreach (['student' => ['Siswa A', 'Siswa B'], 'toolman' => ['Toolman A'], 'kaprog' => [], 'admin' => ['Zz Admin']] as $tab => $tampil) {
        expect(($this->nama)($halaman->set('activeTab', $tab)))->toBe($tampil);
    }

    // Jumlah mengikuti akun yang baru dibuat di permintaan yang sama.
    $halaman->callAction('create', [
        'name' => 'Siswa C', 'username' => 'siswa.c', 'password' => 'kata-sandi-baru',
        'role_id' => Role::idFor(RoleName::Student), 'class_name' => 'XI TKJ 1',
    ])->assertHasNoFormErrors();
    expect($jumlah()['student'])->toBe(['Siswa', '3']);
});

it('tetap membatasi Toolman dan Kaprog pada akun siswa dan Guru, tanpa tab', function (RoleName $peran) {
    ($this->siswa)('Siswa A', 'X TKJ 1');
    User::factory()->role(RoleName::Teacher)->create(['name' => 'Guru A']);
    $this->actingAs(User::factory()->role($peran)->create());

    $halaman = ($this->halaman)();
    expect($halaman->instance()->getCachedTabs())->toBe([])->and(($this->nama)($halaman))->toBe(['Siswa A', 'Guru A'])
        // Tab yang dikirim paksa tidak membuka akun lain.
        ->and(($this->nama)($halaman->set('activeTab', 'admin')))->toBe(['Siswa A', 'Guru A']);
})->with([RoleName::Toolman, RoleName::Kaprog]);

it('mencari nama, nama pengguna, NIS, dan kelas', function (string $cari, array $tampil) {
    $this->actingAs($this->admin);
    ($this->siswa)('Budi', 'XI TKJ 1', ['username' => 'budi.masuk', 'student_number' => '778899']);
    ($this->siswa)('Siti', '11 TKJ 2', ['username' => 'siti.masuk', 'student_number' => '665544']);
    ($this->siswa)('Rani', 'XII TKJ 1', ['username' => 'rani.masuk', 'student_number' => '330000']);
    ($this->siswa)('Dodo', 'Kelas Demo_A', ['username' => 'dodo.masuk']);

    expect(($this->nama)(($this->halaman)()->searchTable($cari)))->toEqualCanonicalizing($tampil);
})->with([
    'nama' => ['budi', ['Budi']],
    'nama pengguna' => ['siti.masuk', ['Siti']],
    'NIS' => ['778899', ['Budi']],
    'potongan NIS' => ['6655', ['Siti']],
    'teks kelas' => ['TKJ', ['Budi', 'Siti', 'Rani']],
    'XI juga menemukan 11, bukan XII' => ['XI', ['Budi', 'Siti']],
    '11 juga menemukan XI' => ['11', ['Budi', 'Siti']],
    'kelas lengkap' => ['xii tkj 1', ['Rani']],
    'kelas belum rapi' => ['Demo', ['Dodo']],
    'garis bawah bukan wildcard' => ['demo_a', ['Dodo']],
    'persen bukan wildcard' => ['Kel%Demo', []],
]);

it('tidak menambah kueri menu Pengguna seiring jumlah akun', function () {
    $this->actingAs($this->admin);
    $buat = function (int $jumlah): void {
        foreach (range(1, $jumlah) as $nomor) {
            User::factory()->create(['class_name' => 'XI TKJ '.($nomor % 3 + 1), 'student_number' => fake()->unique()->numerify('########')]);
            User::factory()->create(['class_name' => 'Kelas Demo']);
            User::factory()->role(RoleName::Admin)->create();
            User::factory()->role(RoleName::Toolman)->create();
        }
    };
    $hitung = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->halaman)();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $buat(1);
    $hitung();
    $sedikit = $hitung();
    $buat(9);

    expect($hitung())->toBe($sedikit);
});

it('tetap melindungi Admin aktif terakhir di daftar', function () {
    $lain = User::factory()->role(RoleName::Admin)->create();
    $bacaDaftar = fn (User $user): User => User::query()->select('users.*')->withOtherActivePeerFlag()->findOrFail($user->id);

    expect($bacaDaftar($lain)->hasOtherActivePeer())->toBeTrue()->and($lain->hasOtherActivePeer())->toBeTrue();

    $this->admin->forceFill(['archived_at' => now()])->save();

    expect($bacaDaftar($lain)->hasOtherActivePeer())->toBeFalse()->and($lain->fresh()->hasOtherActivePeer())->toBeFalse()
        // Nilai daftar sama dengan nilai yang dibaca langsung dari database.
        ->and($bacaDaftar($this->admin)->hasOtherActivePeer())->toBe($this->admin->fresh()->hasOtherActivePeer());
});
