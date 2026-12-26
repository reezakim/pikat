<?php

namespace App\Notifications;

use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\BorrowingSanction;
use Illuminate\Support\Collection;

/** Siswa: sanksi dicabut Toolman. Satu notifikasi untuk semua sanksi yang dicabut sekaligus. */
class SanksiDicabut extends PemberitahuanPikat
{
    /** @param  Collection<int, BorrowingSanction>  $sanksi */
    public function __construct(public Collection $sanksi)
    {
        $sanksi->each->loadMissing(['borrowing.items.catalogItem', 'borrowing.items.returnInspection']);
    }

    public function judul(): string
    {
        return 'Sanksi dicabut';
    }

    public function isi(): string
    {
        $penyebab = $this->sanksi->map(fn (BorrowingSanction $sanksi): string => $sanksi->studentCause())->implode(', ');

        return "Sanksi karena terlambat mengembalikan {$penyebab} sudah dicabut, jadi kamu bisa meminjam lagi.";
    }

    /** Sanksi tidak disebut di layar HP. */
    public function judulPush(): string
    {
        return 'Kabar tentang pinjamanmu';
    }

    public function tautan(): string
    {
        return PinjamanSaya::getUrl(panel: 'student');
    }

    protected function ikon(): string
    {
        return 'heroicon-o-lock-open';
    }

    protected function warna(): string
    {
        return 'success';
    }
}
