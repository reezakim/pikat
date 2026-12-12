<?php

use App\Filament\Support\MisiDemo;
use Illuminate\Support\Facades\Schedule;

// Dijalankan service scheduler di docker compose (php artisan schedule:work).
Schedule::command('pikat:periksa-terlambat')->everyMinute()->withoutOverlapping();

// Ruang demo yang tidak aktif (P35). Tidak dijadwalkan sama sekali bila fitur demo mati.
if (MisiDemo::aktif()) {
    Schedule::command('pikat:bersihkan-demo')->everyFifteenMinutes()->withoutOverlapping();
}
