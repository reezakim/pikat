<?php

namespace App\Notifications;

use App\Models\Borrowing;

/** Peminjam: pengajuan atau permintaan ditolak, beserta alasannya. */
class PengajuanDitolak extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing('items.catalogItem');
    }

    public function judul(): string
    {
        return $this->pinjaman->isRequest() ? 'Permintaan ditolak' : 'Pengajuan ditolak';
    }

    public function isi(): string
    {
        return "{$this->pinjaman->studentSummary()} ditolak: ".self::potong($this->pinjaman->rejection_reason);
    }

    public function isiPush(): string
    {
        return 'Buka PIKAT untuk melihat alasannya.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    protected function ikon(): string
    {
        return 'heroicon-o-x-circle';
    }

    protected function warna(): string
    {
        return 'danger';
    }
}
