<?php

namespace App\Notifications;

use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use Illuminate\Database\Eloquent\Collection;

/** Siswa: unitnya sudah diterima, tetapi ada kelengkapan yang belum kembali atau rusak. */
class KelengkapanBelumKembali extends PemberitahuanPikat
{
    /** @param  Collection<int, BorrowingComponent>  $kelengkapan */
    public function __construct(public Borrowing $pinjaman, public Collection $kelengkapan)
    {
        $kelengkapan->loadMissing('borrowingItem.asset');
    }

    public function judul(): string
    {
        return 'Kelengkapan belum selesai';
    }

    public function isi(): string
    {
        $daftar = $this->kelengkapan->map(fn (BorrowingComponent $satu): string => "{$satu->problem()} ({$satu->borrowingItem->asset->inventory_number})")->implode(', ');

        return self::potong("{$this->pinjaman->transaction_number}: {$daftar}", 300).'. Bawa ke Toolman.'
            .(config('pikat.tahan_kelengkapan') ? ' Kamu belum bisa meminjam lagi sampai ini selesai.' : '');
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    protected function ikon(): string
    {
        return 'heroicon-o-puzzle-piece';
    }

    protected function warna(): string
    {
        return 'warning';
    }
}
