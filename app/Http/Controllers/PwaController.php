<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** PIKAT di layar utama HP (P48). Keduanya tanpa sesi. */
class PwaController extends Controller
{
    /** Satu manifest untuk kedua panel: "/" mengarahkan pengguna ke panelnya sendiri. */
    public function manifest(): JsonResponse
    {
        $ikon = fn (string $berkas, int $sisi, string $guna): array => [
            'src' => "/brand/{$berkas}.png", 'sizes' => "{$sisi}x{$sisi}", 'type' => 'image/png', 'purpose' => $guna,
        ];

        return response()->json([
            'name' => 'PIKAT',
            'short_name' => 'PIKAT',
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'lang' => 'id',
            'theme_color' => '#0b6ba8',
            'background_color' => '#ffffff',
            'icons' => [
                $ikon('pwa-192', 192, 'any'),
                $ikon('pwa-512', 512, 'any'),
                $ikon('pwa-maskable-512', 512, 'maskable'),
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'], options: JSON_UNESCAPED_SLASHES);
    }

    /**
     * Lewat Laravel, bukan berkas di public/: Cloudflare menyimpan berkas .js, sehingga HP bisa memakai service worker lama
     * setelah pembaruan.
     */
    public function pekerja(): Response
    {
        return response(file_get_contents(resource_path('pwa/sw.js')), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
