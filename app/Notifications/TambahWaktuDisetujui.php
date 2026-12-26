<?php

namespace App\Notifications;

use App\Models\DueExtension;
use App\Support\Waktu;

/** Peminjam: permintaan tambah waktu disetujui. */
class TambahWaktuDisetujui extends PemberitahuanPikat
{
    public function __construct(public DueExtension $tambahWaktu)
    {
        $tambahWaktu->loadMissing('borrowing.items.catalogItem');
    }

    public function judul(): string
    {
        return 'Tambah waktu disetujui';
    }

    public function isi(): string
    {
        return __('peminjaman.waktu_kembali')." {$this->tambahWaktu->borrowing->studentSummary()} menjadi ".Waktu::tampil($this->tambahWaktu->granted_due_at).'.';
    }

    public function isiPush(): string
    {
        return __('peminjaman.waktu_kembali').' menjadi '.Waktu::tampil($this->tambahWaktu->granted_due_at).'.';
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
        return 'success';
    }
}
