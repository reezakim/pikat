<?php

namespace App\Notifications;

use App\Enums\BorrowingItemStatus;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Services\SanctionService;
use App\Support\Waktu;

/** Peminjam: barangnya belum kembali setelah waktu kembali lewat (pikat:periksa-terlambat). */
class WaktuKembaliLewat extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing(['user', 'items.catalogItem']);
    }

    public function judul(): string
    {
        return 'Waktu kembali sudah lewat';
    }

    public function isi(): string
    {
        $barang = $this->pinjaman->items
            ->filter(fn (BorrowingItem $item): bool => $item->item_status === BorrowingItemStatus::Issued)
            ->map(fn (BorrowingItem $item): string => $item->studentName())->unique()->implode(', ');

        return self::potong($barang, 200).' belum kembali. '.__('peminjaman.waktu_kembali').': '.Waktu::tampil($this->pinjaman->approved_due_at)
            .'. Kembalikan ke Toolman sekarang.'
            // Hanya untuk yang memang ditahan (BR-060).
            .($this->pinjaman->user->terkenaPenahanan()
                ? ' Belum bisa pinjam atau minta sampai dikembalikan, dan setelah itu ada sanksi '.SanctionService::HOURS.' jam.'
                : '');
    }

    public function isiPush(): string
    {
        return 'Ada barang yang belum dikembalikan.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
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
