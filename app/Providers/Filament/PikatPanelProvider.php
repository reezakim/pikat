<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Support\AvatarInisial;
use App\Filament\Support\LoncengPikat;
use App\Filament\Support\MisiDemo;
use App\Filament\Support\Pengenalan;
use App\Filament\Support\TurDemo;
use App\Http\Middleware\ArahkanKePanelSendiri;
use App\Http\Middleware\CatatAktivitasRuang;
use App\Http\Middleware\WajibGantiSandi;
use App\Services\RuangDemo;
use App\Support\Push;
use App\Support\Realtime;
use Filament\Actions\View\ActionsRenderHook;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Tampilan dan keamanan yang sama untuk kedua panel (DESIGN.md). */
abstract class PikatPanelProvider extends PanelProvider
{
    protected function base(Panel $panel): Panel
    {
        return $panel
            ->login(Login::class)
            ->darkMode(false)
            ->globalSearch(false)
            // Mode SPA + prefetching untuk navigasi cepat. Dinonaktifkan hanya saat tur demo atau pengenalan pertama tampil.
            ->spa(
                condition: fn (): bool => ! TurDemo::aktif() && ! Pengenalan::tampil(Filament::auth()->user()),
                hasPrefetching: true,
            )
            ->spaUrlExceptions(fn (): array => [
                url('/siswa/logout'),
                url('/admin/logout'),
                url('/demo').'/*',
                url('/pengenalan').'/*',
            ])
            // Lonceng notifikasi (App\Notifications), diperbarui lewat polling, dan lebih cepat lewat sinyal bila PIKAT_REALTIME menyala.
            // Lonceng Filament ditambah event untuk suara notifikasi.
            ->databaseNotifications(livewireComponent: LoncengPikat::class)
            ->databaseNotificationsPollingInterval(fn (): string => config('pikat.poll_lonceng_detik').'s')
            ->defaultAvatarProvider(AvatarInisial::class)
            ->brandName('PIKAT')
            ->brandLogo(fn (): HtmlString => new HtmlString(view('filament.partials.merek', ['gelap' => Filament::auth()->check()])->render()))
            // Belum terlihat selama darkMode(false). Disiapkan supaya logonya benar bila mode gelap dinyalakan.
            ->darkModeBrandLogo(fn (): HtmlString => new HtmlString(view('filament.partials.merek', ['gelap' => true])->render()))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn (): string => asset('brand/favicon.ico'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.partials.ikon-situs'))
            // Di layar lebar menu samping bisa diciutkan menjadi ikon; logonya ikut menjadi ikon.
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('15rem')
            ->font('Plus Jakarta Sans', provider: LocalFontProvider::class)
            ->colors([
                // Biru turunan logo (DESIGN.md bagian 2). 600 = primer, 700 = hover.
                'primary' => [
                    50 => '#EFF6FB', 100 => '#DCEAF5', 200 => '#B9D6EA', 300 => '#8ABBDC', 400 => '#4C97C9',
                    500 => '#1F7CB8', 600 => '#0B6BA8', 700 => '#075E8F', 800 => '#064E77', 900 => '#053F60', 950 => '#03273C',
                ],
                'gray' => Color::Slate,
                'success' => Color::Green,
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'info' => Color::Sky,
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): HtmlString => new HtmlString(
                '<link rel="stylesheet" href="'.e(asset('css/pikat.css')).'?v='.filemtime(public_path('css/pikat.css')).'">',
            ))
            // Menahan polling selama modal terbuka atau kursor di kolom isian (App\Filament\Support\Polling).
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): HtmlString => new HtmlString(
                '<script src="'.e(asset('js/pikat-polling.js')).'?v='.filemtime(public_path('js/pikat-polling.js')).'"></script>',
            ))
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn (): HtmlString => new HtmlString(
                '<script src="'.e(asset('js/pikat-jam.js')).'?v='.filemtime(public_path('js/pikat-jam.js')).'"></script>',
            ))
            // Notifikasi real time (P43). Echo dan pendengarnya hanya untuk pengguna yang sudah login, jadi halaman masuk tidak menyambung.
            ->broadcasting(fn (): bool => Realtime::aktif() && Filament::auth()->check())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): View|string => Realtime::aktif() && Filament::auth()->check() ? view('filament.partials.realtime') : '')
            // Suara notifikasi: skrip Vite di semua halaman yang sudah login, saklarnya di menu pengguna.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.partials.suara'))
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, fn (): string => Blade::render('@livewire(\\App\\Livewire\\SaklarSuara::class)'))
            // Notifikasi HP (P48): saklar di bawahnya, dan skripnya. Kosong bila PIKAT_PUSH mati atau akunnya tidak berhak.
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, fn (): View|string => Push::tampil() ? view('filament.partials.saklar-push') : '')
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): View|string => Push::tampil() ? view('filament.partials.push') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View => view('filament.partials.kaki-login'))
            // Ruang demo (P35): "Mulai demo" di halaman login dan pemilih peran di menu pengguna. Kosong bila fitur demo mati.
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn (): View|string => RuangDemo::aktif() ? view('filament.partials.mulai-demo') : '')
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, fn (): View|string => RuangDemo::aktif() && Filament::auth()->user()?->demo_room_id !== null ? view('filament.partials.pemilih-peran') : '')
            // Hanya APP_ENV=demo, untuk siswa, toolman, dan kaprog yang sudah login. Di tempat lain kosong.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => MisiDemo::render())
            // Petunjuk tur di dalam jendela aksi (P34). Gerbang yang sama; kosong di luar demo.
            ->renderHook(ActionsRenderHook::MODAL_CUSTOM_CONTENT_BEFORE, fn (array $data): string => TurDemo::petunjukJendela($data['action'] ?? null))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persisten: akun yang diarsipkan atau wajib ganti kata sandi langsung tertahan, termasuk pada permintaan Livewire.
            // Akun dari panel lain dialihkan ke panelnya sendiri.
            ->authMiddleware([ArahkanKePanelSendiri::class, WajibGantiSandi::class, ...(MisiDemo::aktif() ? [CatatAktivitasRuang::class] : [])], isPersistent: true);
    }
}
