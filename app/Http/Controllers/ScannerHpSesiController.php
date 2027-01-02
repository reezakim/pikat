<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\ScannerPairingService;
use App\Support\QrLabelGenerator;
use App\Support\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Endpoint PC Toolman untuk membuat dan mencabut sesi pairing HP Remote Scanner. */
class ScannerHpSesiController extends Controller
{
    public function buat(Request $request, ScannerPairingService $layanan, QrLabelGenerator $qr): JsonResponse
    {
        $hasil = $layanan->buatSesi($request->user());
        $sesi = $hasil['session'];
        $urlMasuk = route('admin.scanner-hp.masuk', ['token' => $hasil['token']]);

        return response()
            ->json([
                'channel_key' => $sesi->channel_key,
                'expires_at' => $sesi->expires_at->toIso8601String(),
                'expires_at_label' => Waktu::tampil($sesi->expires_at),
                'last_scan_seq' => (int) $sesi->last_scan_seq,
                'qr_svg' => $qr->svg($urlMasuk),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Status sesi aktif dan scan terakhir sebagai cadangan saat koneksi WebSocket Reverb tidak menjangkau browser. */
    public function status(Request $request, ScannerPairingService $layanan): JsonResponse
    {
        Gate::authorize('manageLabels', Asset::class);
        abort_if($request->user()->must_change_password, 403);

        $sesi = $layanan->sesiAktifMilik($request->user());

        if ($sesi === null) {
            return response()
                ->json([
                    'aktif' => false,
                    'terhubung' => false,
                    'channel_key' => null,
                    'expires_at_label' => null,
                    'last_scan_seq' => 0,
                    'last_scan_code' => null,
                    'last_scan_at' => null,
                ])
                ->header('Cache-Control', 'private, no-store');
        }

        return response()
            ->json([
                'aktif' => true,
                'terhubung' => $sesi->sudahTerhubung(),
                'channel_key' => $sesi->channel_key,
                'expires_at_label' => Waktu::tampil($sesi->expires_at),
                'last_scan_seq' => (int) $sesi->last_scan_seq,
                'last_scan_code' => $sesi->last_scan_code,
                'last_scan_at' => $sesi->last_scan_at?->toIso8601String(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function cabut(Request $request, ScannerPairingService $layanan): JsonResponse
    {
        Gate::authorize('manageLabels', Asset::class);
        abort_if($request->user()->must_change_password, 403);

        $layanan->cabutSemuaAktif($request->user());

        return response()
            ->json(['ok' => true])
            ->header('Cache-Control', 'private, no-store');
    }
}
