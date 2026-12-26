<?php

use App\Filament\Support\MisiDemo;
use App\Filament\Support\Pengenalan;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\FollowUpPhotoController;
use App\Http\Controllers\PengenalanController;
use App\Http\Controllers\RuangDemoController;
use App\Http\Controllers\TurDemoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/siswa');

Route::get('/media/avatar/{user}', AvatarController::class)
    ->whereNumber('user')
    ->middleware('auth')
    ->name('media.avatar');

Route::get('/media/kerusakan/{photo}', FollowUpPhotoController::class)
    ->whereNumber('photo')
    ->middleware('auth')
    ->name('media.kerusakan');

// Pengenalan siswa (P37). Tanpa PIKAT_PENGENALAN rutenya tidak ada sama sekali.
if (Pengenalan::aktif()) {
    Route::middleware(['auth', 'throttle:30,1'])->group(function () {
        Route::post('/pengenalan/tandai', [PengenalanController::class, 'tandai'])->name('pengenalan.tandai');
        Route::post('/pengenalan/ulang', [PengenalanController::class, 'ulang'])->name('pengenalan.ulang');
    });
}

// Ruang demo (P35). Tanpa fitur demo rutenya tidak ada sama sekali.
if (MisiDemo::aktif()) {
    Route::post('/demo/mulai/{peran?}', [RuangDemoController::class, 'mulai'])
        ->whereIn('peran', ['siswa', 'toolman', 'kaprog'])->name('demo.mulai');
    Route::post('/demo/peran/{peran}', [RuangDemoController::class, 'pindah'])
        ->whereIn('peran', ['siswa', 'toolman', 'kaprog'])->middleware('auth')->name('demo.peran');
    Route::post('/demo/tur', TurDemoController::class)->middleware('auth')->name('demo.tur');
}
