<?php

namespace App\Support\Survei;

/** System Usability Scale: 10 butir skala 1 sampai 5 dalam urutan baku. */
final class Sus
{
    /** Patokan rata-rata SUS. */
    public const RATA_RATA = 68;

    /**
     * Butir ganjil x-1, butir genap 5-x, jumlah x 2,5. Null bila ada butir yang kosong atau di luar 1 sampai 5.
     *
     * @param  list<mixed>  $nilai  sepuluh butir, butir 1 lebih dulu
     */
    public static function skor(array $nilai): ?float
    {
        $nilai = array_values($nilai);

        if (count($nilai) !== 10) {
            return null;
        }

        $jumlah = 0;

        foreach ($nilai as $i => $x) {
            if (! is_int($x) || $x < 1 || $x > 5) {
                return null;
            }

            // Indeks 0 adalah butir 1 (ganjil).
            $jumlah += $i % 2 === 0 ? $x - 1 : 5 - $x;
        }

        return $jumlah * 2.5;
    }

    public static function predikat(?float $skor): ?string
    {
        return match (true) {
            $skor === null => null,
            $skor > self::RATA_RATA => 'Di atas rata-rata',
            $skor < self::RATA_RATA => 'Di bawah rata-rata',
            default => 'Tepat rata-rata',
        };
    }

    /** "72,5" */
    public static function tampil(?float $skor): string
    {
        return $skor === null ? '-' : str_replace('.', ',', (string) round($skor, 1));
    }
}
