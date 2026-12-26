<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\StockActions;
use App\Filament\Support\FotoBarang;
use App\Models\StockBalance;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Jenis dengan saldo di ambang atau di bawahnya. Jenis tanpa ambang tidak pernah muncul. */
class AntreanStokMenipis extends Antrean
{
    public function table(Table $table): Table
    {
        $like = '%'.addcslashes(trim((string) $this->cari), '%_\\').'%';

        $query = StockBalance::query()->low()
            ->whereHas('catalogItem', fn (Builder $item) => $item->where('name', 'ilike', $like))
            ->with(['catalogItem.category', 'catalogItem.coverPhoto'])
            ->orderBy('quantity')->orderBy('id');

        return $this->siapkan($table, $query, 'Stok menipis', 'Tidak ada stok yang menipis', 'Barang habis pakai yang saldonya mencapai ambang muncul di sini.')
            ->recordActions([StockActions::tambah()->button()]);
    }

    /** @param  StockBalance  $record */
    protected function baris(Model $record): array
    {
        return [
            'foto' => FotoBarang::url($record->catalogItem->coverPhoto),
            'kotak' => true,
            'judul' => $this->namaJenis($record->catalogItem),
            'bawah' => $record->catalogItem->category->name,
            'catatan' => 'Sisa '.$record->label().', ambang '.$record->label($record->catalogItem->low_stock_threshold),
            'lencana' => [$record->quantity === 0 ? ['teks' => 'Habis', 'warna' => 'danger'] : ['teks' => 'Menipis', 'warna' => 'warning']],
        ];
    }
}
