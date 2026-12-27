<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Menampilkan waktu UTC dalam Asia/Jakarta. */
class Waktu
{
    public static function tampil(?CarbonInterface $time): string
    {
        return $time === null
            ? '-'
            : $time->avoidMutation()->setTimezone(config('pikat.display_timezone'))->translatedFormat('D, j M Y H.i').' WIB';
    }

    /** "hari ini 21.49", "besok 08.00", selain itu sama dengan tampil(). Untuk daftar kerja, yang isinya hampir selalu hari ini. */
    public static function dekat(CarbonInterface $time): string
    {
        $local = $time->avoidMutation()->setTimezone(config('pikat.display_timezone'));

        return match (true) {
            $local->isToday() => 'hari ini '.$local->format('H.i'),
            $local->isTomorrow() => 'besok '.$local->format('H.i'),
            $local->isYesterday() => 'kemarin '.$local->format('H.i'),
            default => self::tampil($time),
        };
    }

    /** Kalimat utuh untuk isian, misal "Selasa, 1 Des 2026 pukul 15.00 WIB". */
    public static function lengkap(CarbonInterface $time): string
    {
        $local = $time->avoidMutation()->setTimezone(config('pikat.display_timezone'));

        return $local->translatedFormat('l, j M Y').' pukul '.$local->format('H.i').' WIB';
    }

    /**
     * Membulatkan ke atas ke kelipatan menit, detik nol, dalam zona tampilan.
     *
     * Tepat kelipatan tetap, selain itu selalu naik, jadi hasilnya tidak pernah sebelum waktu masukan.
     */
    public static function bulatkan(?CarbonInterface $time = null, int $minutes = 5): CarbonImmutable
    {
        $time ??= now();
        $step = $minutes * 60;
        $seconds = $time->getTimestamp() + ($time->micro > 0 ? 1 : 0);
        $rounded = intdiv($seconds + $step - 1, $step) * $step;

        return CarbonImmutable::createFromTimestamp($rounded, config('pikat.display_timezone'));
    }

    /** Sisa waktu "hh:mm:ss" menurut server, tidak pernah negatif. */
    public static function hitungMundur(CarbonInterface $until): string
    {
        $seconds = max(0, $until->getTimestamp() - now()->getTimestamp());

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /** Selisih dua waktu dalam kata, misal "1 hari 2 jam 5 menit". Arah tidak dibedakan. */
    public static function durasi(CarbonInterface $until, ?CarbonInterface $from = null): string
    {
        $from ??= now();
        $minutes = (int) round(abs($until->getTimestamp() - $from->getTimestamp()) / 60);

        $parts = array_filter([
            'hari' => intdiv($minutes, 1440),
            'jam' => intdiv($minutes % 1440, 60),
            'menit' => $minutes % 60,
        ]);

        return $parts === []
            ? 'kurang dari 1 menit'
            : implode(' ', array_map(fn (string $unit, int $count): string => "{$count} {$unit}", array_keys($parts), $parts));
    }
}
