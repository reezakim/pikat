<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Pages\Ringkasan;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\MisiDemo;
use App\Models\DemoRoom;
use App\Models\Role;
use App\Models\User;
use App\Support\Demo\RuangScope;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Ruang demo sekali pakai (P35): setiap pengunjung mendapat akun Siswa, Toolman, dan Kaprog miliknya sendiri.
 * Gerbangnya sama dengan fitur demo lain (MisiDemo::aktif()). Isolasinya di App\Support\Demo\RuangScope.
 */
class RuangDemo
{
    /** Cookie terenkripsi (EncryptCookies) berisi id ruang, syarat pindah peran. */
    public const COOKIE = 'pikat_demo_ruang';

    /** Lebih lama dari masa aktif: yang menentukan ruang masih hidup adalah last_active_at, bukan cookie. */
    public const COOKIE_MENIT = 7 * 24 * 60;

    /** [peran => [nama tampilan, peran sistem]] */
    public const PERAN = [
        'siswa' => ['Siswa Demo', RoleName::Student],
        'toolman' => ['Toolman Demo', RoleName::Toolman],
        'kaprog' => ['Kaprog Demo', RoleName::Kaprog],
    ];

    /** Tanpa huruf dan angka yang mirip (0/o, 1/l/i). */
    private const HURUF = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private AuditLogger $audit) {}

    /** Tanpa scope tidak ada isolasi, jadi ruang hanya ada bila scope benar-benar terpasang. */
    public static function aktif(): bool
    {
        return MisiDemo::aktif() && RuangScope::terpasang();
    }

    public function akun(DemoRoom|int $ruang, string $peran): User
    {
        $kode = $ruang instanceof DemoRoom ? $ruang : DemoRoom::query()->findOrFail($ruang);

        return User::query()->withoutGlobalScope(RuangScope::class)->active()
            ->where('demo_room_id', $kode->id)->where('username', $this->username($kode->kode, $peran))
            ->first() ?? throw new WorkflowException('Akun demo ini sudah tidak ada. Tekan Mulai demo lagi.');
    }

    /** Mengganti akun yang login. Isi sesi lama (keranjang, dan lainnya) tidak terbawa ke akun berikutnya. */
    public function login(User $user): void
    {
        session()->invalidate();
        session()->regenerateToken();
        Auth::login($user);
    }

    /** Pindah peran di ruang sendiri. Ruang di cookie harus sama dengan ruang akun yang sedang login. */
    public function pindah(User $dari, string $peran, ?string $cookie): User
    {
        if ($dari->demo_room_id === null || $cookie !== (string) $dari->demo_room_id) {
            abort(403);
        }

        $ke = $this->akun($dari->demo_room_id, $peran);

        if (! $ke->is($dari)) {
            $this->login($ke);
            $this->audit->record('demo.role_switched', $ke, $dari, ['username' => $dari->username], ['username' => $ke->username]);
        }

        return $ke;
    }

    /** Halaman kerja pertama tiap peran. */
    public static function beranda(string $peran): string
    {
        return match ($peran) {
            'siswa' => Katalog::getUrl(panel: 'student'),
            'toolman' => MejaToolman::getUrl(panel: 'admin'),
            'kaprog' => Ringkasan::getUrl(panel: 'admin'),
        };
    }

    /** Paling sering sekali per menit per ruang. Syaratnya di dalam UPDATE, jadi polling bersamaan tidak menulis dua kali. */
    public function catatAktivitas(int $ruang): void
    {
        DemoRoom::query()->whereKey($ruang)->where('last_active_at', '<=', now()->subMinute())->update(['last_active_at' => now()]);
    }

    /** Ruang yang aktif terakhir sebelum waktu ini boleh dihapus, dan tidak dipakai lagi. */
    public static function batasAktif(): Carbon
    {
        return now()->subHours((int) config('pikat-demo.ruang.masa_jam'));
    }

    /** Setiap klik Mulai demo mendapat ruang dan akun baru, supaya sambutan dan tur selalu mulai dari awal. */
    public function buat(string $ip): DemoRoom
    {
        try {
            // Batas diperiksa dan ruang dibuat bergantian, supaya klik bersamaan tidak melewati batas.
            return Cache::lock('demo-ruang:buat', 15)->block(8, fn (): DemoRoom => $this->buatDalamBatas('demo-ruang:'.sha1($ip)));
        } catch (LockTimeoutException) {
            throw new WorkflowException('Server demo sedang ramai. Tunggu sebentar, lalu tekan Mulai demo lagi.');
        }
    }

    private function buatDalamBatas(string $kunciIp): DemoRoom
    {
        if (RateLimiter::tooManyAttempts($kunciIp, (int) config('pikat-demo.ruang.batas_per_jam'))) {
            $menit = max(1, (int) ceil(RateLimiter::availableIn($kunciIp) / 60));

            throw new WorkflowException("Maaf, sudah banyak ruang demo dibuat dari jaringan ini. Coba lagi dalam {$menit} menit.");
        }

        if (DemoRoom::query()->where('last_active_at', '>=', self::batasAktif())->count() >= (int) config('pikat-demo.ruang.batas_aktif')) {
            throw new WorkflowException('Maaf, semua ruang demo sedang dipakai. Coba lagi beberapa menit lagi.');
        }

        $ruang = DB::transaction(function (): DemoRoom {
            do {
                $kode = $this->kode();
            } while (DemoRoom::query()->where('kode', $kode)->exists()
                || User::query()->withoutGlobalScope(RuangScope::class)->where('username', 'like', "demo-{$kode}-%")->exists());

            $ruang = DemoRoom::create(['kode' => $kode, 'created_at' => now(), 'last_active_at' => now()]);
            // Tidak pernah ditampilkan. Satu hash untuk tiga akun: bcrypt tiga kali memperlambat tombol Mulai demo.
            $sandi = Hash::make(Str::password(40));

            foreach (self::PERAN as $peran => [$nama, $role]) {
                $user = (new User)->fill([
                    'role_id' => Role::idFor($role),
                    'name' => $nama,
                    'username' => $this->username($kode, $peran),
                    'password' => $sandi,
                    'class_name' => $role === RoleName::Student ? 'Demo' : null,
                ])->forceFill(['must_change_password' => false, 'demo_room_id' => $ruang->id]);
                $user->save();
                $this->audit->record('demo.account_created', $user, $user, null, ['username' => $user->username]);
            }

            return $ruang;
        });

        RateLimiter::hit($kunciIp, 3600);

        return $ruang;
    }

    private function username(string $kode, string $peran): string
    {
        return "demo-{$kode}-{$peran}";
    }

    private function kode(): string
    {
        return implode('', array_map(fn (): string => self::HURUF[random_int(0, strlen(self::HURUF) - 1)], range(1, 4)));
    }
}
