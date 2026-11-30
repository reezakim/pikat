<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\FollowUpStatus;
use App\Filament\Admin\Actions\FollowUpActions;
use App\Models\FollowUp;
use App\Support\Waktu;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AntreanRusak extends Antrean
{
    public function table(Table $table): Table
    {
        $query = FollowUp::query()
            ->where('status', FollowUpStatus::Open)
            ->whereHas('borrowingItem.borrowing', fn ($borrowing) => $borrowing->search($this->cari))
            ->with(['student', 'asset', 'borrowingItem.catalogItem'])
            ->orderBy('id');

        return $this->siapkan($table, $query, 'Rusak, belum diteruskan', 'Tidak ada kerusakan yang perlu diteruskan', 'Barang yang rusak saat diperiksa muncul di sini.')
            ->columns($this->kolom(
                ImageColumn::make('foto')->state(fn (FollowUp $record): string => filament()->getUserAvatarUrl($record->student)),
                TextColumn::make('student.name'),
                TextColumn::make('student.class_name')->placeholder('Kelas belum diisi'),
                [
                    TextColumn::make('borrowingItem.catalogItem.name')->wrap(),
                    TextColumn::make('asset.inventory_number')->extraAttributes(['class' => 'pikat-nomor'])->color('gray'),
                    TextColumn::make('catatan')->state(fn (FollowUp $record): string => 'Catatan: '.$record->damage_notes)->wrap(),
                ],
                TextColumn::make('dicatat')->state(fn (FollowUp $record): string => 'Dicatat: '.Waktu::tampil($record->created_at))->color('gray')->wrap(),
                TextColumn::make('status'),
            ))
            ->recordActions([FollowUpActions::forward()]);
    }
}
