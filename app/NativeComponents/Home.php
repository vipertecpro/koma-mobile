<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Native\Ui;
use App\Native\Unread;
use App\Services\Reminders;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;

/**
 * The first screen. Signed-in fans get a greeting, their 推し, today's featured series, where
 * they left off, and what everyone is watching. Guests get a welcome and the way in. When the
 * server can't be reached, that is all the screen says, with a way to try again.
 *
 * Pull down to refresh.
 */
class Home extends Screen
{
    /** @var array<string, mixed> KomaApi::status(): online, url and versions, or why not. */
    public array $api = [];

    /** @var array<string, mixed>|null */
    public ?array $me = null;

    /** @var array<string, mixed>|null The shelves: oshi, born_today, featured, continuing, popular, airing, top_rated. */
    public ?array $discover = null;

    public bool $signedIn = false;

    /** The handle of the fan the shelves were loaded for, so another fan never sees them. */
    public ?string $shownFor = null;

    public function mount(): void
    {
        $this->refresh();
    }

    /** Pull to refresh, "Try again" and "Check again". */
    /**
     * Keeps the Messages tab's badge current while Home is open: one cheap pulse every 30
     * seconds, which never counts as the fan being there and never toasts.
     */
    #[Poll(30000)]
    public function pulse(): void
    {
        if ($this->tokens()->get() === null) {
            return;
        }

        $pulse = $this->quietly(fn () => $this->koma()->pulse());

        if ($pulse !== null) {
            Unread::remember($pulse['unread']);
        }
    }

    public function refresh(): void
    {
        $status = $this->koma()->status();
        $signedIn = $this->tokens()->get() !== null;
        $sameFan = $signedIn && $this->shownFor !== null && $this->shownFor === session('koma.handle');

        // Offline, or told to wait, on a refresh: keep the shelves the fan was looking at, and say why.
        if (! $status['online'] && $this->discover !== null && $sameFan) {
            $this->say($status['reason'] === 'busy'
                ? 'Too many tries. Wait a minute and try again.'
                : "Can't reach Koma's server. Check your connection and try again.");

            return;
        }

        $this->api = $status;
        $this->signedIn = $signedIn;

        // Another fan, or none: nothing of the last one's stays on the screen.
        if (! $sameFan) {
            $this->me = null;
            $this->discover = null;
            $this->shownFor = null;
        }

        if (! $this->api['online'] || ! $this->signedIn) {
            return;
        }

        $me = $this->optional(fn () => $this->koma()->me()['me']);

        // A revoked token has already sent the fan to sign in.
        if ($this->tokens()->get() === null) {
            return;
        }

        $discover = $this->optional(fn () => $this->koma()->discover());

        // A refresh that fails part way keeps what was showing.
        $this->me = $me ?? $this->me;

        if ($discover === null) {
            if ($this->discover !== null) {
                $this->say("Home didn't refresh. Pull down to try again.");
            }

            return;
        }

        $this->discover = $discover;
        $this->shownFor = session('koma.handle');

        // Keeps the birthday reminder in step with a 推し chosen on the web.
        $oshi = $discover['oshi'] ?? null;
        app(Reminders::class)->oshi(
            is_array($oshi['character'] ?? null) ? $oshi['character'] : null,
            is_array($oshi['birthday'] ?? null) ? $oshi['birthday'] : null,
        );
    }

    public function openFeatured(): void
    {
        $path = Ui::path('/series/', $this->discover['featured']['series']['slug'] ?? null);

        if ($path !== null) {
            $this->navigate($path);
        }
    }

    /** "Find a series" on the empty-watchlist card. */
    public function browse(): void
    {
        $this->navigate('/series');
    }

    /** "Sign in" on the welcome. */
    public function signIn(): void
    {
        $this->navigate('/login');
    }

    public function isTabRoot(): bool
    {
        return true;
    }

    public function navTitle(): string
    {
        return 'Home';
    }

    public function render(): View
    {
        return view('native.home');
    }
}
