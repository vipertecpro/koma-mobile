<?php

namespace App\Http\Middleware;

use App\Services\TokenStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The welcome steps: only for a phone holding a setup token. Without a token it's Sign in; with a
 * full one (setup finished) it's Home.
 */
class RequireSetup
{
    public function __construct(private readonly TokenStore $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tokens->get() === null) {
            return redirect()->route('login');
        }

        if (! is_string(session('koma.setup'))) {
            return redirect()->route('home');
        }

        return $next($request);
    }
}
