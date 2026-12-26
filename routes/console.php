<?php

use App\Filament\Support\MisiDemo;
use App\Services\PengirimPush;
use App\Support\Push;
use Illuminate\Support\Facades\Schedule;

// Dijalankan service scheduler di docker compose (php artisan schedule:work).
Schedule::command('pikat:periksa-terlambat')->everyMinute()->withoutOverlapping();

// Ruang demo yang tidak aktif (P35). Tidak dijadwalkan sama sekali bila fitur demo mati.
if (MisiDemo::aktif()) {
    Schedule::command('pikat:bersihkan-demo')->everyFifteenMinutes()->withoutOverlapping();
}

// Antrean notifikasi HP (P48). Tidak dijadwalkan sama sekali bila PIKAT_PUSH mati.
if (Push::aktif()) {
    Schedule::command('queue:prune-failed --hours=168')->daily();
    Schedule::call(fn () => PengirimPush::buangBasi())->name('pikat-push-basi')->hourly();
}
