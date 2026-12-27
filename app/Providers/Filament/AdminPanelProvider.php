<?php

namespace App\Providers\Filament;

use App\Filament\Student\Pages\Katalog;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\Masukan;
use App\Support\Survei\GerbangSurvei;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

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
                NavigationGroup::make('Barang'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Admin'),
                // Jarang dibuka, jadi terlipat. Isinya diatur sekali lalu dipakai lewat Aset dan Katalog.
                NavigationGroup::make('Data acuan')->collapsed(),
                NavigationGroup::make('Akun'),
            ])
            // Kaprog meminjam di panel peminjam (P47). Toolman dan Admin tidak meminjam.
            ->navigationItems([
                NavigationItem::make('Pinjam barang')
                    ->group('Operasional')
                    ->icon(Heroicon::OutlinedShoppingBag)
                    ->sort(90)
                    ->url(fn (): string => Katalog::getUrl(panel: 'student'))
                    ->visible(fn (): bool => (bool) Filament::auth()->user()?->pinjamSepertiGuru()),
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            // Survei evaluasi (P33): saat mati, halamannya tidak didaftarkan sama sekali (tanpa rute dan menu).
            ->pages(GerbangSurvei::aktif() ? [IsiSurveiPetugas::class, Masukan::class] : []);
    }
}
