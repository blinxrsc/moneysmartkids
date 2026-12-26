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
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\EnsureAccountReady::class,
        ]);
        $middleware->validateCsrfTokens(except: ['payments/billplz/callback']);
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'kid' => \App\Http\Middleware\EnsureKid::class,
            'contact.verified' => \App\Http\Middleware\EnsureContactVerified::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn ($request) => route($request->user()?->homeRoute() ?? 'parent.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
