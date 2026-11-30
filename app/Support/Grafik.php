<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Warna (DESIGN.md bagian 2), label berangka, dan bulan untuk grafik. */
class Grafik
{
    public const PRIMER = '#0B6BA8';

    public const PERINGATAN = '#78350F';

    public const BAHAYA = '#991B1B';

    /** Warna status, sama dengan teks lencana. */
    public static function warna(string $color): string
    {
        return match ($color) {
            'success' => '#166534',
            'warning' => self::PERINGATAN,
            'danger' => self::BAHAYA,
            'info' => '#075985',
            default => '#334155',
        };
    }

    /**
     * Label berisi angka, dipecah beberapa baris supaya muat di layar ponsel.
     *
     * @return list<string>
     */
    public static function label(string $nama, int|string $angka): array
    {
        return explode("\n", wordwrap("{$nama}: {$angka}", 18));
    }

    /**
     * Enam bulan terakhir dalam WIB, terlama lebih dulu.
     *
     * @return array<string, string> ['2026-12' => 'Des 2026']
     */
    public static function bulan(int $jumlah = 6): array
    {
        $kini = CarbonImmutable::now(config('pikat.display_timezone'))->startOfMonth();
        $hasil = [];

        for ($mundur = $jumlah - 1; $mundur >= 0; $mundur--) {
            $bulan = $kini->subMonthsNoOverflow($mundur);
            $hasil[$bulan->format('Y-m')] = $bulan->translatedFormat('M Y');
        }

        return $hasil;
    }

    /** Awal rentang grafik dalam UTC, untuk dibandingkan dengan kolom di database. */
    public static function mulai(int $jumlah = 6): CarbonImmutable
    {
        return CarbonImmutable::now(config('pikat.display_timezone'))->startOfMonth()->subMonthsNoOverflow($jumlah - 1)->utc();
    }

    /** Ekspresi PostgreSQL: bulan WIB dari kolom waktu UTC. Nama kolom hanya dari kode, bukan masukan. */
    public static function kolomBulan(string $column): string
    {
        $zona = config('pikat.display_timezone');

        return "to_char(({$column} AT TIME ZONE 'UTC') AT TIME ZONE '{$zona}', 'YYYY-MM')";
    }
}
