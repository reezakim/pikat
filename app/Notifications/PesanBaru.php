<?php

namespace App\Notifications;

use App\Filament\Student\Pages\Pesan;
use App\Models\FollowUpMessage;

/** Peminjam: pesan dari Kaprog (atau Admin) tentang barang yang rusak. */
class PesanBaru extends PemberitahuanPikat
{
    public function __construct(public FollowUpMessage $pesan)
    {
        $pesan->loadMissing(['sender.role', 'followUp.borrowingItem.catalogItem']);
    }

    public function judul(): string
    {
        return 'Pesan dari '.($this->pesan->sender?->role?->name?->getLabel() ?? 'petugas');
    }

    public function isi(): string
    {
        return "Tentang {$this->pesan->followUp->borrowingItem->studentName()}: ".self::potong($this->pesan->body, 120);
    }

    public function tautan(): string
    {
        return Pesan::getUrl(panel: 'student');
    }

    protected function ikon(): string
    {
        return 'heroicon-o-envelope';
    }

    protected function warna(): string
    {
        return 'info';
    }
}
