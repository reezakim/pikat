<?php

namespace App\Filament\Support;

/**
 * Polling Livewire untuk status dan antrean (PIKAT_POLL_DETIK). Tetap jalan sebagai cadangan bila PIKAT_REALTIME menyala.
 *
 * Dua lapis penahan selama modal aksi terbuka, supaya isian yang sedang diketik tidak ikut dirender ulang:
 * - Browser: public/js/pikat-polling.js membatalkan aksi polling selama ada modal terbuka atau kursor di
 *   kolom isian. Ini yang utama, karena membuka modal Filament hanya merender ulang bagian modalnya.
 * - Server: bila komponen dirender penuh selagi modal terbuka, interval null, jadi atribut wire:poll hilang
 *   dan Livewire berhenti polling sampai modal ditutup.
 * Di tab latar Livewire sendiri hanya menjalankan 5% polling.
 */
class Polling
{
    public static function detik(): int
    {
        return (int) config('pikat.poll_detik');
    }

    /** Misal "10s", untuk wire:poll dan ->poll() Filament. */
    public static function interval(): string
    {
        return static::detik().'s';
    }

    public static function bila(object $komponen): ?string
    {
        return filled($komponen->mountedActions ?? null) ? null : static::interval();
    }
}
