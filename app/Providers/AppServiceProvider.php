<?php

namespace App\Providers;

use App\Filament\Support\MisiDemo;
use App\Http\Middleware\PeriksaHost;
use App\Models\User;
use App\Services\ScannerPairingService;
use App\Services\TurRuang;
use App\Support\Demo\RuangScope;
use App\Support\Push;
use App\Support\Realtime;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // trustHosts() di bootstrap/app.php memasang TrustHosts bawaan. Penggantinya menolak host palsu sejak awal.
        $this->app->bind(TrustHosts::class, PeriksaHost::class);
    }

    public function boot(): void
    {
        FilamentTimezone::set(config('pikat.display_timezone'));

        Model::preventLazyLoading($this->app->runningUnitTests());

        // Isolasi ruang demo (P35). Di server tanpa fitur demo tidak ada scope yang terpasang.
        if (MisiDemo::aktif()) {
            RuangScope::pasang();
            TurRuang::pasang();
        }

        // Notifikasi real time (P43). Saat mati tidak ada rute otorisasi, siaran, atau pengaturan Echo.
        if (Realtime::aktif()) {
            Realtime::pasang();
        }

        // Notifikasi HP (P48). Saat mati tidak ada pendengar keluar dan masuk.
        if (Push::aktif()) {
            Push::pasang();
        }

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                app(ScannerPairingService::class)->cabutSemuaAktif($event->user);
            }
        });
    }
}
