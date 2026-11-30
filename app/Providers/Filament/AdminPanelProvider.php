<?php

namespace App\Providers\Filament;

use Filament\Navigation\NavigationGroup;
use Filament\Panel;

class AdminPanelProvider extends PikatPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->base($panel)
            ->id('admin')
            ->path('admin')
            ->strictAuthorization()
            ->navigationGroups([
                NavigationGroup::make('Operasional'),
                NavigationGroup::make('Data'),
                NavigationGroup::make('Admin'),
                NavigationGroup::make('Akun'),
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets');
    }
}
