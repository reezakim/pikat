<?php

namespace App\Http\Middleware;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Pengguna yang sudah login lalu membuka panel lain diarahkan ke panelnya sendiri, bukan halaman 403.
 * Tamu tetap ke halaman login panel itu, dan akun tanpa panel (diarsipkan) tetap 403 lewat Authenticate.
 */
class ArahkanKePanelSendiri extends Authenticate
{
    protected function authenticate($request, array $guards): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel()) && ($panel = $user->panelSendiri())) {
            throw new HttpResponseException(redirect()->to(url($panel->getPath())));
        }

        parent::authenticate($request, $guards);
    }
}
