<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\FollowUpStatus;
use App\Filament\Admin\Actions\FollowUpActions;
use App\Filament\Support\FotoBarang;
use App\Models\FollowUp;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AntreanRusak extends Antrean
{
    protected function sebutan(): string
    {
        return 'Rusak';
    }

    protected function nada(): string
    {
        return 'bahaya';
    }

    public function table(Table $table): Table
    {
        $tipe = $this->tipeDipilih();

        $query = FollowUp::query()
            ->where('status', FollowUpStatus::Open)
            ->whereHas('borrowingItem.borrowing', fn (Builder $borrowing) => $borrowing
                ->when($tipe !== null, fn (Builder $q) => $q->where('type', $tipe))
                ->search($this->cari))
            ->with([
                'student',
                'asset.photo',
                'borrowingItem.catalogItem.coverPhoto',
                'borrowingItem.catalogItem.type',
                'borrowingItem.borrowing',
            ])
            ->orderBy('id');

        return $this->siapkan($table, $query, 'Rusak, belum diteruskan', 'Tidak ada kerusakan yang perlu diteruskan', 'Barang yang rusak saat diperiksa muncul di sini.')
            ->recordActions([FollowUpActions::forward()]);
    }

    /** @param  FollowUp  $record */
    protected function baris(Model $record): array
    {
        $catalogItem = $record->borrowingItem->catalogItem;

        return [
            ...$this->peminjam($record->student),
            'nomor' => $record->borrowingItem->borrowing->transaction_number,
            'tag' => $this->tagJenis($record->borrowingItem->borrowing),
            'thumbs' => [
                'daftar' => [[
                    'url' => FotoBarang::url($record->asset?->photo ?? $catalogItem->coverPhoto, $catalogItem),
                    'alt' => '',
                ]],
                'sisa' => 0,
            ],
            'barang' => [[
                'nama' => $this->namaJenis($catalogItem, 'borrowingItem.catalogItem'),
                'nomor' => $record->asset->inventory_number,
            ]],
            'catatan' => 'Catatan: '.$record->damage_notes,
            'waktu' => 'Dicatat: '.Waktu::tampil($record->created_at),
        ];
    }
}
