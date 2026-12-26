<?php

namespace App\Filament\Support;

use App\Enums\BorrowingItemStatus;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Support\Waktu;
use Illuminate\Support\Collection;

/** Isi tabel barang di rincian Pengajuan: satu tabel per kelompok, satu baris per unit. */
class RincianBarang
{
    private const KOLOM = [
        'jumlah' => 'Jumlah', 'unit' => 'Unit', 'status' => 'Status', 'kelengkapan' => 'Kelengkapan', 'diterima' => 'Diterima', 'diperiksa' => 'Diperiksa', 'catatan' => 'Catatan',
    ];

    /**
     * Kolom yang kosong di semua baris tidak disertakan.
     *
     * @return list<array{judul: string, jenis: ?string, kurang: ?string, batas: ?string, kolom: array<string, string>, baris: list<array<string, mixed>>}>
     */
    public static function tabel(Borrowing $pinjaman): array
    {
        $judul = $pinjaman->itemNames(forStudent: true);
        $nama = $pinjaman->itemNames();
        $disetujui = $pinjaman->grantedItems();

        return $pinjaman->items->toBase()->groupBy(fn (BorrowingItem $item): string => $item->groupKey())
            ->map(function (Collection $items) use ($pinjaman, $judul, $nama, $disetujui): array {
                $baris = $pinjaman->isRequest() ? $items->map(self::permintaan(...)) : self::unit($items, $nama, $judul[$items->first()->id]);
                // Satu jenis untuk semua unit cukup disebut sekali di judul.
                $jenis = $baris->pluck('nama')->filter()->unique();
                $diberi = $items->whereIn('id', $disetujui->pluck('id'))->count();

                return [
                    'judul' => $judul[$items->first()->id],
                    'jenis' => $jenis->count() === 1 ? $jenis->first() : null,
                    'kurang' => $pinjaman->isRequest() || $diberi === $items->count() ? null : "diminta {$items->count()}, disetujui {$diberi}",
                    'batas' => $items->map(fn (BorrowingItem $item): ?string => $item->cutoffLabel())->filter()->first(),
                    'kolom' => array_filter(self::KOLOM, fn (string $kolom): bool => $baris->contains(fn (array $satu): bool => filled($satu[$kolom] ?? null)), ARRAY_FILTER_USE_KEY),
                    'baris' => $baris->values()->all(),
                ];
            })->values()->all();
    }

    /**
     * Unit yang belum dipilih atau tidak diberikan tidak punya nomor, jadi cukup satu baris per status.
     *
     * @param  Collection<int, BorrowingItem>  $items
     * @param  array<int, string>  $nama
     */
    private static function unit(Collection $items, array $nama, string $judul): Collection
    {
        [$punya, $tanpa] = $items->partition(fn (BorrowingItem $item): bool => $item->asset !== null);

        return $punya->sortBy('asset.inventory_number', SORT_NATURAL)->map(fn (BorrowingItem $item): array => [
            'unit' => $item->asset->inventory_number,
            'nama' => $nama[$item->id] === $judul ? null : $nama[$item->id],
            'status' => $item->item_status,
            'kelengkapan' => self::kelengkapan($item),
            'diterima' => self::waktu($item->returnInspection?->received_at),
            'diperiksa' => self::waktu($item->returnInspection?->completed_at),
            'catatan' => $item->returnInspection?->notes,
            'riwayat' => $item->followUp?->historyLine(auth()->user()),
        ])->values()->concat($tanpa->groupBy(fn (BorrowingItem $item): string => $item->item_status->value)->map(fn (Collection $sama): array => [
            'unit' => "{$sama->count()} unit ".($sama->first()->item_status === BorrowingItemStatus::Rejected ? 'tidak diberikan' : 'belum dipilih'),
            'tanpa' => true,
            'status' => $sama->first()->item_status,
        ])->values());
    }

    /** Hasilnya, ditambah catatan kerusakan atau alasan ditutup. */
    private static function kelengkapan(BorrowingItem $item): ?string
    {
        $catatan = $item->components->pluck('notes')->filter();

        return $item->componentText() === null ? null : $item->componentText().($catatan->isEmpty() ? '' : ". {$catatan->implode('. ')}");
    }

    /** @return array<string, mixed> */
    private static function permintaan(BorrowingItem $item): array
    {
        return ['jumlah' => ucfirst($item->quantityDetail()), 'status' => $item->item_status];
    }

    private static function waktu(mixed $waktu): ?string
    {
        return $waktu === null ? null : Waktu::tampil($waktu);
    }
}
