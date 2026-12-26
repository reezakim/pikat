<?php

namespace App\Notifications;

use App\Models\Borrowing;

/** Siswa: barang habis pakai yang diminta sudah diserahkan. */
class PermintaanDiserahkan extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing('items.catalogItem');
    }

    public function judul(): string
    {
        return 'Permintaan diserahkan';
    }

    public function isi(): string
    {
        return "{$this->pinjaman->studentSummary()} sudah diserahkan dan tidak perlu dikembalikan.";
    }

    public function isiPush(): string
    {
        return 'Bahannya sudah diserahkan dan tidak perlu dikembalikan.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    protected function ikon(): string
    {
        return 'heroicon-o-check-badge';
    }

    protected function warna(): string
    {
        return 'success';
    }
}
