<?php

use App\Filament\Support\MisiDemo;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\RuangDemoController;
use App\Http\Controllers\TurDemoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/siswa');

Route::get('/media/avatar/{user}', AvatarController::class)
    ->whereNumber('user')
    ->middleware('auth')
    ->name('media.avatar');

// Ruang demo (P35). Tanpa fitur demo rutenya tidak ada sama sekali.
if (MisiDemo::aktif()) {
    Route::post('/demo/mulai/{peran?}', [RuangDemoController::class, 'mulai'])
        ->whereIn('peran', ['siswa', 'toolman', 'kaprog'])->name('demo.mulai');
    Route::post('/demo/peran/{peran}', [RuangDemoController::class, 'pindah'])
        ->whereIn('peran', ['siswa', 'toolman', 'kaprog'])->middleware('auth')->name('demo.peran');
    Route::post('/demo/tur', TurDemoController::class)->middleware('auth')->name('demo.tur');
}
