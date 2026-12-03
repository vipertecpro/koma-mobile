<?php

namespace App\Http\Middleware;

use App\Services\AppLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With the app lock on, a fan who stepped away for ten minutes unlocks before the next screen.
 *
 * NativePHP runs this on every navigation to a guarded screen. It also asks on the first screen
 * after the app launches: PHP boots once per launch and stays warm, so "nothing marked launched in
 * this container yet" means the app has just been opened, and the session (which outlives the app
 * being closed) can't vouch for whoever is holding the phone now.
 */
class RequireUnlock
{
    /** Bound in the container once this launch has passed the lock. */
    public const LAUNCHED = 'koma.launched';

    public function __construct(private readonly AppLock $lock) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->bound(self::LAUNCHED)) {
            app()->instance(self::LAUNCHED, true);
            $this->lock->relock();
        }

        if ($this->lock->locked()) {
            redirect()->setIntendedUrl($request->getRequestUri());

            return redirect()->route('locked');
        }

        $this->lock->touch();

        return $next($request);
    }
}
