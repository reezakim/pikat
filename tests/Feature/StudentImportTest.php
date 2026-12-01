<?php

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\StudentImport;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Formatter\OutputFormatterInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

/** Memisahkan STDOUT dan STDERR, seperti terminal sungguhan. */
class KeluaranTerpisah extends BufferedOutput implements ConsoleOutputInterface
{
    private OutputInterface $galat;

    public function __construct(int $verbosity = self::VERBOSITY_NORMAL, bool $decorated = false, ?OutputFormatterInterface $formatter = null)
    {
        parent::__construct($verbosity, $decorated, $formatter);
        $this->galat = new BufferedOutput($verbosity);
    }

    public function getErrorOutput(): OutputInterface
    {
        return $this->galat;
    }

    public function setErrorOutput(OutputInterface $error): void
    {
        $this->galat = $error;
    }

    public function section(): ConsoleSectionOutput
    {
        throw new LogicException('Tidak dipakai.');
    }
}

beforeEach(function () {
    Role::firstOrCreate(['name' => RoleName::Student], ['description' => 'Siswa']);

    /** @return array{kode: int, stdout: string, stderr: string} */
    $this->impor = function (string $csv, bool $dryRun = false, int $verbosity = OutputInterface::VERBOSITY_NORMAL): array {
        $masukan = new ArrayInput(['berkas' => '-', ...($dryRun ? ['--dry-run' => true] : [])]);
        $aliran = fopen('php://memory', 'r+b');
        fwrite($aliran, $csv);
        rewind($aliran);
        $masukan->setStream($aliran);
        $keluaran = new KeluaranTerpisah($verbosity);

        $kode = app(Kernel::class)->all()['pikat:impor-siswa']->run($masukan, $keluaran);

        return ['kode' => $kode, 'stdout' => $keluaran->fetch(), 'stderr' => $keluaran->getErrorOutput()->fetch()];
    };

    $this->kredensial = fn (string $stdout): array => collect(explode("\n", trim($stdout)))->skip(1)
        ->map(fn (string $baris): array => str_getcsv($baris, ',', '"', ''))->values()->all();
});

it('membuat akun siswa yang wajib ganti kata sandi, kredensial hanya di STDOUT', function () {
    $hasil = ($this->impor)("nama_lengkap,kelas,nis\n  Siswa   SATU ,Kelas A,0012345\nSiswa dua,Kelas B,\n");

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['stdout'])->toStartWith("nama_lengkap,kelas,username,kata_sandi_awal\n")
        ->and($hasil['stderr'])->toContain('2 baru, 0 sudah ada, 0 galat')->toContain('0012345')->toContain('siswa.dua');

    $baris = ($this->kredensial)($hasil['stdout']);
    expect(array_column($baris, 2))->toBe(['0012345', 'siswa.dua']);

    foreach ($baris as [$nama, $kelas, $username, $sandi]) {
        $akun = User::firstWhere('username', $username);
        expect($akun)->name->toBe($nama)->class_name->toBe($kelas)->is_active->toBeTrue()->must_change_password->toBeTrue()
            ->and($akun->isStudent())->toBeTrue()
            ->and(Hash::check($sandi, $akun->password))->toBeTrue()
            ->and($sandi)->toMatch('/\A[A-Za-z0-9]{10}\z/')->not->toMatch('/[0O1lI]/')
            ->and($hasil['stderr'])->not->toContain($sandi);
    }

    // Huruf dan ejaan tidak diubah, hanya spasinya.
    expect(User::firstWhere('username', '0012345'))->name->toBe('Siswa SATU')->student_number->toBe('0012345')
        ->and(User::firstWhere('username', 'siswa.dua')->student_number)->toBeNull()
        ->and($baris[0][3])->not->toBe($baris[1][3]);
});

it('memakai alfabet tanpa karakter ambigu', function () {
    expect(strpbrk(StudentImport::PASSWORD_ALPHABET, '0O1lI'))->toBeFalse()
        ->and(count(array_unique(str_split(StudentImport::PASSWORD_ALPHABET))))->toBe(strlen(StudentImport::PASSWORD_ALPHABET));
});

it('tidak menulis apa pun saat dry-run', function () {
    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\n", dryRun: true);

    expect($hasil['kode'])->toBe(0)->and($hasil['stdout'])->toBe('')
        ->and($hasil['stderr'])->toContain('Baris 2: baru | Siswa Satu | Kelas A | 123')->toContain('Tidak ada yang ditulis')
        ->and(User::count())->toBe(0)->and(AuditLog::count())->toBe(0);
});

it('membatalkan semuanya bila satu baris galat, dengan nomor baris dan alasan', function (string $baris, string $alasan) {
    foreach ([true, false] as $dryRun) {
        $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\n\n{$baris}\n", $dryRun);

        expect($hasil['kode'])->toBe(1)->and($hasil['stdout'])->toBe('')
            ->and($hasil['stderr'])->toContain('Baris 4: GALAT')->toContain($alasan);
    }

    expect(User::count())->toBe(0)->and(AuditLog::count())->toBe(0);
})->with([
    'nama kosong' => [' ,Kelas A,9', 'nama kosong'],
    'kelas kosong' => ['Siswa Dua, ,9', 'kelas kosong'],
    'NIS bukan angka' => ['Siswa Dua,Kelas A,12a', 'NIS hanya boleh berisi angka'],
    'NIS notasi Excel' => ['Siswa Dua,Kelas A,"1,2E+10"', 'NIS hanya boleh berisi angka'],
    'NIS 21 digit' => ['Siswa Dua,Kelas A,'.str_repeat('1', 21), 'NIS lebih dari 20 digit'],
    'NIS ganda di berkas' => ['Siswa Dua,Kelas A,123', 'NIS ganda di berkas'],
    'nama dan kelas sama' => ['SISWA satu,Kelas A,', 'tanpa pembeda'],
    'nama tanpa huruf' => ['"!!!",Kelas A,', 'nama pengguna tidak bisa dibuat'],
    'kolom berlebih' => ['Siswa, Dua,Kelas A,9', 'jumlah kolom melebihi'],
    'kutip tidak ditutup' => ["\"Siswa Dua,Kelas A,9\nSiswa Tiga,Kelas A,10", 'kutip yang tidak ditutup'],
]);

it('menolak NIS dan nama pengguna milik akun lain di database', function () {
    User::factory()->create(['name' => 'Orang Lain', 'student_number' => '123', 'username' => 'orang.lain']);
    User::factory()->role(RoleName::Toolman)->create(['name' => 'Petugas', 'username' => '456']);

    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\nPetugas,Kelas A,456\nSiswa Tiga,Kelas A,789\n");

    expect($hasil['kode'])->toBe(1)->and($hasil['stdout'])->toBe('')
        ->and($hasil['stderr'])->toContain('Baris 2: GALAT | Siswa Satu | Kelas A | NIS sudah dipakai akun lain')
        ->toContain('Baris 3: GALAT | Petugas | Kelas A | nama pengguna (NIS) sudah dipakai')
        ->and(User::count())->toBe(2);
});

it('tidak menimpa akun yang sudah ada dan tidak mengubah kata sandinya', function () {
    $ada = User::factory()->create(['name' => 'Siswa Satu', 'class_name' => 'Kelas Lama', 'student_number' => '123', 'username' => 'lama']);
    $tanpaNis = User::factory()->inactive()->create(['name' => 'Siswa Dua', 'class_name' => 'Kelas A', 'username' => 'siswa.dua']);
    $sebelum = [$ada->fresh()->getAttributes(), $tanpaNis->fresh()->getAttributes()];

    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas Baru,123\nSiswa Dua,Kelas A,\nSiswa Tiga,Kelas A,9\n");

    expect($hasil['kode'])->toBe(0)
        ->and($hasil['stderr'])->toContain('Baris 2: sudah ada')->toContain('Baris 3: sudah ada')->toContain('1 baru, 2 sudah ada')
        ->and(array_column(($this->kredensial)($hasil['stdout']), 2))->toBe(['9'])
        ->and([$ada->fresh()->getAttributes(), $tanpaNis->fresh()->getAttributes()])->toBe($sebelum);
});

it('tidak menggandakan akun bila dijalankan dua kali', function () {
    $csv = "nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\nSiswa Dua,Kelas A,\nSiswa Dua,Kelas B,\n";
    expect(($this->impor)($csv)['kode'])->toBe(0);
    $sebelum = DB::table('users')->orderBy('id')->get();

    $hasil = ($this->impor)($csv);

    expect($hasil['kode'])->toBe(0)->and($hasil['stdout'])->toBe('')
        ->and($hasil['stderr'])->toContain('0 baru, 3 sudah ada, 0 galat')
        ->and(DB::table('users')->orderBy('id')->get())->toEqual($sebelum)
        ->and(AuditLog::where('action', 'user.imported')->count())->toBe(1);
});

it('tidak menggandakan akun tanpa NIS saat NIS baru diisi di berkas', function () {
    User::factory()->create(['name' => 'Siswa Satu', 'class_name' => 'Kelas A', 'username' => 'siswa.satu']);

    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\n");

    expect($hasil['kode'])->toBe(1)->and($hasil['stderr'])->toContain('sudah ada akun siswa.satu')->and(User::count())->toBe(1);
});

it('memberi sufiks angka pada nama pengguna yang bentrok', function () {
    User::factory()->role(RoleName::Toolman)->create(['username' => 'siswa.satu']);

    $hasil = ($this->impor)("nama_lengkap,kelas\nSiswa Satu,Kelas A\nSiswa Satu,Kelas B\nSíswa  Duä,Kelas A\n");

    expect($hasil['kode'])->toBe(0)
        ->and(array_column(($this->kredensial)($hasil['stdout']), 2))->toBe(['siswa.satu2', 'siswa.satu3', 'siswa.dua']);
});

it('tidak membiarkan nama angka merebut NIS siswa lain', function () {
    $hasil = ($this->impor)("nama_lengkap,kelas,nis\n555,Kelas A,\nSiswa Dua,Kelas A,555\n");

    expect($hasil['kode'])->toBe(0)->and(User::firstWhere('username', '555')->name)->toBe('Siswa Dua');
});

it('membaca titik koma, BOM, CRLF, dan melewati baris kosong', function () {
    $hasil = ($this->impor)("\xEF\xBB\xBFNama_Lengkap;Kelas;NIS\r\n\r\n\"Siswa, Satu\";Kelas A;0123\r\n;;\r\nSiswa Dua;Kelas A;\r\n");

    expect($hasil['kode'])->toBe(0)->and($hasil['stderr'])->toContain('Baris 3: baru')->toContain('Baris 5: baru')
        ->and(User::orderBy('id')->pluck('name')->all())->toBe(['Siswa, Satu', 'Siswa Dua']);
});

it('menolak berkas yang tidak bisa dibaca dengan pasti', function (string $csv, string $alasan) {
    $hasil = ($this->impor)($csv);

    expect($hasil['kode'])->toBe(1)->and($hasil['stdout'])->toBe('')->and($hasil['stderr'])->toContain($alasan)->and(User::count())->toBe(0);
})->with([
    'kosong' => ['', 'tidak berisi'],
    'hanya judul' => ["nama_lengkap,kelas,nis\n", 'tidak berisi'],
    'bukan UTF-8' => ["nama_lengkap,kelas\nSisw\xE9,Kelas A\n", 'bukan UTF-8'],
    'kolom wajib hilang' => ["nama_lengkap,nis\nSiswa,1\n", 'Kolom wajib tidak ada: kelas'],
    'kolom peran' => ["nama_lengkap,kelas,role\nSiswa,Kelas A,admin\n", 'Kolom tidak dikenal: role'],
]);

it('membaca dari berkas dan menolak berkas yang tidak ada', function () {
    $berkas = tempnam(sys_get_temp_dir(), 'impor');
    file_put_contents($berkas, "nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\n");

    $this->artisan('pikat:impor-siswa', ['berkas' => $berkas])->assertSuccessful();
    unlink($berkas);
    $this->artisan('pikat:impor-siswa', ['berkas' => $berkas])->assertFailed();

    expect(User::count())->toBe(1);
});

it('menolak mode senyap supaya kredensial tidak hilang', function () {
    expect(($this->impor)("nama_lengkap,kelas\nSiswa,Kelas A\n", verbosity: OutputInterface::VERBOSITY_QUIET)['kode'])->toBe(1)
        ->and(User::count())->toBe(0);
});

it('tidak menulis kata sandi ke log atau audit, audit hanya jumlah dan pelaku', function () {
    $berkasLog = storage_path('logs/laravel.log');
    $awal = is_file($berkasLog) ? filesize($berkasLog) : 0;
    $pesan = '';
    Event::listen(function (MessageLogged $event) use (&$pesan): void {
        $pesan .= $event->message.json_encode($event->context);
    });

    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\n");
    $sandi = ($this->kredensial)($hasil['stdout'])[0][3];

    $log = is_file($berkasLog) ? (string) file_get_contents($berkasLog, offset: $awal) : '';
    $audit = AuditLog::sole();
    expect($log)->not->toContain($sandi)->and($pesan)->not->toContain($sandi)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain($sandi)->not->toContain('Siswa Satu')
        ->and($audit->action)->toBe('user.imported')
        ->and($audit->after_data)->toMatchArray(['created' => 1, 'skipped' => 0])
        ->and($audit->after_data['actor'])->toStartWith('konsol')
        ->and(array_keys($audit->after_data))->toEqualCanonicalizing(['actor', 'created', 'skipped']);
});

it('membatalkan semuanya dan tidak mencatat apa pun bila database menolak di tengah jalan', function () {
    $pesan = '';
    Event::listen(function (MessageLogged $event) use (&$pesan): void {
        $pesan .= $event->message;
    });
    // Akun lain merebut nama pengguna tepat sebelum baris kedua disimpan.
    User::creating(function (User $user): void {
        if ($user->username === '456') {
            DB::table('users')->insert([
                'role_id' => $user->role_id, 'name' => 'Penyela', 'username' => '456', 'password' => 'x',
            ]);
        }
    });

    $hasil = ($this->impor)("nama_lengkap,kelas,nis\nSiswa Satu,Kelas A,123\nSiswa Dua,Kelas A,456\n");

    expect($hasil['kode'])->toBe(1)->and($hasil['stdout'])->toBe('')
        ->and($hasil['stderr'])->toContain('Database menolak impor')
        ->and(User::count())->toBe(0)->and(AuditLog::count())->toBe(0)->and($pesan)->not->toContain('insert into')->not->toContain('$2y$');
});

it('menetralkan rumus di CSV kredensial tanpa mengubah data', function () {
    $hasil = ($this->impor)("nama_lengkap,kelas,nis\n=1+1,Kelas A,123\n<info>Nama</info>,Kelas A,124\n");

    expect(array_column(($this->kredensial)($hasil['stdout']), 0))->toBe(["'=1+1", '<info>Nama</info>'])
        ->and(User::firstWhere('username', '123')->name)->toBe('=1+1');
});
