<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\ScannerSession;
use App\Services\LabelAsetService;
use App\Services\ScannerPairingService;
use App\Support\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

/** Rute pemindai ringan khusus HP (pairing token temporer, tanpa autentikasi panel Admin). */
class ScannerHpController extends Controller
{
    private const POLA_NOMOR = '/^[A-Z0-9][A-Z0-9._\/-]{1,63}$/';

    private const PATH_COOKIE = '/admin/scanner-hp';

    private const CSP_SCANNER_HP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; media-src 'self' blob:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    public function masuk(Request $request, string $token, ScannerPairingService $layanan): Response|RedirectResponse
    {
        $sesi = $layanan->validasiToken($token);

        if ($sesi === null) {
            return $this->halamanBerakhir();
        }

        $layanan->catatTerhubung($sesi);

        // Cookie dibatasi ke prefix /admin/scanner-hp agar tidak pernah dikirim ke rute panel Admin lainnya.
        $cookie = Cookie::create(
            name: ScannerPairingService::NAMA_COOKIE,
            value: trim($token),
            expire: $sesi->expires_at,
            path: self::PATH_COOKIE,
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX,
        );

        return redirect()
            ->route('admin.scanner-hp.tampil')
            ->withCookie($cookie)
            ->header('Content-Security-Policy', self::CSP_SCANNER_HP)
            ->header('Cache-Control', 'private, no-store');
    }

    public function tampil(Request $request, ScannerPairingService $layanan): Response
    {
        $sesi = $this->sesiDariCookie($request, $layanan);

        if ($sesi === null) {
            return $this->halamanBerakhir();
        }

        return response()
            ->view('scanner-hp.index', [
                'namaPetugas' => $sesi->user->name,
                'berlakuSampai' => Waktu::tampil($sesi->expires_at),
                'endpointKirim' => route('admin.scanner-hp.kirim', [], false),
                'endpointKeluar' => route('admin.scanner-hp.keluar', [], false),
            ])
            ->header('Content-Security-Policy', self::CSP_SCANNER_HP)
            ->header('Cache-Control', 'private, no-store');
    }

    public function kirim(Request $request, ScannerPairingService $layanan, LabelAsetService $label): JsonResponse
    {
        $sesi = $this->sesiDariCookie($request, $layanan);

        if ($sesi === null) {
            return response()
                ->json([
                    'ok' => false,
                    'message' => 'Sesi pemindai berakhir, pindai ulang QR dari PC Toolman.',
                ], 401)
                ->withCookie($this->cookieHapus())
                ->header('Cache-Control', 'private, no-store');
        }

        $data = $request->validate([
            'inventory_number' => ['required', 'string', 'max:255'],
        ]);

        $nomor = strtoupper(trim($data['inventory_number']));

        if ($nomor === '' || preg_match(self::POLA_NOMOR, $nomor) !== 1) {
            throw ValidationException::withMessages([
                'inventory_number' => 'Nomor inventaris tidak valid.',
            ]);
        }

        $aset = Asset::query()
            ->where('is_active', true)
            ->whereRaw('UPPER(inventory_number) = ?', [$nomor])
            ->first();

        $ditemukan = $aset !== null;
        $baruDitandai = false;
        $nomorFinal = $aset?->inventory_number ?? $nomor;

        if ($aset !== null && ! $aset->isLabeled()) {
            $label->tandaiTerpasang($aset, $sesi->user);
            $baruDitandai = true;
        }

        $layanan->siarkanScan($sesi, $nomorFinal, $baruDitandai);

        return response()
            ->json([
                'ok' => true,
                'inventory_number' => $nomorFinal,
                'ditemukan' => $ditemukan,
                'baru_ditandai' => $baruDitandai,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function keluar(Request $request, ScannerPairingService $layanan): RedirectResponse
    {
        $sesi = $this->sesiDariCookie($request, $layanan);

        if ($sesi !== null) {
            $layanan->cabutDariHp($sesi);
        }

        return redirect()
            ->route('admin.scanner-hp.tampil')
            ->withCookie($this->cookieHapus())
            ->header('Cache-Control', 'private, no-store');
    }

    private function sesiDariCookie(Request $request, ScannerPairingService $layanan): ?ScannerSession
    {
        $token = $request->cookie(ScannerPairingService::NAMA_COOKIE);

        if (! is_string($token) || trim($token) === '') {
            return null;
        }

        return $layanan->validasiToken($token);
    }

    private function halamanBerakhir(): Response
    {
        return response()
            ->view('scanner-hp.berakhir', [], 401)
            ->withCookie($this->cookieHapus())
            ->header('Content-Security-Policy', self::CSP_SCANNER_HP)
            ->header('Cache-Control', 'private, no-store');
    }

    private function cookieHapus(): Cookie
    {
        return Cookie::create(
            name: ScannerPairingService::NAMA_COOKIE,
            value: '',
            expire: 1,
            path: self::PATH_COOKIE,
            domain: null,
            secure: false,
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }
}
