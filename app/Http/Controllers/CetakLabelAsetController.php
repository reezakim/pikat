<?php

namespace App\Http\Controllers;

use App\Filament\Admin\Resources\AssetResource;
use App\Models\Asset;
use App\Services\LabelAsetService;
use App\Support\QrLabelGenerator;
use App\Support\Ringkas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Halaman cetak stiker QR grid A4 (3x8 = 24 stiker/lembar) dan konfirmasi pemasangan. */
class CetakLabelAsetController extends Controller
{
    private const CSP_CETAK = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    public function tampil(Request $request, QrLabelGenerator $qr): Response
    {
        Gate::authorize('manageLabels', Asset::class);
        abort_if($request->user()->must_change_password, 403);

        $mulai = $this->bacaMulai($request->query('mulai'));
        $idsDipilih = $this->bacaIds($request->query('ids'));

        $dariAntrean = $idsDipilih === null;
        $totalAntrean = null;

        if ($dariAntrean) {
            $query = Asset::query()
                ->where('is_active', true)
                ->whereNotNull('label_queued_at');

            $totalAntrean = (clone $query)->count();
            $aset = $query
                ->with(['catalogItem.type', 'catalogItem.manufacturer', 'location'])
                ->orderBy('inventory_number')
                ->limit(LabelAsetService::MAKS_CETAK)
                ->get();
        } else {
            $aset = Asset::query()
                ->whereKey($idsDipilih)
                ->with(['catalogItem.type', 'catalogItem.manufacturer', 'location'])
                ->orderBy('inventory_number')
                ->get();
        }

        $items = $aset->map(fn (Asset $unit): array => [
            'id' => $unit->id,
            'inventory_number' => $unit->inventory_number,
            'nama' => Ringkas::nama($unit->catalogItem),
            'lokasi' => $unit->location?->name ?? '-',
            'qr_svg' => $qr->svg($unit->inventory_number),
        ])->values();

        $halaman = [];

        if ($items->isNotEmpty()) {
            $slot = [
                ...array_fill(0, $mulai - 1, null),
                ...$items->all(),
            ];
            $halaman = array_chunk($slot, LabelAsetService::SLOT_PER_HALAMAN);
        }

        return response()
            ->view('cetak.label-aset', [
                'halaman' => $halaman,
                'items' => $items,
                'mulai' => $mulai,
                'idsParam' => $idsDipilih === null ? null : implode(',', $idsDipilih),
                'dariAntrean' => $dariAntrean,
                'totalAntrean' => $totalAntrean,
                'urlAset' => AssetResource::getUrl('index', panel: 'admin'),
                'maksCetak' => LabelAsetService::MAKS_CETAK,
            ])
            ->header('Content-Security-Policy', self::CSP_CETAK)
            ->header('Cache-Control', 'private, no-store');
    }

    public function tandaiTerpasang(Request $request, LabelAsetService $layanan): RedirectResponse
    {
        Gate::authorize('manageLabels', Asset::class);
        abort_if($request->user()->must_change_password, 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.LabelAsetService::MAKS_CETAK],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $aset = Asset::query()->whereKey($data['ids'])->get();
        $jumlah = $layanan->tandaiTerpasang($aset, $request->user());

        return redirect()
            ->route('admin.aset.cetak-label')
            ->with('status', "{$jumlah} label aset ditandai sudah ditempel.");
    }

    private function bacaMulai(mixed $nilai): int
    {
        if ($nilai === null || $nilai === '') {
            return 1;
        }

        if (! is_scalar($nilai) || preg_match('/^\d+$/', (string) $nilai) !== 1) {
            abort(422, 'Parameter mulai harus berupa angka 1 sampai 24.');
        }

        $angka = (int) $nilai;

        if ($angka < 1 || $angka > LabelAsetService::SLOT_PER_HALAMAN) {
            abort(422, 'Parameter mulai harus antara 1 sampai 24.');
        }

        return $angka;
    }

    /** @return list<int>|null */
    private function bacaIds(mixed $nilai): ?array
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        if (! is_string($nilai)) {
            abort(422, 'Format parameter ids tidak valid.');
        }

        $bagian = array_map('trim', explode(',', $nilai));
        $ids = [];

        foreach ($bagian as $token) {
            if (preg_match('/^[1-9]\d*$/', $token) !== 1) {
                abort(422, 'Daftar ID aset harus berupa angka bulat positif.');
            }

            $ids[] = (int) $token;
        }

        $ids = array_values(array_unique($ids));

        if (count($ids) > LabelAsetService::MAKS_CETAK) {
            abort(422, 'Maksimal '.LabelAsetService::MAKS_CETAK.' aset per sekali cetak.');
        }

        return $ids;
    }
}
