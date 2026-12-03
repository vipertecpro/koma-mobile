<?php

namespace App\Http\Middleware;

use App\Services\TokenStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Screens that need an account send guests to sign in, then back to where they were going. */
class RequireSignIn
{
    public function __construct(private readonly TokenStore $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tokens->get() === null) {
            // NativePHP hands the guard a request it built for the screen being opened, so the
            // way back is that request's path (redirect()->guest() would read the app's own).
            redirect()->setIntendedUrl($request->getRequestUri());

            return redirect()->route('login');
        }

        // A setup token opens only the welcome steps; every other screen would get 401s.
        if (is_string(session('koma.setup'))) {
            return redirect()->route('welcome');
        }

        return $next($request);
    }
}
