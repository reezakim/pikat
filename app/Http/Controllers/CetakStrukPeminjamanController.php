<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Filament\Admin\Resources\BorrowingResource;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\StockMovement;
use App\Support\QrLabelGenerator;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Halaman cetak struk peminjaman alat atau permintaan bahan (Nota A5, Thermal 58mm, Thermal 80mm). */
class CetakStrukPeminjamanController extends Controller
{
    private const CSP_CETAK = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    private const FORMAT_SAH = ['a6', 'a5', 'thermal58', 'thermal80'];

    public function __invoke(Request $request, Borrowing $borrowing, QrLabelGenerator $qr): Response
    {
        Gate::authorize('printReceipt', Borrowing::class);
        abort_if($request->user()->must_change_password, 403);

        $mentah = is_string($request->query('format')) ? strtolower(trim($request->query('format'))) : 'a5';
        $format = in_array($mentah, self::FORMAT_SAH, true) ? $mentah : 'a5';

        $borrowing->load([
            'user.role',
            'approver',
            'items.catalogItem.type',
            'items.catalogItem.manufacturer',
            'items.asset',
            'items.components',
            'items.checkoutInspection.inspector',
        ]);

        $adalahBahan = $borrowing->isRequest();
        $judul = $adalahBahan ? 'Bukti Permintaan Bahan' : 'Bukti Peminjaman Alat';

        $pergerakanSerah = $adalahBahan
            ? StockMovement::query()
                ->whereIn('borrowing_item_id', $borrowing->items->pluck('id'))
                ->where('type', StockMovementType::Handover)
                ->with('creator')
                ->latest('id')
                ->first()
            : null;

        $granted = $borrowing->grantedItems();

        $inspeksiSerah = $adalahBahan
            ? null
            : $granted->map(fn (BorrowingItem $item) => $item->checkoutInspection)->filter()->first();

        $waktuPinjam = $adalahBahan
            ? ($pergerakanSerah?->created_at ?? $borrowing->approved_at ?? $borrowing->requested_at)
            : ($inspeksiSerah?->completed_at ?? $borrowing->approved_at ?? $borrowing->requested_at);

        $penyerah = $adalahBahan
            ? $pergerakanSerah?->creator?->name
            : $inspeksiSerah?->inspector?->name;
        $penyetuju = $borrowing->approver?->name;
        $penanggungJawab = $penyerah ?? $penyetuju ?? '-';

        $catatan = $adalahBahan
            ? (filled($pergerakanSerah?->note) ? trim((string) $pergerakanSerah->note) : null)
            : ($granted
                ->map(fn (BorrowingItem $item): ?string => filled($item->checkoutInspection?->notes) ? trim((string) $item->checkoutInspection->notes) : null)
                ->filter()
                ->unique()
                ->implode('; ') ?: null);

        $daftarBarang = $granted->map(function (BorrowingItem $item) use ($adalahBahan): array {
            if ($adalahBahan) {
                return [
                    'nomor' => null,
                    'nama' => $item->studentName(),
                    'jumlah' => $item->quantityLabel(),
                    'kelengkapan' => null,
                ];
            }

            return [
                'nomor' => $item->asset?->inventory_number,
                'nama' => $item->staffName(),
                'jumlah' => null,
                'kelengkapan' => $item->componentText(),
            ];
        })->values()->all();

        $urlKembali = $request->user()->can('view', $borrowing)
            ? BorrowingResource::getUrl('view', ['record' => $borrowing], panel: 'admin')
            : url('/admin');

        return response()
            ->view('cetak.struk-peminjaman', [
                'borrowing' => $borrowing,
                'format' => $format,
                'judul' => $judul,
                'adalahBahan' => $adalahBahan,
                'qrSvg' => $qr->svg($borrowing->transaction_number),
                'waktuPinjam' => Waktu::tampil($waktuPinjam),
                'batasKembali' => $adalahBahan ? 'Habis pakai (tidak dikembalikan)' : Waktu::tampil($borrowing->dueAt()),
                'daftarBarang' => $daftarBarang,
                'penanggungJawab' => $penanggungJawab,
                'penyetuju' => ($penyerah !== null && $penyetuju !== null && $penyerah !== $penyetuju) ? $penyetuju : null,
                'catatan' => $catatan,
                'urlKembali' => $urlKembali,
                'waktuCetak' => Waktu::tampil(now()),
            ])
            ->header('Content-Security-Policy', self::CSP_CETAK)
            ->header('Cache-Control', 'private, no-store');
    }
}
