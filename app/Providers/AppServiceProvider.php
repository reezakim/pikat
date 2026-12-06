<?php

namespace App\Providers;

use App\Http\Middleware\PeriksaHost;
use App\Models\User;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Login;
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

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
