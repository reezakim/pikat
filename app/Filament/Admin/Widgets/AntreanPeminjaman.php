<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingStatus;
use App\Models\Borrowing;
use App\Support\Waktu;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

abstract class AntreanPeminjaman extends Antrean
{
    abstract protected function status(): BorrowingStatus;

    abstract protected function tombol(): Action;

    /** @return array{judul: string, kosong: string, saran: string} */
    abstract protected function teks(): array;

    public function table(Table $table): Table
    {
        $query = Borrowing::query()
            ->where('status', $this->status())
            ->search($this->cari)
            ->with(['user', 'items.catalogItem', 'items.asset'])
            ->orderByRaw('COALESCE(approved_due_at, requested_due_at, requested_at)');

        return $this->siapkan($table, $query, ...$this->teks())
            ->columns($this->kolom(
                ImageColumn::make('foto')->state(fn (Borrowing $record): string => filament()->getUserAvatarUrl($record->user)),
                TextColumn::make('user.name'),
                TextColumn::make('user.class_name')->placeholder('Kelas belum diisi'),
                [
                    TextColumn::make('barang')->state(fn (Borrowing $record): string => $record->itemSummary())->wrap(),
                    TextColumn::make('unit')
                        ->state(fn (Borrowing $record): string => $record->items->pluck('asset.inventory_number')->filter()->implode(', ') ?: $record->transaction_number)
                        ->extraAttributes(['class' => 'pikat-nomor'])
                        ->color('gray')
                        ->wrap(),
                    TextColumn::make('batas')
                        ->state(fn (Borrowing $record): ?string => $record->status === BorrowingStatus::PendingApproval ? $record->cutoffLabel() : null)
                        ->badge()
                        ->color('warning')
                        ->icon(Heroicon::Clock),
                ],
                TextColumn::make('tenggat')
                    ->state(fn (Borrowing $record): string => match (true) {
                        $record->isRequest() => __('peminjaman.baris_tanpa_waktu_kembali', ['waktu' => Waktu::tampil($record->requested_at)]),
                        $record->isPastDue() => __('peminjaman.baris_terlambat', ['waktu' => Waktu::tampil($record->dueAt())]),
                        default => __('peminjaman.baris_waktu_kembali', ['waktu' => Waktu::tampil($record->dueAt())]),
                    })
                    ->color(fn (Borrowing $record): string => $record->isPastDue() ? 'danger' : 'gray')
                    ->wrap(),
                TextColumn::make('status'),
            ))
            ->recordActions([$this->tombol()]);
    }
}
