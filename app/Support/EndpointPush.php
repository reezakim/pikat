<?php

namespace App\Support;

/**
 * Alamat layanan push datang dari browser, lalu dipanggil server. Hanya layanan push yang dikenal yang diterima, supaya
 * pemilik akun tidak bisa menyuruh server memanggil alamat di jaringan dalam. Diperiksa saat mendaftar dan sebelum mengirim.
 */
class EndpointPush
{
    public const MAKS_PANJANG = 2048;

    private const HOST = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    private const AKHIRAN = ['.push.apple.com', '.notify.windows.com'];

    public static function sah(mixed $endpoint): bool
    {
        return self::host($endpoint) !== null;
    }

    /** Host layanannya, aman untuk log. Null bila alamatnya tidak boleh dipanggil. */
    public static function host(mixed $endpoint): ?string
    {
        // Host harus langsung diikuti "/", jadi port dan user:pass tidak pernah lolos. Setelahnya hanya karakter ASCII
        // yang tampak, tanpa spasi, "#", dan "\".
        if (! is_string($endpoint) || strlen($endpoint) > self::MAKS_PANJANG
            || preg_match('~\Ahttps://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]+)/[\x21\x22\x24-\x5B\x5D-\x7E]+\z~', $endpoint, $cocok) !== 1) {
            return null;
        }

        $dikenal = in_array($cocok[1], self::HOST, true)
            || array_any(self::AKHIRAN, fn (string $akhiran): bool => str_ends_with($cocok[1], $akhiran));

        return $dikenal ? $cocok[1] : null;
    }
}
