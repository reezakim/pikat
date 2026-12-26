<?php

namespace App\Notifications;

use App\Models\Borrowing;
use App\Models\User;

/** Toolman: peminjam mengajukan pinjaman atau permintaan baru. */
class PengajuanBaru extends PemberitahuanPikat
{
    public function __construct(public Borrowing $pinjaman)
    {
        $pinjaman->loadMissing(['user', 'items.catalogItem']);
    }

    public function judul(): string
    {
        return $this->pinjaman->isRequest() ? 'Permintaan baru' : 'Pengajuan baru';
    }

    public function isi(): string
    {
        $kerja = $this->pinjaman->isRequest() ? 'meminta' : 'mengajukan pinjaman';

        return self::siswa($this->pinjaman->user)." {$kerja} {$this->pinjaman->itemSummary()}.";
    }

    public function isiPush(): string
    {
        return $this->pinjaman->isRequest() ? 'Ada permintaan yang menunggu di Meja Toolman.' : 'Ada pengajuan yang menunggu di Meja Toolman.';
    }

    public function tautan(): string
    {
        return self::tautanPetugas($this->pinjaman);
    }

    public function siswaTerkait(): ?User
    {
        return $this->pinjaman->user;
    }

    protected function ikon(): string
    {
        return 'heroicon-o-inbox-arrow-down';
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
