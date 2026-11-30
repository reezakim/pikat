<?php

use App\Http\Controllers\AvatarController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/siswa');

Route::get('/media/avatar/{user}', AvatarController::class)
    ->whereNumber('user')
    ->middleware('auth')
    ->name('media.avatar');
