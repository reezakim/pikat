<?php

namespace App\Support;

/** "Android, Chrome" dari User-Agent. Hanya sistem dan browser, tanpa versi atau tipe HP. */
class NamaPerangkat
{
    private const SISTEM = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'CrOS' => 'ChromeOS', 'Macintosh' => 'Mac', 'Linux' => 'Linux'];

    // Urutannya penting: Edge, Opera, dan Samsung juga menyebut Chrome, dan Chrome menyebut Safari.
    private const BROWSER = ['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari'];

    public static function dari(string $userAgent): string
    {
        return self::cari(self::SISTEM, $userAgent, 'Perangkat lain').', '.self::cari(self::BROWSER, $userAgent, 'browser lain');
    }

    /** @param  array<string, string>  $daftar */
    private static function cari(array $daftar, string $userAgent, string $lainnya): string
    {
        return array_find($daftar, fn (string $nama, string $tanda): bool => str_contains($userAgent, $tanda)) ?? $lainnya;
    }
}
