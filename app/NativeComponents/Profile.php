<?php

namespace App\NativeComponents;

use App\Native\Concerns\ListsPosts;
use App\Native\Screen;
use Illuminate\View\View;

/**
 * Another fan's profile: who they are, follow or unfollow, and their posts. The fan's own handle
 * opens Me instead, where they can change things.
 */
class Profile extends Screen
{
    use ListsPosts;

    public string $handle = '';

    /** @var array<string, mixed> */
    public array $profile = [];

    public bool $following = false;

    public bool $busy = false;

    public function mount(): void
    {
        $this->handle = (string) $this->param('handle');

        if ($this->handle === session('koma.handle')) {
            $this->replace('/me');

            return;
        }

        $found = $this->load(fn () => $this->koma()->profile($this->handle));

        if ($found === null) {
            return;
        }

        $this->profile = $found['profile'];
        $this->following = $found['following'];
        $this->loadPosts();
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return '@'.$this->handle;
    }

    public function openWatchlist(): void
    {
        $this->navigate('/@'.$this->handle.'/watchlist');
    }

    public function openCard(): void
    {
        $this->navigate('/@'.$this->handle.'/card');
    }

    /** Opens their conversation if there is one, or a new message to them. */
    public function message(): void
    {
        $this->navigate('/messages/new', ['to' => $this->handle]);
    }

    public function follow(): void
    {
        $this->changeFollow(true);
    }

    public function unfollow(): void
    {
        $this->changeFollow(false);
    }

    public function render(): View
    {
        return view('native.profile');
    }

    protected function fetchPosts(?int $before): array
    {
        return $this->koma()->userPosts($this->handle, $before);
    }

    protected function missingMessage(): string
    {
        return "There's no fan called @{$this->handle} on Koma.";
    }

    private function changeFollow(bool $follow): void
    {
        if ($this->busy || $this->following === $follow) {
            return;
        }

        $this->busy = true;
        $now = $this->act(fn () => $follow ? $this->koma()->follow($this->handle) : $this->koma()->unfollow($this->handle));
        $this->busy = false;

        if (is_bool($now)) {
            $change = $now === $this->following ? 0 : ($now ? 1 : -1);
            $this->following = $now;
            $this->haptic();
            $this->profile['followers_count'] = max(0, (int) ($this->profile['followers_count'] ?? 0) + $change);
        }
    }
}
