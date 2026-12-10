<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Saklar "Suara notifikasi" di menu pengguna, untuk semua peran di kedua panel.
 * Menyimpan pilihan pengguna yang sedang login saja; tidak ada id pengguna dari browser.
 */
class SaklarSuara extends Component
{
    public bool $aktif = false;

    public function mount(): void
    {
        $this->aktif = $this->pengguna()->suaraNotifikasiAktif();
    }

    public function ubah(): void
    {
        $pengguna = $this->pengguna();
        $pengguna->forceFill(['notification_sound' => ! $pengguna->suaraNotifikasiAktif()])->save();

        $this->aktif = $pengguna->suaraNotifikasiAktif();
        $this->dispatch('pikat-suara-diubah', aktif: $this->aktif);
    }

    public function render(): View
    {
        return view('livewire.saklar-suara');
    }

    private function pengguna(): User
    {
        $pengguna = auth()->user();
        abort_unless($pengguna instanceof User, 403);

        return $pengguna;
    }
}
