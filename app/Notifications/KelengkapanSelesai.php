<?php

namespace App\Notifications;

use App\Enums\ComponentStatus;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use Illuminate\Database\Eloquent\Collection;

/** Siswa: kelengkapan yang kurang sudah diterima susulan, atau ditutup Toolman tanpa barangnya. */
class KelengkapanSelesai extends PemberitahuanPikat
{
    /** @param  Collection<int, BorrowingComponent>  $kelengkapan */
    public function __construct(public Borrowing $pinjaman, public Collection $kelengkapan, public bool $semuaSelesai)
    {
        $kelengkapan->loadMissing('borrowingItem.asset');
    }

    public function judul(): string
    {
        return $this->diterima() ? 'Kelengkapan sudah diterima' : 'Kelengkapan ditutup Toolman';
    }

    public function isi(): string
    {
        $daftar = $this->kelengkapan->map(fn (BorrowingComponent $satu): string => "{$satu->component_name_snapshot} ({$satu->borrowingItem->asset->inventory_number})")->implode(', ');

        return self::potong("{$this->pinjaman->transaction_number}: {$daftar}", 300)
            .($this->diterima() ? ' sudah diterima.' : ' ditutup tanpa barangnya.')
            .($this->semuaSelesai ? ' Tidak ada lagi kelengkapan yang harus kamu bawa.' : ' Masih ada kelengkapan lain yang belum selesai.');
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    private function diterima(): bool
    {
        return $this->kelengkapan->first()->verification_status === ComponentStatus::Matched;
    }

    protected function ikon(): string
    {
        return 'heroicon-o-check-circle';
    }

    protected function warna(): string
    {
        return 'success';
    }
}
