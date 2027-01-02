<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Models\Borrowing;
use App\Support\Waktu;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
            ->when($this->tipeDipilih(), fn (Builder $query, BorrowingType $tipe) => $query->where('type', $tipe))
            ->search($this->cari)
            ->with([
                'user',
                'items.catalogItem.coverPhoto',
                'items.catalogItem.type',
                'items.asset.photo',
                'items.components',
            ])
            ->orderByRaw('COALESCE(approved_due_at, requested_due_at, requested_at)');

        return $this->siapkan($table, $query, ...$this->teks())
            ->recordActions([$this->tombol()]);
    }

    /** @param  Borrowing  $record */
    protected function baris(Model $record): array
    {
        $batas = $record->status === BorrowingStatus::PendingApproval ? $record->cutoffLabel() : null;
        $minta = $record->isRequest();

        return [
            ...$this->peminjam($record->user),
            'nomor' => $record->transaction_number,
            'tag' => $this->tagJenis($record),
            'thumbs' => $this->thumbnailBarang($record->grantedItems()),
            'barang' => $this->barang($record),
            'lencana' => $batas === null ? [] : [['teks' => $batas, 'warna' => 'warning', 'ikon' => Heroicon::Clock]],
            'waktu' => match (true) {
                $minta => 'Habis pakai',
                $record->isPastDue() => __('peminjaman.baris_terlambat', ['waktu' => Waktu::dekat($record->dueAt())]),
                default => __('peminjaman.baris_waktu_kembali', ['waktu' => Waktu::dekat($record->dueAt())]),
            },
            'waktu_sub' => $minta ? __('peminjaman.baris_tanpa_waktu_kembali', ['waktu' => Waktu::dekat($record->requested_at)]) : null,
            'terlambat' => $record->isPastDue(),
        ];
    }
}
