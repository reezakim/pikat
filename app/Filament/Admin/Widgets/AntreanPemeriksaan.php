<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingItemStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Support\Ringkas;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Satu baris per transaksi. Angka di judulnya jumlah unit, karena tiap unit diperiksa. */
class AntreanPemeriksaan extends Antrean
{
    protected function sebutan(): string
    {
        return 'Pemeriksaan';
    }

    protected function nada(): string
    {
        return 'periksa';
    }

    public function table(Table $table): Table
    {
        $menunggu = fn ($items) => $items->whereIn('item_status', BorrowingItemStatus::awaitingInspection());
        $tipe = $this->tipeDipilih();

        $query = Borrowing::query()
            ->whereHas('items', $menunggu)
            ->when($tipe !== null, fn (Builder $query) => $query->where('type', $tipe))
            ->search($this->cari)
            ->with([
                'user',
                'items.catalogItem.coverPhoto',
                'items.catalogItem.type',
                'items.asset.photo',
                'items.returnInspection',
                'items.components',
            ])
            ->withMin(['items as menunggu_sejak' => $menunggu], 'updated_at')
            ->oldest('menunggu_sejak')->orderBy('id');

        $unit = $menunggu(BorrowingItem::query())
            ->whereHas('borrowing', fn (Builder $borrowing) => $borrowing
                ->when($tipe !== null, fn (Builder $q) => $q->where('type', $tipe))
                ->search($this->cari))
            ->count();

        return $this->siapkan($table, $query, 'Menunggu pemeriksaan', 'Tidak ada barang yang perlu diperiksa', 'Barang yang sudah diterima kembali muncul di sini.', "({$unit})")
            ->recordActions([BorrowingActions::inspectMany(), BorrowingActions::inspect(), BorrowingActions::components()]);
    }

    /** @param  Borrowing  $record */
    protected function baris(Model $record): array
    {
        $nama = $record->itemNames();
        $menunggu = $record->items->whereIn('item_status', BorrowingItemStatus::awaitingInspection());

        return [
            ...$this->peminjam($record->user),
            'nomor' => $record->transaction_number,
            'tag' => $this->tagJenis($record),
            'thumbs' => $this->thumbnailBarang($menunggu),
            'barang' => $menunggu->groupBy(fn (BorrowingItem $item): string => $nama[$item->id])
                ->map(fn (Collection $sama, string $satu): array => [
                    'jumlah' => "{$sama->count()}x", 'nama' => $satu, 'nomor' => Ringkas::nomor($sama->pluck('asset.inventory_number')),
                ])->values()->all(),
            // Unit yang tertahan, digabung bila masalahnya sama: "Adaptor belum kembali: PIKAT-PERA-063".
            'lencana' => $menunggu->flatMap(fn (BorrowingItem $item) => $item->components->filter->isUnresolved()
                ->map(fn (BorrowingComponent $satu): array => ['teks' => $satu->problem(), 'nomor' => $item->asset->inventory_number, 'status' => $satu->verification_status]))
                ->groupBy('teks')->map(fn ($sama, string $teks): array => [
                    'teks' => "{$teks}: ".Ringkas::nomor($sama->pluck('nomor')), 'warna' => $sama->first()['status']->getColor(), 'ikon' => $sama->first()['status']->getIcon(),
                ])->values()->all(),
            'waktu' => __('peminjaman.baris_diterima', [
                'diterima' => Waktu::dekat($menunggu->min('returnInspection.received_at')),
                'waktu' => Waktu::dekat($record->dueAt()),
            ]),
        ];
    }
}
