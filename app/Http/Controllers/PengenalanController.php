<?php

namespace App\Http\Controllers;

use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\Pengenalan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Pengenalan siswa (P37). Rutenya hanya ada bila PIKAT_PENGENALAN menyala, dan hanya untuk siswa yang berhak. */
class PengenalanController extends Controller
{
    /**
     * Sambutan atau tur selesai, atau dilewati: satu request dari resources/js/pikat-pengenalan.js. Hanya mengisi
     * pengenalan_dilihat_at yang masih kosong, jadi pemutaran ulang tidak mengubah waktunya.
     */
    public function tandai(Request $request): Response
    {
        abort_unless(Pengenalan::berhak($request->user()), 403);

        $request->session()->forget(Pengenalan::SESI_ULANG);

        User::query()->whereKey($request->user()->getKey())->whereNull('pengenalan_dilihat_at')
            ->update(['pengenalan_dilihat_at' => now()]);

        return response()->noContent();
    }

    /** "Lihat pengenalan lagi" di menu profil: sambutan dan tur diputar di beranda, kolomnya tidak diubah. */
    public function ulang(Request $request): RedirectResponse
    {
        abort_unless(Pengenalan::berhak($request->user()), 403);

        $request->session()->put(Pengenalan::SESI_ULANG, true);
        $request->session()->flash(Pengenalan::SESI_ULANG_BARU, true);

        return redirect()->to(Katalog::getUrl(panel: 'student'));
    }
}
