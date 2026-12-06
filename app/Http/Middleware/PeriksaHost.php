<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;

/**
 * TrustHosts bawaan baru menolak host palsu saat host pertama kali dibaca, yang bisa terjadi di tengah render
 * Blade sehingga menjadi galat 500 dan tercatat di log. Di sini host dibaca langsung, jadi hasilnya selalu 400.
 */
class PeriksaHost extends TrustHosts
{
    public function handle(Request $request, $next)
    {
        if ($this->shouldSpecifyTrustedHosts()) {
            Request::setTrustedHosts(array_filter($this->hosts()));
            $request->getHost();
        }

        return $next($request);
    }
}
