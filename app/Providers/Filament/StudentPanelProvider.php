<?php

namespace App\Providers\Filament;

use App\Filament\Survei\IsiSurveiSiswa;
use App\Support\Survei\GerbangSurvei;
use Filament\Panel;

class StudentPanelProvider extends PikatPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->base($panel)
            ->default()
            ->id('student')
            ->path('siswa')
            ->discoverPages(in: app_path('Filament/Student/Pages'), for: 'App\\Filament\\Student\\Pages')
            // Survei evaluasi (P33): saat mati, halamannya tidak didaftarkan sama sekali (tanpa rute dan menu).
            ->pages(GerbangSurvei::aktif() ? [IsiSurveiSiswa::class] : []);
    }
}
