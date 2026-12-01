<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\AssetActions;
use App\Filament\Support\FotoBarang;
use App\Models\Asset;
use App\Support\PohonLokasi;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Aset yang kondisinya belum dipastikan secara fisik. */
class AntreanVerifikasi extends Antrean
{
    public function table(Table $table): Table
    {
        $pohon = new PohonLokasi;
        $like = '%'.addcslashes(trim((string) $this->cari), '%_\\').'%';

        $query = Asset::query()
            ->where('needs_verification', true)->where('assets.is_active', true)
            ->where(fn (Builder $query) => $query->where('inventory_number', 'ilike', $like)
                ->orWhereHas('catalogItem', fn (Builder $item) => $item->where('name', 'ilike', $like)))
            ->with(['photo', 'catalogItem.coverPhoto'])
            ->orderBy('inventory_number');

        return $this->siapkan($table, $query, 'Perlu verifikasi', 'Tidak ada aset yang perlu diverifikasi', 'Aset impor yang kondisinya belum dipastikan muncul di sini.')
            ->columns([
                Split::make([
                    ImageColumn::make('foto')->square()->imageSize(48)->grow(false)
                        ->state(fn (Asset $record): string => FotoBarang::url($record->displayPhoto())),
                    Stack::make([
                        TextColumn::make('catalogItem.name')->weight(FontWeight::SemiBold)->wrap(),
                        TextColumn::make('inventory_number')->extraAttributes(['class' => 'pikat-nomor'])->color('gray'),
                    ])->space(1),
                    Stack::make([
                        TextColumn::make('lokasi')->state(fn (Asset $record): string => $pohon->nama($record->location_id))->color('gray')->wrap(),
                        TextColumn::make('operational_status')->badge()->wrap(),
                    ])->space(1),
                    TextColumn::make('condition_status')->badge(),
                ])->from('2xl'),
            ])
            ->recordActions([AssetActions::verifikasi()->button()]);
    }
}
