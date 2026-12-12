<?php

namespace App\Http\Controllers;

use App\Exceptions\WorkflowException;
use App\Models\User;
use App\Services\RuangDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** "Mulai demo" dan pindah peran (P35). Rutenya hanya didaftarkan bila fitur demo menyala (routes/web.php). */
class RuangDemoController extends Controller
{
    public const GALAT = 'pikat.demo.galat';

    public function __construct(private RuangDemo $ruang) {}

    public function mulai(Request $request, string $peran = 'siswa'): RedirectResponse
    {
        abort_unless(RuangDemo::aktif(), 404);
        $user = $request->user();

        // Akun biasa yang sedang login (misalnya Admin) tidak dikeluarkan diam-diam.
        if ($user instanceof User && $user->demo_room_id === null) {
            return redirect()->to('/');
        }

        try {
            $ruang = $this->ruang->buat((string) $request->ip());
            $this->ruang->login($this->ruang->akun($ruang, $peran));
        } catch (WorkflowException $galat) {
            return redirect()->to('/siswa/login')->with(self::GALAT, $galat->getMessage());
        }

        Cookie::queue(RuangDemo::COOKIE, (string) $ruang->id, RuangDemo::COOKIE_MENIT, secure: $request->isSecure() ?: null, httpOnly: true, sameSite: 'lax');

        return redirect()->to(RuangDemo::beranda($peran));
    }

    public function pindah(Request $request, string $peran): RedirectResponse
    {
        abort_unless(RuangDemo::aktif(), 404);

        try {
            $this->ruang->pindah($request->user(), $peran, $request->cookie(RuangDemo::COOKIE));
        } catch (WorkflowException $galat) {
            return redirect()->to('/siswa/login')->with(self::GALAT, $galat->getMessage());
        }

        return redirect()->to(RuangDemo::beranda($peran));
    }
}
