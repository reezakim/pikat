<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons aplikasi.
 *
 * HSTS hanya di production lewat HTTPS. Di jaringan lokal (http) atau demo, HSTS membuat browser menolak
 * alamat yang sama sampai berbulan-bulan bila suatu saat dibuka tanpa HTTPS.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }

        // Rute khusus (mis. halaman cetak label A4) dapat memasang CSP lebih ketat; tetap pastikan frame-ancestors 'none'.
        $csp = $response->headers->get('Content-Security-Policy');
        if ($csp === null) {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        } elseif (! str_contains($csp, 'frame-ancestors')) {
            $response->headers->set('Content-Security-Policy', rtrim($csp, '; ')."; frame-ancestors 'none'");
        }

        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
