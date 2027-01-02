<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\LabelAsetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Mencatat pemindaian stiker QR aset dan menandai labeled_at otomatis bila belum terpasang. */
class ScanLabelAsetController extends Controller
{
    private const POLA_NOMOR = '/^[A-Z0-9][A-Z0-9._\/-]{1,63}$/';

    public function __invoke(Request $request, LabelAsetService $layanan): JsonResponse
    {
        Gate::authorize('manageLabels', Asset::class);
        abort_if($request->user()->must_change_password, 403);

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

        if ($aset === null) {
            return response()
                ->json([
                    'ditemukan' => false,
                    'inventory_number' => $nomor,
                    'baru_ditandai' => false,
                ])
                ->header('Cache-Control', 'private, no-store');
        }

        $baruDitandai = false;

        if (! $aset->isLabeled()) {
            $layanan->tandaiTerpasang($aset, $request->user());
            $baruDitandai = true;
        }

        return response()
            ->json([
                'ditemukan' => true,
                'inventory_number' => $aset->inventory_number,
                'baru_ditandai' => $baruDitandai,
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
