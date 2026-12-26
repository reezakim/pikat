<?php

namespace App\Notifications;

use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Support\KelengkapanKurang;
use Illuminate\Database\Eloquent\Collection;

/** Peminjam: unitnya sudah diterima, tetapi ada kelengkapan yang belum kembali atau rusak. */
class KelengkapanBelumKembali extends PemberitahuanPikat
{
    /** @param  Collection<int, BorrowingComponent>  $kelengkapan */
    public function __construct(public Borrowing $pinjaman, public Collection $kelengkapan)
    {
        $kelengkapan->loadMissing(['borrowingItem.asset', 'borrowingItem.borrowing']);
    }

    public function judul(): string
    {
        return (new KelengkapanKurang($this->kelengkapan))->judul();
    }

    public function isi(): string
    {
        return self::potong((new KelengkapanKurang($this->kelengkapan))->perintah(), 300)
            .(config('pikat.tahan_kelengkapan') && $this->pinjaman->user->terkenaPenahanan() ? ' '.__('peminjaman.sampai_beres') : '');
    }

    public function isiPush(): string
    {
        return 'Buka PIKAT untuk melihat daftarnya.';
    }

    public function tautan(): string
    {
        return self::tautanSiswa($this->pinjaman);
    }

    protected function ikon(): string
    {
        return 'heroicon-o-puzzle-piece';
    }

    protected function warna(): string
    {
        return 'warning';
    }
}
