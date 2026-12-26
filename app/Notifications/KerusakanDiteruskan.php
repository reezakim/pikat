<?php

namespace App\Notifications;

use App\Enums\RoleName;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Ringkas;

/** Kaprog: Toolman meneruskan laporan kerusakan. Admin ikut menerima bila peminjamnya Kaprog. */
class KerusakanDiteruskan extends PemberitahuanPikat
{
    public function __construct(public FollowUp $kasus)
    {
        $kasus->loadMissing(['asset.catalogItem', 'student', 'borrowingItem.components']);
    }

    public function judul(): string
    {
        return 'Kerusakan diteruskan';
    }

    public function isi(): string
    {
        $bagian = $this->kasus->borrowingItem->damagedParts();

        return ($bagian === null ? '' : "{$bagian} ").Ringkas::nama($this->kasus->asset->catalogItem)." ({$this->kasus->asset->inventory_number}) rusak setelah dipinjam "
            .self::siswa($this->kasus->student).($this->kasus->student->hasRole(RoleName::Kaprog) ? '. Menunggu keputusan Admin atau Kaprog lain.' : '. Menunggu keputusan Kaprog.');
    }

    public function isiPush(): string
    {
        return 'Ada kasus kerusakan yang menunggu keputusan.';
    }

    public function tautan(): string
    {
        return FollowUpResource::getUrl('lihat', ['record' => $this->kasus], panel: 'admin');
    }

    public function siswaTerkait(): ?User
    {
        return $this->kasus->student;
    }

    protected function ikon(): string
    {
        return 'heroicon-o-wrench-screwdriver';
    }

    protected function warna(): string
    {
        return 'danger';
    }

    /** Perlu segera ditangani: suara penting. */
    public function suara(): string
    {
        return self::SUARA_PENTING;
    }
}
