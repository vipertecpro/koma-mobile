<?php

namespace App\Native;

/**
 * The unread count behind the Messages tab's badge: unread conversations plus waiting requests,
 * from the last pulse or inbox the app read. Kept in the session, so it's this fan's only.
 */
class Unread
{
    /** @param array{inbox?: int, requests?: int} $unread */
    public static function remember(array $unread): void
    {
        session()->put('koma.unread', max(0, (int) ($unread['inbox'] ?? 0)) + max(0, (int) ($unread['requests'] ?? 0)));
    }

    /** The badge's text, or null for none. */
    public static function badge(): ?string
    {
        $unread = (int) session('koma.unread', 0);

        return $unread > 0 ? ($unread > 99 ? '99+' : (string) $unread) : null;
    }
}
