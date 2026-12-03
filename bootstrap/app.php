<?php

use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\TooManyAttempts;
use App\Exceptions\Api\Unauthenticated;
use App\Exceptions\Api\Unreachable;
use App\Http\Middleware\RedirectIfSignedIn;
use App\Http\Middleware\RequireSetup;
use App\Http\Middleware\RequireSignIn;
use App\Http\Middleware\RequireUnlock;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// The app's screens are registered in routes/mobile.php, which NativePHP loads. There are no
// web pages: every screen renders as SwiftUI or Jetpack Compose.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'signed-in' => RequireSignIn::class,
            'signed-out' => RedirectIfSignedIn::class,
            'unlocked' => RequireUnlock::class,
            'in-setup' => RequireSetup::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Everyday answers from the API, each shown on the screen. Not worth a log line on a phone.
        $exceptions->dontReport([
            InvalidInput::class,
            NotFound::class,
            TooManyAttempts::class,
            Unauthenticated::class,
            Unreachable::class,
        ]);
    })->create();
