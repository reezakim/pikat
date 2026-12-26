<?php

namespace App\Filament\Admin\Widgets;

use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Support\Grafik;
use App\Support\Ringkas;

class GrafikBarangTeratas extends GrafikKaprog
{
    protected ?string $heading = '5 barang paling sering dipinjam';

    protected ?string $description = 'Unit pada transaksi yang disetujui, sejak awal.';

    protected ?string $emptyStateHeading = 'Belum ada barang yang dipinjam.';

    protected ?string $emptyStateDescription = 'Grafik muncul setelah ada peminjaman yang disetujui.';

    protected function hitung(): array
    {
        $barang = BorrowingItem::query()->toBase()
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'borrowing_items.catalog_item_id')
            ->whereNotNull('borrowings.approved_at')
            ->where('borrowing_items.borrowing_type', BorrowingItem::TYPE_LOAN)
            ->groupBy('catalog_items.id')
            ->selectRaw('catalog_items.*, count(*) AS jumlah')
            ->orderByDesc('jumlah')->orderBy('catalog_items.name')->limit(5)->get();
        $nama = Ringkas::daftarNama(CatalogItem::hydrate($barang->all()));

        return $barang->isEmpty() ? [] : [
            'labels' => $barang->map(fn ($baris) => Grafik::label($nama[$baris->id], $baris->jumlah))->all(),
            'datasets' => [[
                'label' => 'Kali dipinjam',
                'data' => $barang->map(fn ($baris) => (int) $baris->jumlah)->all(),
                'backgroundColor' => Grafik::PRIMER,
                'borderWidth' => 0,
            ]],
        ];
    }
}
