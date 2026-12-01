<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\StockActions;
use App\Filament\Support\FotoBarang;
use App\Models\StockBalance;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
            ->columns([
                Split::make([
                    ImageColumn::make('foto')->square()->imageSize(48)->grow(false)
                        ->state(fn (StockBalance $record): string => FotoBarang::url($record->catalogItem->coverPhoto)),
                    Stack::make([
                        TextColumn::make('catalogItem.name')->weight(FontWeight::SemiBold)->wrap(),
                        TextColumn::make('catalogItem.category.name')->color('gray'),
                    ])->space(1),
                    Stack::make([
                        TextColumn::make('saldo')->state(fn (StockBalance $record): string => 'Sisa '.$record->label())->wrap(),
                        TextColumn::make('ambang')->color('gray')
                            ->state(fn (StockBalance $record): string => 'Ambang '.$record->label($record->catalogItem->low_stock_threshold)),
                    ])->space(1),
                    TextColumn::make('keadaan')->badge()
                        ->state(fn (StockBalance $record): string => $record->quantity === 0 ? 'Habis' : 'Menipis')
                        ->color(fn (StockBalance $record): string => $record->quantity === 0 ? 'danger' : 'warning'),
                ])->from('2xl'),
            ])
            ->recordActions([StockActions::tambah()->button()]);
    }
}
