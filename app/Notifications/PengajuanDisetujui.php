<?php

namespace App\Notifications;

use App\Models\Borrowing;
use App\Support\Waktu;

/** Peminjam: pengajuan atau permintaan disetujui. Statusnya langsung "Disetujui, siap diambil". */
class PengajuanDisetujui extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing('items.catalogItem');
    }

    public function judul(): string
    {
        return $this->pinjaman->isRequest() ? 'Permintaan disetujui' : 'Pengajuan disetujui';
    }

    public function isi(): string
    {
        $barang = $this->pinjaman->studentSummary();

        return $this->pinjaman->isRequest()
            ? "{$barang} siap diambil di lab."
            : "{$barang} siap diambil di lab. ".__('peminjaman.waktu_kembali').': '.Waktu::tampil($this->pinjaman->approved_due_at).'.';
    }

    public function isiPush(): string
    {
        return $this->pinjaman->isRequest()
            ? 'Bahannya siap diambil di lab.'
            : "{$this->pinjaman->grantedItems()->count()} barang siap diambil di lab. ".__('peminjaman.waktu_kembali').': '.Waktu::tampil($this->pinjaman->approved_due_at).'.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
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
