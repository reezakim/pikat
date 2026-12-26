<?php

namespace App\Filament\Support;

use App\Notifications\PemberitahuanPikat;
use Filament\Livewire\DatabaseNotifications;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Lonceng Filament ditambah event "pikat-lonceng" untuk suara notifikasi (resources/js/pikat-suara.js).
 *
 * Turunan komponen lonceng milik panel (Filament\Livewire), bukan milik paket notifikasi: hanya kelas panel
 * yang merender tombol lonceng di topbar dan membaca interval polling dari panel.
 *
 * Event dikirim setiap kali lonceng dirender, termasuk saat polling lonceng yang sudah ada, jadi tidak ada
 * polling baru. Isinya jumlah belum dibaca dan notifikasi belum dibaca terbaru beserta jenis suaranya.
 * Browser yang memutuskan kapan berbunyi.
 */
class LoncengPikat extends DatabaseNotifications
{
    /** Cukup untuk beberapa notifikasi yang masuk di antara dua polling. */
    public const TERBARU = 20;

    /**
     * Tetap polling di tab latar (keep-alive). Tanpa ini Livewire melewatkan 95% polling selama tab tidak
     * dilihat, padahal suara paling berguna justru saat pengguna sedang membuka tab atau jendela lain.
     * Hanya lonceng; polling status halaman tetap dihemat di tab latar.
     */
    #[Unexposed]
    public function getPollingInterval(): ?string
    {
        $jeda = parent::getPollingInterval();

        return filled($jeda) ? "{$jeda}.keep-alive" : null;
    }

    /**
     * Pendengar WebSocket bawaan Filament dimatikan. Ia hanya dipasang bila lonceng sudah berisi, jadi notifikasi pertama
     * tidak pernah terdengar. public/js/pikat-realtime.js mendengar kanal yang sama untuk lonceng dan halaman (P43).
     */
    #[Unexposed]
    public function getBroadcastChannel(): ?string
    {
        return null;
    }

    public function render(): View
    {
        if ($this->getUser() !== null) {
            $this->dispatch(
                'pikat-lonceng',
                komponen: $this->getId(),
                belum: $this->getUnreadNotificationsCount(),
                terbaru: $this->getUnreadNotificationsQuery()->latest()->limit(self::TERBARU)->get(['id', 'data', 'created_at'])
                    ->map(fn (DatabaseNotification $notifikasi): array => [
                        'id' => $notifikasi->id,
                        'suara' => ($notifikasi->data['suara'] ?? null) === PemberitahuanPikat::SUARA_PENTING
                            ? PemberitahuanPikat::SUARA_PENTING
                            : PemberitahuanPikat::SUARA_LEMBUT,
                        'waktu' => $notifikasi->created_at?->getTimestamp() ?? 0,
                    ])->all(),
            );
        }

        return parent::render();
    }
}
