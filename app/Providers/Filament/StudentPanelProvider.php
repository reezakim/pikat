<?php

namespace App\Providers\Filament;

use Filament\Panel;

class StudentPanelProvider extends PikatPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->base($panel)
            ->default()
            ->id('student')
            ->path('siswa')
            ->discoverPages(in: app_path('Filament/Student/Pages'), for: 'App\\Filament\\Student\\Pages');
    }
}
