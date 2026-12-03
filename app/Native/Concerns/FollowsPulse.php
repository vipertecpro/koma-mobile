<?php

namespace App\Native\Concerns;

use App\Native\Unread;

/**
 * For screens that stay current without a socket: the inbox and a conversation. Each asks the
 * cheap `GET /conversations/pulse` on a timer (#[Poll] on the screen) and loads more only when
 * its version moves. The unread totals land in the session, where the tab bar's badge reads them.
 *
 * The timer only runs while the app is in front: the phone suspends it in the background. A
 * tick that comes long after the last one means the app has just come back, so the screen
 * reloads in full instead of trusting the version alone.
 */
trait FollowsPulse
{
    /** The pulse version this screen last caught up with. */
    public string $pulseVersion = '';

    /** When the timer last ran, as a Unix time. */
    public int $lastTick = 0;

    /** Seconds after which a tick is treated as coming back from the background. */
    protected int $awayAfter = 60;

    /** The version the last pulse reported, kept until the reload it asked for has worked. */
    protected ?string $seenVersion = null;

    /**
     * Asks the pulse. True when something changed since this screen last looked (or the app
     * has been away), false when nothing did or the pulse couldn't be reached.
     */
    protected function pulseMoved(): bool
    {
        $now = now()->getTimestamp();
        $away = $this->lastTick > 0 && $now - $this->lastTick > $this->awayAfter;
        $this->lastTick = $now;

        $pulse = $this->quietly(fn () => $this->koma()->pulse());

        if ($pulse === null) {
            return false;
        }

        Unread::remember($pulse['unread']);
        $this->seenVersion = $pulse['version'];

        return $away || $pulse['version'] !== $this->pulseVersion;
    }

    /**
     * Called once the reload a moved pulse asked for has worked. Until then the old version
     * stays, so a fetch that fails is tried again on the next tick instead of being skipped.
     */
    protected function caughtUp(): void
    {
        if ($this->seenVersion !== null) {
            $this->pulseVersion = $this->seenVersion;
        }
    }
}
