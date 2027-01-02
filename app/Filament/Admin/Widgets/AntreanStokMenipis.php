<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\StockActions;
use App\Filament\Support\FotoBarang;
use App\Models\StockBalance;
use App\Support\KataCari;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Jenis dengan saldo di ambang atau di bawahnya. Jenis tanpa ambang tidak pernah muncul. */
class AntreanStokMenipis extends Antrean
{
    protected function sebutan(): string
    {
        return 'Stok menipis';
    }

    protected function nada(): string
    {
        return 'tunggu';
    }

    public function table(Table $table): Table
    {
        $query = StockBalance::query()->low()
            ->whereHas('catalogItem', fn (Builder $item) => collect(KataCari::pisah($this->cari))->each(fn (string $kata) => $item->matching($kata)))
            ->with(['catalogItem.coverPhoto', 'catalogItem.type'])
            ->orderBy('quantity')->orderBy('id');

        return $this->siapkan($table, $query, 'Stok menipis', 'Tidak ada stok yang menipis', 'Barang habis pakai yang saldonya mencapai ambang muncul di sini.')
            ->recordActions([StockActions::tambah()->button()]);
    }

    /** @param  StockBalance  $record */
    protected function baris(Model $record): array
    {
        return [
            'foto' => FotoBarang::url($record->catalogItem->coverPhoto, $record->catalogItem),
            'kotak' => true,
            'judul' => $this->namaJenis($record->catalogItem),
            'catatan' => 'Sisa '.$record->label().', ambang '.$record->label($record->catalogItem->low_stock_threshold),
            'lencana' => [$record->quantity === 0 ? ['teks' => 'Habis', 'warna' => 'danger'] : ['teks' => 'Menipis', 'warna' => 'warning']],
        ];
    }
}
