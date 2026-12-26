<?php

namespace App\Notifications;

use App\Models\DueExtension;
use App\Support\Waktu;

/** Peminjam: permintaan tambah waktu ditolak. Waktu kembali tidak berubah. */
class TambahWaktuDitolak extends PemberitahuanPikat
{
    public function __construct(public DueExtension $tambahWaktu)
    {
        $tambahWaktu->loadMissing('borrowing.items.catalogItem');
    }

    public function judul(): string
    {
        return 'Tambah waktu ditolak';
    }

    public function isi(): string
    {
        $pinjaman = $this->tambahWaktu->borrowing;

        return __('peminjaman.waktu_kembali')." {$pinjaman->studentSummary()} tetap ".Waktu::tampil($pinjaman->approved_due_at)
            .': '.self::potong($this->tambahWaktu->decision_note);
    }

    public function isiPush(): string
    {
        return 'Buka PIKAT untuk melihat alasannya.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->tambahWaktu->borrowing);
    }

    protected function ikon(): string
    {
        return 'heroicon-o-clock';
    }

    protected function warna(): string
    {
        return 'danger';
    }
}
