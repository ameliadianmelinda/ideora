<?php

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
        // Signed-in users who open /login, /daftar or a reset link go straight to the dashboard
        // (admins to the admin panel)
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homePath() ?? '/dashboard');

        // A reverse proxy on the same machine (e.g. Cloudflare Tunnel / cloudflared) may tell Laravel the
        // original https URL and visitor IP. Only loopback is trusted, so visitors cannot fake these headers.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
