<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\ProfilSaya;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Filament\Survei\Masukan;
use App\Models\Asset;
use App\Support\Survei\GerbangSurvei;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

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
                url('/admin/aset/scan-tercatat'),
                url('/admin/scanner-hp'),
                url('/admin/scanner-hp').'/*',
                url('/admin/peminjaman').'/*',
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
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => Filament::auth()->check() && Gate::allows('manageLabels', Asset::class) ? view('filament.partials.qr-scanner') : '')
            ->renderHook(
                TablesRenderHook::TOOLBAR_BEFORE,
                fn (): HtmlString => new HtmlString(
                    '<div wire:ignore class="pikat-qr-toolbar-aset">'
                    .'<button type="button" class="pikat-hp-indikator" data-pikat-hp-indikator data-pikat-hp-trigger hidden>'
                    .'<span class="pikat-hp-indikator-ikon" aria-hidden="true"></span>'
                    .'<span>HP terhubung</span>'
                    .'</button>'
                    .'<p class="pikat-qr-umpan pikat-qr-umpan-aset" data-pikat-qr-status="manage-assets" role="status" aria-live="polite" hidden></p>'
                    .'</div>',
                ),
                scopes: ManageAssets::class,
            )
            ->discoverClusters(in: app_path('Filament/Admin/Clusters'), for: 'App\\Filament\\Admin\\Clusters')
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            // Survei evaluasi (P33): saat mati, halamannya tidak didaftarkan sama sekali (tanpa rute dan menu).
            ->pages(GerbangSurvei::aktif() ? [IsiSurveiPetugas::class, Masukan::class] : []);
    }
}
