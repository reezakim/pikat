<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ExtensionStatus;
use App\Filament\Admin\Actions\ExtensionActions;
use App\Models\DueExtension;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AntreanTambahWaktu extends Antrean
{
    protected function sebutan(): string
    {
        return 'Tambah waktu';
    }

    public function table(Table $table): Table
    {
        $query = DueExtension::query()
            ->where('status', ExtensionStatus::Pending)
            ->whereHas('borrowing', fn ($borrowing) => $borrowing->search($this->cari))
            ->with(['borrowing.user', 'borrowing.items.catalogItem.coverPhoto', 'borrowing.items.asset'])
            ->orderBy('previous_due_at');

        return $this->siapkan($table, $query, 'Tambah waktu menunggu', 'Tidak ada permintaan tambah waktu', __('peminjaman.saran_tambah_waktu'))
            ->recordActions([ExtensionActions::approve(), ExtensionActions::reject()]);
    }

    /** @param  DueExtension  $record */
    protected function baris(Model $record): array
    {
        return [
            ...$this->peminjam($record->borrowing->user),
            ...$this->gambar($record->borrowing->user, $record->borrowing->grantedItems()),
            'nomor' => $record->borrowing->transaction_number,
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
