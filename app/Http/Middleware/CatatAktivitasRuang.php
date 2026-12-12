<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\RuangDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ruang demo yang masih dibuka tidak ikut dibersihkan (P35). Hanya dipasang di panel bila fitur demo menyala. */
class CatatAktivitasRuang
{
    public function __construct(private RuangDemo $ruang) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->demo_room_id !== null) {
            $this->ruang->catatAktivitas($user->demo_room_id);
        }

        return $next($request);
    }
}
