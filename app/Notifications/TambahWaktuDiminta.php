<?php

namespace App\Notifications;

use App\Models\DueExtension;
use App\Models\User;
use App\Support\Waktu;

/** Toolman: peminjam meminta tambah waktu. */
class TambahWaktuDiminta extends PemberitahuanPikat
{
    public function __construct(public DueExtension $tambahWaktu)
    {
        $tambahWaktu->loadMissing(['borrowing.user', 'borrowing.items.catalogItem']);
    }

    public function judul(): string
    {
        return 'Permintaan tambah waktu';
    }

    public function isi(): string
    {
        $pinjaman = $this->tambahWaktu->borrowing;

        return self::siswa($pinjaman->user).' meminta '.mb_strtolower(__('peminjaman.waktu_kembali'))
            ." {$pinjaman->itemSummary()} menjadi ".Waktu::tampil($this->tambahWaktu->requested_due_at).'.';
    }

    public function isiPush(): string
    {
        return 'Ada permintaan tambah waktu yang menunggu di Meja Toolman.';
    }

    public function tautan(): string
    {
        return self::tautanPetugas($this->tambahWaktu->borrowing);
    }

    public function siswaTerkait(): ?User
    {
        return $this->tambahWaktu->borrowing->user;
    }

    protected function ikon(): string
    {
        return 'heroicon-o-clock';
    }

    protected function warna(): string
    {
        return 'warning';
    }

    /** Perlu segera ditangani: suara penting. */
    public function suara(): string
    {
        return self::SUARA_PENTING;
    }
}
