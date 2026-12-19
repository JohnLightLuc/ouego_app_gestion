<?php

use App\Http\Middleware\EnsureModule;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdleTimeout;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway (et tout hébergeur derrière un reverse proxy) termine le TLS en amont :
        // faire confiance aux en-têtes X-Forwarded-* pour générer des URLs en https.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            IdleTimeout::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'module' => EnsureModule::class,
        ]);

        $middleware->redirectGuestsTo('/connexion');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
