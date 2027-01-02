<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ExtensionStatus;
use App\Filament\Admin\Actions\ExtensionActions;
use App\Models\DueExtension;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AntreanTambahWaktu extends Antrean
{
    protected function sebutan(): string
    {
        return 'Tambah waktu';
    }

    protected function nada(): string
    {
        return 'tunggu';
    }

    public function table(Table $table): Table
    {
        $tipe = $this->tipeDipilih();

        $query = DueExtension::query()
            ->where('status', ExtensionStatus::Pending)
            ->whereHas('borrowing', fn (Builder $borrowing) => $borrowing
                ->when($tipe !== null, fn (Builder $q) => $q->where('type', $tipe))
                ->search($this->cari))
            ->with([
                'borrowing.user',
                'borrowing.items.catalogItem.coverPhoto',
                'borrowing.items.catalogItem.type',
                'borrowing.items.asset.photo',
            ])
            ->orderBy('previous_due_at');

        return $this->siapkan($table, $query, 'Tambah waktu menunggu', 'Tidak ada permintaan tambah waktu', __('peminjaman.saran_tambah_waktu'))
            ->recordActions([ExtensionActions::approve(), ExtensionActions::reject()]);
    }

    /** @param  DueExtension  $record */
    protected function baris(Model $record): array
    {
        return [
            ...$this->peminjam($record->borrowing->user),
            'nomor' => $record->borrowing->transaction_number,
            'tag' => $this->tagJenis($record->borrowing),
            'thumbs' => $this->thumbnailBarang($record->borrowing->grantedItems()),
            'barang' => $this->barang($record->borrowing),
            'catatan' => 'Alasan: '.$record->reason,
            'waktu' => __('peminjaman.baris_waktu_kembali_sekarang', [
                'waktu' => Waktu::tampil($record->previous_due_at),
                'diminta' => Waktu::tampil($record->requested_due_at),
            ]),
            'terlambat' => $record->previous_due_at->isPast(),
        ];
    }
}
