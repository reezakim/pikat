<?php

namespace App\Filament\Student\Pages;

use App\Filament\Pages\ProfilSaya as BaseProfilSaya;
use App\Filament\Support\Pengenalan;
use Filament\Support\Components\Attributes\Unexposed;

class ProfilSaya extends BaseProfilSaya
{
    /**
     * Pengenalan siswa (P37): sambutan tampil di atas halaman ini selama wajib ganti kata sandi. Jendela ganti kata sandi
     * dari ?action=gantiSandi tidak dibuka otomatis, karena jendela Filament mengunci fokus dan sambutan tidak bisa
     * dipakai dengan papan ketik. resources/js/pikat-pengenalan.js membukanya setelah sambutan ditutup, dan tombol Ganti
     * kata sandi tetap ada di halaman. WajibGantiSandi tidak berubah: menu lain tetap tertutup.
     */
    #[Unexposed]
    public function shouldMountDefaultActions(): bool
    {
        if ($this->defaultAction === 'gantiSandi' && auth()->user()->must_change_password && Pengenalan::tampil(auth()->user())) {
            return false;
        }

        return parent::shouldMountDefaultActions();
    }
}
