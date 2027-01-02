<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\ProfilSaya;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\Masukan;
use App\Support\Survei\GerbangSurvei;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

class AdminPanelProvider extends PikatPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->base($panel)
            ->id('admin')
            ->path('admin')
            ->strictAuthorization()
            ->spaUrlExceptions(fn (): array => [
                url('/siswa'),
                url('/siswa').'/*',
                url('/admin/logout'),
                url('/admin/aset/cetak-label'),
                url('/admin/aset/cetak-label').'/*',
                url('/demo').'/*',
            ])
            ->globalSearch(true)
            ->globalSearchResourceOptIn()
            ->globalSearchDebounce('300ms')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix('Ctrl+K')
            ->navigationGroups([
                NavigationGroup::make('Operasional'),
                NavigationGroup::make('Kelola'),
                NavigationGroup::make('Laporan'),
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
            ->userMenuItems([
                Action::make('profilSaya')
                    ->label('Profil saya')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->url(fn (): string => ProfilSaya::getUrl(panel: 'admin')),
            ])
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('filament.partials.kaki-sidebar'))
            ->discoverClusters(in: app_path('Filament/Admin/Clusters'), for: 'App\\Filament\\Admin\\Clusters')
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            // Survei evaluasi (P33): saat mati, halamannya tidak didaftarkan sama sekali (tanpa rute dan menu).
            ->pages(GerbangSurvei::aktif() ? [IsiSurveiPetugas::class, Masukan::class] : []);
    }
}
