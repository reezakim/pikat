<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ExtensionStatus;
use App\Filament\Admin\Actions\ExtensionActions;
use App\Models\DueExtension;
use App\Support\Waktu;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AntreanTambahWaktu extends Antrean
{
    public function table(Table $table): Table
    {
        $query = DueExtension::query()
            ->where('status', ExtensionStatus::Pending)
            ->whereHas('borrowing', fn ($borrowing) => $borrowing->search($this->cari))
            ->with(['borrowing.user', 'borrowing.items.catalogItem', 'borrowing.items.asset'])
            ->orderBy('previous_due_at');

        return $this->siapkan($table, $query, 'Tambah waktu menunggu', 'Tidak ada permintaan tambah waktu', __('peminjaman.saran_tambah_waktu'))
            ->columns($this->kolom(
                ImageColumn::make('foto')->state(fn (DueExtension $record): string => filament()->getUserAvatarUrl($record->borrowing->user)),
                TextColumn::make('borrowing.user.name'),
                TextColumn::make('borrowing.user.class_name')->placeholder('Kelas belum diisi'),
                [
                    TextColumn::make('barang')->state(fn (DueExtension $record): string => $record->borrowing->itemSummary())->wrap(),
                    TextColumn::make('nomor')
                        ->state(fn (DueExtension $record): string => $record->borrowing->transaction_number)
                        ->extraAttributes(['class' => 'pikat-nomor'])
                        ->color('gray'),
                    TextColumn::make('alasan')->state(fn (DueExtension $record): string => 'Alasan: '.$record->reason)->wrap(),
                ],
                TextColumn::make('waktu')
                    ->state(fn (DueExtension $record): string => __('peminjaman.baris_waktu_kembali_sekarang', [
                        'waktu' => Waktu::tampil($record->previous_due_at),
                        'diminta' => Waktu::tampil($record->requested_due_at),
                    ]))
                    ->color(fn (DueExtension $record): string => $record->previous_due_at->isPast() ? 'danger' : 'gray')
                    ->wrap(),
                TextColumn::make('status'),
            ))
            ->recordActions([ExtensionActions::approve(), ExtensionActions::reject()]);
    }
}
