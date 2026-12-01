<?php

namespace App\Http\Middleware;

use App\Filament\Admin\Pages\ProfilSaya as ProfilPetugas;
use App\Filament\Student\Pages\ProfilSaya as ProfilSiswa;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selama kata sandi awal belum diganti, hanya Profil saya dan keluar yang terbuka.
 * Persisten di kedua panel, jadi permintaan Livewire dari halaman yang sudah terbuka juga ditahan.
 */
class WajibGantiSandi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->must_change_password) {
            return $next($request);
        }

        $panel = Filament::getCurrentPanel();
        $profil = $panel->getId() === 'admin' ? ProfilPetugas::class : ProfilSiswa::class;

        // Dibandingkan lewat path, karena permintaan Livewire diperiksa dengan permintaan tiruan dari halaman asalnya.
        $terbuka = array_map(
            fn (string $name): ?string => Route::getRoutes()->getByName($name)?->uri(),
            [$profil::getRouteName($panel), $panel->generateRouteName('auth.logout')],
        );

        if (in_array($request->path(), $terbuka, true)) {
            return $next($request);
        }

        // Parameter action membuka modal ganti kata sandi.
        return new RedirectResponse($profil::getUrl(['action' => 'gantiSandi'], panel: $panel->getId()));
    }
}
