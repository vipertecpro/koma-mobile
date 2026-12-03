<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Native\Ui;
use App\Services\Reminders;
use Illuminate\View\View;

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

    public function mount(): void
    {
        $this->refresh();
    }

    /** Pull to refresh, "Try again" and "Check again". */
    public function refresh(): void
    {
        $status = $this->koma()->status();

        // Offline on a refresh: keep the shelves the fan was looking at, and say why.
        if (! $status['online'] && $this->discover !== null && $this->tokens()->get() !== null) {
            $this->say("Can't reach Koma's server. Check your connection and try again.");

            return;
        }

        $this->api = $status;
        $this->me = null;
        $this->discover = null;
        $this->signedIn = $this->tokens()->get() !== null;

        if (! $this->api['online'] || ! $this->signedIn) {
            return;
        }

        $this->me = $this->optional(fn () => $this->koma()->me()['me']);

        // A revoked token has already sent the fan to sign in.
        if ($this->tokens()->get() === null) {
            return;
        }

        $this->discover = $this->optional(fn () => $this->koma()->discover());

        if ($this->discover !== null) {
            // Keeps the birthday reminder in step with a 推し chosen on the web.
            $oshi = $this->discover['oshi'] ?? null;
            app(Reminders::class)->oshi(
                is_array($oshi['character'] ?? null) ? $oshi['character'] : null,
                is_array($oshi['birthday'] ?? null) ? $oshi['birthday'] : null,
            );
        }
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
