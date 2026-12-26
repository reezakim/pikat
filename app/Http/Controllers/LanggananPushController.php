<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpanLanggananRequest;
use App\Services\LanggananPush;
use App\Services\PengirimPush;
use App\Support\NamaPerangkat;
use App\Support\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** Notifikasi HP di perangkat ini (P48). Rutenya hanya ada bila PIKAT_PUSH menyala. */
class LanggananPushController extends Controller
{
    public function __construct(private LanggananPush $langganan) {}

    public function simpan(SimpanLanggananRequest $request): Response
    {
        $perangkat = Push::perangkat() ?? (string) Str::uuid();
        $this->langganan->daftar($request->user(), $perangkat, $request->validated(), NamaPerangkat::dari((string) $request->userAgent()));

        // httpOnly, dan umurnya diperpanjang setiap kali mendaftar.
        return response()->noContent()->withCookie(
            Cookie::make(Push::COOKIE, $perangkat, Push::COOKIE_MENIT, '/', null, $request->isSecure(), true, false, 'lax'),
        );
    }

    public function hapus(Request $request): Response
    {
        $this->langganan->hapusPerangkat($request->user(), Push::perangkat());

        return response()->noContent();
    }

    public function coba(Request $request, PengirimPush $pengirim): Response|JsonResponse
    {
        abort_unless(Push::berhak($request->user()), 403);
        $langganan = $this->langganan->milik($request->user(), Push::perangkat());

        if ($langganan === null) {
            return response()->json(['message' => 'Notifikasi di perangkat ini belum menyala.'], 409);
        }

        $pengirim->percobaan($langganan);

        return response()->noContent();
    }
}
