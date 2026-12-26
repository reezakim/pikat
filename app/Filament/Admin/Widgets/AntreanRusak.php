<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\FollowUpStatus;
use App\Filament\Admin\Actions\FollowUpActions;
use App\Models\FollowUp;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AntreanRusak extends Antrean
{
    protected function sebutan(): string
    {
        return 'Rusak';
    }

    public function table(Table $table): Table
    {
        $query = FollowUp::query()
            ->where('status', FollowUpStatus::Open)
            ->whereHas('borrowingItem.borrowing', fn ($borrowing) => $borrowing->search($this->cari))
            ->with(['student', 'asset', 'borrowingItem.catalogItem', 'borrowingItem.borrowing'])
            ->orderBy('id');

        return $this->siapkan($table, $query, 'Rusak, belum diteruskan', 'Tidak ada kerusakan yang perlu diteruskan', 'Barang yang rusak saat diperiksa muncul di sini.')
            ->recordActions([FollowUpActions::forward()]);
    }

    /** @param  FollowUp  $record */
    protected function baris(Model $record): array
    {
        return [
            ...$this->peminjam($record->student),
            'nomor' => $record->borrowingItem->borrowing->transaction_number,
            'barang' => [['nama' => $this->namaJenis($record->borrowingItem->catalogItem, 'borrowingItem.catalogItem'), 'nomor' => $record->asset->inventory_number]],
            'catatan' => 'Catatan: '.$record->damage_notes,
            'waktu' => 'Dicatat: '.Waktu::tampil($record->created_at),
        ];
    }
}
