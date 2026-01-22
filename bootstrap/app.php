<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        
        // 1. Tambahkan TrackVisitor ke grup web
        $middleware->web(append: [
            \App\Http\Middleware\TrackVisitor::class,
        ]);

        // 2. Daftarkan Alias Role
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
        ]);

        // 3. PERBAIKAN: Bebaskan URL Chat Webhook dari CSRF secara total
        $middleware->validateCsrfTokens(except: [
            'chat/webhook/telegram',
            '/chat/webhook/telegram',
            'chat/webhook/*',
        ]);

        // 4. TAMBAHAN: Paksa Trust Proxies untuk HTTPS
        // Ini memastikan Laravel mengenali koneksi aman dari Server/Cloudflare
        $middleware->trustProxies(at: '*');

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();