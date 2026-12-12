<?php

namespace App\Filament\Support;

use App\Enums\RoleName;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\IsiSurveiSiswa;
use App\Models\User;
use App\Support\Survei\GerbangSurvei;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Panel "Misi demo" (config/pikat-demo.php). Hanya di APP_ENV=demo, untuk siswa, toolman, dan kaprog yang sudah login.
 *
 * Lingkungan diperiksa lebih dulu, jadi di production, local, dan tes tidak ada markup, skrip, atau query tambahan.
 * Centang disimpan di localStorage browser per peran dan per akun, bukan di database: akun Toolman dan Kaprog dipakai
 * bersama, dan satu akun boleh dipakai di beberapa perangkat sekaligus.
 */
class MisiDemo
{
    /** Isi render hook BODY_END. Kosong bila gerbang tertutup. */
    public static function render(): View|string
    {
        $peran = static::peran();

        if ($peran === null) {
            return '';
        }

        $misi = config("pikat-demo.misi.{$peran}");
        $langkah = array_values($misi['langkah'] ?? []);

        if ($langkah === []) {
            return '';
        }

        $survei = static::tautanSurvei($peran, 0, count($langkah));
        // Kunci localStorage per akun (P35): orang lain dengan akun lain di browser yang sama mulai dari awal.
        $akun = (string) Filament::auth()->user()->username;

        return view('filament.partials.misi-demo', [
            'peran' => $peran,
            'akun' => $akun,
            'judul' => $misi['judul'] ?? 'Misi demo',
            'langkah' => $langkah,
            'survei' => $survei,
            // Tur satu cerita (P36) hanya untuk akun ruang demo.
            'tur' => ($ruang = TurDemo::ruang()) === null ? null : TurDemo::data($peran, $ruang, $survei),
        ]);
    }

    /**
     * Fitur demo (panel Misi, tur terpandu, sumber survei "demo") menyala? PIKAT_FITUR_DEMO menang bila diisi,
     * selain itu hanya APP_ENV=demo. Untuk server demo publik yang dipasang dengan paket production.
     */
    public static function aktif(): bool
    {
        return config('pikat-demo.aktif') ?? app()->environment('demo');
    }

    /** 'siswa', 'toolman', atau 'kaprog' bila panel boleh tampil, selain itu null. */
    public static function peran(): ?string
    {
        if (! self::aktif()) {
            return null;
        }

        $user = Filament::auth()->user();

        // Selama wajib ganti kata sandi, hanya Profil saya yang terbuka: panel tidak ditampilkan di sana.
        if (! $user instanceof User || $user->must_change_password || ! $user->is_active) {
            return null;
        }

        return match ($user->role?->name) {
            RoleName::Student => 'siswa',
            RoleName::Toolman => 'toolman',
            RoleName::Kaprog => 'kaprog',
            default => null,
        };
    }

    /**
     * Halaman survei internal di panel peran itu, membawa jumlah misi (P33). Null bila survei mati.
     * Total misi dihitung ulang di server; di URL hanya pembawa untuk tampilan.
     */
    public static function tautanSurvei(string $peran, int $selesai, int $total): ?string
    {
        if (! GerbangSurvei::aktif()) {
            return null;
        }

        $halaman = $peran === 'siswa' ? IsiSurveiSiswa::getUrl(panel: 'student') : IsiSurveiPetugas::getUrl(panel: 'admin');

        return $halaman.'?'.http_build_query(['misi_selesai' => $selesai, 'misi_total' => $total]);
    }

    /** Teks langkah: di-escape dulu, lalu [kurung siku] menjadi chip nama antarmuka. */
    public static function teks(string $teks): HtmlString
    {
        return new HtmlString(preg_replace('/\[([^\[\]]+)\]/', '<span class="pikat-misi-chip">$1</span>', e($teks)));
    }
}
