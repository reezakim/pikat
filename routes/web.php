<?php

use App\Filament\Support\MisiDemo;
use App\Filament\Support\Pengenalan;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\CetakLabelAsetController;
use App\Http\Controllers\CetakStrukPeminjamanController;
use App\Http\Controllers\CetakStrukSiswaController;
use App\Http\Controllers\FollowUpPhotoController;
use App\Http\Controllers\LanggananPushController;
use App\Http\Controllers\PengenalanController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\RuangDemoController;
use App\Http\Controllers\ScanLabelAsetController;
use App\Http\Controllers\ScannerHpController;
use App\Http\Controllers\ScannerHpSesiController;
use App\Http\Controllers\TurDemoController;
use App\Support\Push;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Pengguna yang sudah masuk langsung ke panel utamanya (Kaprog ke Ringkasan), termasuk dari ikon di layar utama HP.
Route::get('/', fn (Request $request) => redirect($request->user()?->panelSendiri()?->getPath() ?? 'siswa'));

// Tanpa grup "web": keduanya sama untuk semua orang, jadi tidak membuka sesi dan tidak memasang cookie (P48).
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->withoutMiddleware('web')->name('pwa.manifest');

// Notifikasi HP. Tanpa PIKAT_PUSH rutenya tidak ada sama sekali.
if (Push::aktif()) {
    Route::get('/sw.js', [PwaController::class, 'pekerja'])->withoutMiddleware('web')->name('pwa.pekerja');

    // auth.session: sesi lama yang kata sandinya sudah diganti tidak bisa mendaftarkan perangkatnya lagi.
    Route::middleware(['auth', 'auth.session', 'throttle:20,1'])->group(function () {
        Route::post('/push/langganan', [LanggananPushController::class, 'simpan'])->name('push.simpan');
        Route::delete('/push/langganan', [LanggananPushController::class, 'hapus'])->name('push.hapus');
        Route::post('/push/coba', [LanggananPushController::class, 'coba'])->middleware('throttle:5,1,push-coba')->name('push.coba');
    });
}

Route::get('/media/avatar/{user}', AvatarController::class)
    ->whereNumber('user')
    ->middleware('auth')
    ->name('media.avatar');

Route::get('/media/kerusakan/{photo}', FollowUpPhotoController::class)
    ->whereNumber('photo')
    ->middleware('auth')
    ->name('media.kerusakan');

// Halaman cetak grid stiker QR A4, penandaan stiker terpasang, auto-mark hasil scan, dan cetak struk peminjaman (otorisasi diperiksa di controller).
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/admin/aset/cetak-label', [CetakLabelAsetController::class, 'tampil'])
        ->name('admin.aset.cetak-label');
    Route::post('/admin/aset/cetak-label/terpasang', [CetakLabelAsetController::class, 'tandaiTerpasang'])
        ->name('admin.aset.cetak-label.terpasang');
    Route::post('/admin/aset/scan-tercatat', ScanLabelAsetController::class)
        ->middleware('throttle:60,1')
        ->name('admin.aset.scan-tercatat');
    Route::post('/admin/scanner-hp/sesi', [ScannerHpSesiController::class, 'buat'])
        ->middleware('throttle:20,1')
        ->name('admin.scanner-hp.sesi.buat');
    Route::get('/admin/scanner-hp/sesi/status', [ScannerHpSesiController::class, 'status'])
        ->middleware('throttle:120,1')
        ->name('admin.scanner-hp.sesi.status');
    Route::delete('/admin/scanner-hp/sesi', [ScannerHpSesiController::class, 'cabut'])
        ->middleware('throttle:30,1')
        ->name('admin.scanner-hp.sesi.cabut');
    Route::get('/admin/peminjaman/{borrowing}/struk', CetakStrukPeminjamanController::class)
        ->whereNumber('borrowing')
        ->name('admin.peminjaman.struk');
    Route::get('/siswa/peminjaman/{borrowing}/struk', CetakStrukSiswaController::class)
        ->whereNumber('borrowing')
        ->name('siswa.peminjaman.struk');
});

// Pemindai ringan khusus HP (pairing token temporer, tanpa autentikasi panel Admin).
Route::get('/admin/scanner-hp/masuk/{token}', [ScannerHpController::class, 'masuk'])
    ->where('token', '[A-Za-z0-9_-]{8,128}')
    ->middleware('throttle:20,1')
    ->name('admin.scanner-hp.masuk');
Route::get('/admin/scanner-hp', [ScannerHpController::class, 'tampil'])
    ->name('admin.scanner-hp.tampil');
Route::post('/admin/scanner-hp/kirim', [ScannerHpController::class, 'kirim'])
    ->middleware('throttle:60,1')
    ->name('admin.scanner-hp.kirim');
Route::post('/admin/scanner-hp/keluar', [ScannerHpController::class, 'keluar'])
    ->middleware('throttle:20,1')
    ->name('admin.scanner-hp.keluar');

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
