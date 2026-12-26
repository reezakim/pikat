<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/**
 * Gerbang notifikasi real time (P43, PIKAT_REALTIME). Saat mati tidak ada siaran, rute otorisasi, skrip, atau koneksi
 * dari browser, dan status halaman hanya diperbarui lewat polling (App\Filament\Support\Polling).
 */
class Realtime
{
    /** Sama dengan event lonceng bawaan Filament. */
    public const EVENT = 'database-notifications.sent';

    public static function aktif(): bool
    {
        return (bool) config('pikat.realtime.aktif');
    }

    /** Kanal private milik satu pengguna, tanpa awalan "private-". */
    public static function kanal(int $idPengguna): string
    {
        return "App.Models.User.{$idPengguna}";
    }

    /** Dipanggil sekali saat aplikasi menyala, hanya bila saklarnya menyala. */
    public static function pasang(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'filament.broadcasting.echo' => static::echo(),
        ]);

        Broadcast::routes(['middleware' => ['web']]);

        // Hanya pemilik kanal, dan akunnya tidak diarsipkan. Tamu ditolak Laravel sebelum sampai di sini.
        Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->getKey() === $id
            && $user->archived_at === null);
    }

    /**
     * Pengaturan Laravel Echo di browser. Hanya kunci publik; REVERB_APP_SECRET tidak pernah keluar dari server.
     *
     * @return array<string, mixed>
     */
    public static function echo(): array
    {
        $alamat = config('pikat.realtime');

        return [
            'broadcaster' => 'reverb',
            'key' => config('broadcasting.connections.reverb.key'),
            'wsHost' => $alamat['host'],
            'wsPort' => $alamat['port'],
            'wssPort' => $alamat['port'],
            'forceTLS' => $alamat['skema'] === 'https',
            // Tanpa ini pustaka Pusher mencoba server pusher.com saat WebSocket gagal.
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
        ];
    }
}
