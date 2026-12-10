<?php

use Illuminate\Support\Facades\Schedule;

// Dijalankan service scheduler di docker compose (php artisan schedule:work).
Schedule::command('pikat:periksa-terlambat')->everyMinute()->withoutOverlapping();
