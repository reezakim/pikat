<?php

namespace App\Notifications;

use App\Enums\ComponentStatus;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use Illuminate\Database\Eloquent\Collection;

/** Peminjam: kelengkapan yang kurang sudah diterima susulan, ditutup Toolman tanpa barangnya, atau dilaporkan rusak ke Kaprog. */
class KelengkapanSelesai extends PemberitahuanPikat
{
    /** @param  Collection<int, BorrowingComponent>  $kelengkapan */
    public function __construct(public Borrowing $pinjaman, public Collection $kelengkapan, public bool $semuaSelesai)
    {
        $kelengkapan->loadMissing('borrowingItem.asset');
    }

    public function judul(): string
    {
        return match ($this->hasil()) {
            ComponentStatus::Matched => 'Kelengkapan sudah diterima',
            ComponentStatus::DamagedConfirmed => 'Kerusakan dilaporkan ke Kaprog',
            default => 'Kelengkapan ditutup Toolman',
        };
    }

    public function isi(): string
    {
        $daftar = $this->kelengkapan->map(fn (BorrowingComponent $satu): string => "{$satu->component_name_snapshot} ({$satu->borrowingItem->asset->inventory_number})")->implode(', ');

        $hasil = match ($this->hasil()) {
            ComponentStatus::Matched => ' sudah diterima.',
            ComponentStatus::DamagedConfirmed => ' rusak. Sudah dilaporkan ke Kaprog.',
            default => ' ditutup tanpa barangnya.',
        };

        return self::potong("{$this->pinjaman->transaction_number}: {$daftar}", 300).$hasil
            .($this->semuaSelesai ? ' Tidak ada lagi yang harus dibawa.' : ' Masih ada yang lain, cek Pinjaman saya.');
    }

    public function isiPush(): string
    {
        return $this->semuaSelesai ? 'Tidak ada lagi yang harus dibawa.' : 'Masih ada yang lain, cek Pinjaman saya.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    private function hasil(): ComponentStatus
    {
        return $this->kelengkapan->first()->verification_status;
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
