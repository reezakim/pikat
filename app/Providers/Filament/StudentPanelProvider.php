<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\Ringkasan;
use App\Filament\Student\Pages\ProfilSaya;
use App\Filament\Support\Pengenalan;
use App\Filament\Survei\IsiSurveiSiswa;
use App\Support\Survei\GerbangSurvei;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

class StudentPanelProvider extends PikatPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $userMenu = [
            Action::make('profilSaya')
                ->label('Profil saya')
                ->icon(Heroicon::OutlinedUserCircle)
                ->url(fn (): string => ProfilSaya::getUrl(panel: 'student')),
        ];

        $panel = $this->base($panel)
            ->default()
            ->id('student')
            ->path('siswa')
            ->topNavigation()
            ->spaUrlExceptions(fn (): array => [
                url('/admin'),
                url('/admin').'/*',
                url('/siswa/logout'),
                url('/siswa/peminjaman').'/*',
                url('/demo').'/*',
                url('/pengenalan').'/*',
            ])
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): View|string => Filament::auth()->check() ? view('filament.partials.topbar-siswa') : '',
            )
            // Hanya Kaprog yang punya kedua panel (P47).
            ->navigationItems([
                NavigationItem::make('Kembali ke Ringkasan')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->sort(90)
                    ->url(fn (): string => Ringkasan::getUrl(panel: 'admin'))
                    ->visible(fn (): bool => (bool) Filament::auth()->user()?->canAccessPanel(Filament::getPanel('admin'))),
            ])
            ->discoverPages(in: app_path('Filament/Student/Pages'), for: 'App\\Filament\\Student\\Pages')
            // Survei evaluasi (P33): saat mati, halamannya tidak didaftarkan sama sekali (tanpa rute dan menu).
            ->pages(GerbangSurvei::aktif() ? [IsiSurveiSiswa::class] : []);

        // Pengenalan siswa (P37). Saat PIKAT_PENGENALAN=false tidak ada hook maupun menu putar ulang.
        if (! Pengenalan::aktif()) {
            return $panel->userMenuItems($userMenu);
        }

        return $panel
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => Pengenalan::render())
            ->userMenuItems([
                ...$userMenu,
                Action::make('pengenalanUlang')
                    ->label('Lihat pengenalan lagi')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->url(fn (): string => route('pengenalan.ulang'))
                    ->postToUrl()
                    // Selama wajib ganti kata sandi hanya Profil saya yang terbuka.
                    ->visible(fn (): bool => Pengenalan::berhak(Filament::auth()->user()) && ! Filament::auth()->user()->must_change_password),
            ]);
    }
}
