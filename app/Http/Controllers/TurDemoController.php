<?php

namespace App\Http\Controllers;

use App\Models\DemoRoom;
use App\Services\RuangDemo;
use App\Services\TurRuang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Status tur ruang sendiri (P36), dipanggil resources/js/pikat-tur.js. Rutenya hanya ada bila fitur demo menyala. */
class TurDemoController extends Controller
{
    public function __invoke(Request $request, TurRuang $tur): JsonResponse
    {
        abort_unless(RuangDemo::aktif() && $request->user()->demo_room_id !== null, 403);

        $isi = $request->validate([
            'aksi' => ['required', Rule::in(['baca', 'mulai', 'langkah', 'lewati', 'keluar', 'lanjutkan', 'tutup'])],
            'langkah' => ['required_if:aksi,langkah', 'string', 'max:40'],
        ]);

        return response()->json(DB::transaction(function () use ($request, $tur, $isi): array {
            // Dua tab bisa menulis bersamaan.
            $ruang = DemoRoom::query()->when($isi['aksi'] !== 'baca', fn ($query) => $query->lockForUpdate())->findOrFail($request->user()->demo_room_id);

            match ($isi['aksi']) {
                'baca' => null,
                'mulai' => $tur->mulai($ruang),
                'langkah' => $tur->langkah($ruang, $isi['langkah']),
                'lewati' => $tur->lewatiBab($ruang),
                'keluar' => $tur->keluar($ruang),
                'lanjutkan' => $tur->lanjutkan($ruang),
                'tutup' => $tur->tutup($ruang),
            };

            return $tur->keadaan($ruang);
        }));
    }
}
