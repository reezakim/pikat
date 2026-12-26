<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingItemStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use App\Models\BorrowingItem;
use App\Support\Waktu;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Satu baris per unit, karena pemeriksaan dilakukan per unit. */
class AntreanPemeriksaan extends Antrean
{
    public function table(Table $table): Table
    {
        $query = BorrowingItem::query()
            ->whereIn('item_status', [BorrowingItemStatus::ReturnReceived, BorrowingItemStatus::InspectionPending])
            ->whereHas('borrowing', fn ($borrowing) => $borrowing->search($this->cari))
            ->with(['borrowing.user', 'borrowing.items.catalogItem', 'borrowing.items.asset', 'catalogItem', 'asset', 'returnInspection'])
            ->oldest('updated_at');

        return $this->siapkan($table, $query, 'Menunggu pemeriksaan', 'Tidak ada barang yang perlu diperiksa', 'Barang yang sudah diterima kembali muncul di sini.')
            ->columns($this->kolom(
                ImageColumn::make('foto')->state(fn (BorrowingItem $record): string => filament()->getUserAvatarUrl($record->borrowing->user)),
                TextColumn::make('borrowing.user.name'),
                TextColumn::make('borrowing.user.class_name')->placeholder('Kelas belum diisi'),
                [
                    TextColumn::make('catalogItem.name')->wrap(),
                    TextColumn::make('asset.inventory_number')->extraAttributes(['class' => 'pikat-nomor'])->color('gray'),
                ],
                TextColumn::make('diterima')
                    ->state(fn (BorrowingItem $record): string => __('peminjaman.baris_diterima', [
                        'diterima' => Waktu::tampil($record->returnInspection?->received_at),
                        'waktu' => Waktu::tampil($record->borrowing->dueAt()),
                    ]))
                    ->color('gray')
                    ->wrap(),
                TextColumn::make('item_status'),
            ))
            ->recordActions([BorrowingActions::inspect(), BorrowingActions::inspectMany()]);
    }
}
