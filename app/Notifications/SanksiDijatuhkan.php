<?php

namespace App\Notifications;

use App\Models\BorrowingSanction;
use App\Services\SanctionService;

/** Siswa: terlambat mengembalikan, jadi kena sanksi. Hitungannya baru mulai saat siswa menekan Pinjam atau Minta. */
class SanksiDijatuhkan extends PemberitahuanPikat
{
    public function __construct(public BorrowingSanction $sanksi)
    {
        $sanksi->loadMissing(['borrowing.items.catalogItem', 'borrowing.items.returnInspection']);
    }

    public function judul(): string
    {
        return 'Kena sanksi';
    }

    public function isi(): string
    {
        return "Kamu terlambat mengembalikan {$this->sanksi->studentCause()}, jadi tidak bisa meminjam selama "
            .SanctionService::HOURS.' jam, mulai saat kamu menekan Pinjam atau Minta.';
    }

    /** Sanksi tidak disebut di layar HP. */
    public function judulPush(): string
    {
        return 'Kabar tentang pinjamanmu';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->sanksi->borrowing);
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
