<?php

namespace App\Notifications;

use App\Enums\BorrowingItemStatus;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\User;
use App\Support\Waktu;

/** Toolman: barang belum kembali setelah waktu kembali lewat (pikat:periksa-terlambat). */
class BarangTerlambat extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing(['user', 'items.catalogItem']);
    }

    public function judul(): string
    {
        return 'Lewat waktu kembali';
    }

    public function isi(): string
    {
        $barang = $this->pinjaman->items
            ->filter(fn (BorrowingItem $item): bool => $item->item_status === BorrowingItemStatus::Issued)
            ->map(fn (BorrowingItem $item): string => $item->staffName())->unique()->implode(', ');

        return "{$barang} yang dipinjam ".self::siswa($this->pinjaman->user).' belum kembali. '
            .__('peminjaman.waktu_kembali').': '.Waktu::tampil($this->pinjaman->approved_due_at).'.';
    }

    public function isiPush(): string
    {
        return 'Ada barang yang belum kembali. Cek Meja Toolman.';
    }

    public function tautan(): string
    {
        return self::tautanPetugas($this->pinjaman);
    }

    public function siswaTerkait(): ?User
    {
        return $this->pinjaman->user;
    }

    protected function ikon(): string
    {
        return 'heroicon-o-exclamation-triangle';
    }

    protected function warna(): string
    {
        return 'danger';
    }
}
