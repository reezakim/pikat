<?php

use App\Http\Middleware\HeaderKeamanan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Rute di luar panel (foto profil). Panel Filament punya pengalihan sendiri.
        $middleware->redirectGuestsTo('/siswa/login');

        // Proxy tepercaya ada di config/trustedproxy.php (TRUSTED_PROXIES). Hanya IP dan skema yang dipercaya,
        // nama host tetap dari permintaan aslinya.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Hanya host APP_URL (dan subdomainnya), ditambah localhost untuk pemeriksaan kesehatan container.
        // Laravel melewatinya di APP_ENV=local dan saat tes. Host lain mendapat 400 (PeriksaHost).
        $middleware->trustHosts(at: ['^localhost$'], subdomains: true);

        $middleware->append(HeaderKeamanan::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
