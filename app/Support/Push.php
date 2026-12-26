<?php

namespace App\Support;

use App\Filament\Support\Pengenalan;
use App\Models\User;
use App\Services\LanggananPush;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Gerbang notifikasi HP lewat Web Push (P48, PIKAT_PUSH). Saat mati tidak ada rute langganan, service worker, saklar di
 * menu, pekerjaan antrean, atau query tambahan. Manifest tetap ada: memasang PIKAT ke layar utama tidak butuh push.
 */
class Push
{
    /** Pengenal acak perangkat ini, supaya langganannya bisa dihapus saat keluar tanpa bergantung pada JavaScript. */
    public const COOKIE = 'pikat_perangkat';

    public const COOKIE_MENIT = 60 * 24 * 365;

    public const MAKS_PERANGKAT = 5;

    /** Dipakai bila APP_URL bukan alamat https publik. Layanan push hanya butuh cara menghubungi pengelolanya. */
    private const SUBJEK_CADANGAN = 'https://github.com/reezakim/pikat';

    public static function aktif(): bool
    {
        return (bool) config('pikat.push.aktif');
    }

    /** Akun arsip, akun ruang demo, dan akun yang wajib ganti kata sandi tidak bisa mendaftar maupun dikirimi. */
    public static function berhak(?Authenticatable $user): bool
    {
        return $user instanceof User && $user->is_active && $user->demo_room_id === null && ! $user->must_change_password;
    }

    /** Saklar dan skripnya di halaman ini. */
    public static function tampil(): bool
    {
        return static::aktif() && static::berhak(Filament::auth()->user());
    }

    /** Kartu ajakan. Menunggu pengenalan siswa selesai, supaya tidak menutupinya. */
    public static function ajakan(): bool
    {
        return static::tampil() && ! Pengenalan::tampil(Filament::auth()->user());
    }

    /** Dipanggil sekali saat aplikasi menyala, hanya bila saklarnya menyala. */
    public static function pasang(): void
    {
        // Hanya tombol Keluar. Sesi yang habis sendiri tidak memicu event ini, jadi notifikasinya tetap datang.
        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                rescue(fn () => app(LanggananPush::class)->hapusPerangkat($event->user, static::perangkat()));
            }
        });

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                rescue(fn () => app(LanggananPush::class)->gantiPemilik($event->user, static::perangkat()));
            }
        });
    }

    /** Pengenal perangkat dari cookie permintaan ini. Null bila tidak ada atau tidak sah. */
    public static function perangkat(): ?string
    {
        $nilai = request()->cookie(self::COOKIE);

        return is_string($nilai) && Str::isUuid($nilai) ? $nilai : null;
    }

    /** @return array{subject: string, publicKey: string, privateKey: string} */
    public static function vapid(): array
    {
        return [
            'subject' => static::subjek(),
            'publicKey' => (string) config('pikat.push.kunci_publik'),
            'privateKey' => (string) config('pikat.push.kunci_privat'),
        ];
    }

    public static function subjek(): string
    {
        $url = rtrim((string) config('app.url'), '/');
        $host = parse_url($url, PHP_URL_HOST);

        return Str::startsWith($url, 'https://') && is_string($host) && ! in_array($host, ['localhost', '127.0.0.1'], true)
            ? $url
            : self::SUBJEK_CADANGAN;
    }
}
