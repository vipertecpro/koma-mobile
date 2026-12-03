<?php

namespace App\NativeComponents;

use App\Native\Concerns\FollowsPulse;
use App\Native\Screen;
use App\Native\Unread;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;

/**
 * Messages: the inbox and requests (people the fan doesn't follow who wrote first). The list
 * reloads only when the pulse's version moves, checked every 15 seconds while it's open.
 */
class Inbox extends Screen
{
    use FollowsPulse;

    /** 'inbox' or 'requests'. */
    public string $folder = 'inbox';

    /** @var list<array<string, mixed>> */
    public array $conversations = [];

    public ?int $next = null;

    /** @var array{inbox: int, requests: int} */
    public array $unread = ['inbox' => 0, 'requests' => 0];

    public bool $readReceipts = true;

    public function mount(): void
    {
        $page = $this->load(fn () => $this->koma()->conversations($this->folder));

        if ($page === null) {
            return;
        }

        $this->conversations = $page['conversations'];
        $this->next = $page['next'];
        $this->unread = $page['unread'];
        $this->readReceipts = $page['read_receipts'];
        Unread::remember($page['unread']);
        $this->lastTick = now()->getTimestamp();
    }

    public function onResume(): void
    {
        $this->mount();
    }

    public function refresh(): void
    {
        $this->mount();
    }

    #[Poll(15000)]
    public function tick(): void
    {
        if ($this->failure !== null || ! $this->pulseMoved()) {
            return;
        }

        // Reloading because the timer said so doesn't count as the fan being there.
        $this->polling = true;

        try {
            $this->mount();
        } finally {
            $this->polling = false;
        }

        if ($this->failure === null) {
            $this->caughtUp();
        }
    }

    public function isTabRoot(): bool
    {
        return true;
    }

    public function navTitle(): string
    {
        return 'Messages';
    }

    public function showFolder(int $requests): void
    {
        $this->folder = $requests === 1 ? 'requests' : 'inbox';
        $this->conversations = [];
        $this->next = null;
        $this->loaded = false;
        $this->mount();
    }

    public function more(): void
    {
        if ($this->next === null) {
            return;
        }

        $page = $this->optional(fn () => $this->koma()->conversations($this->folder, $this->next));

        if ($page === null) {
            $this->say("More didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($this->conversations, 'id');
        $this->conversations = [...$this->conversations, ...array_values(array_filter($page['conversations'], fn (array $c) => ! in_array($c['id'], $seen, true)))];
        $this->next = $page['next'];
    }

    public function open(int $index): void
    {
        $id = $this->conversations[$index]['id'] ?? null;

        if (is_int($id)) {
            $this->navigate("/messages/{$id}");
        }
    }

    public function compose(): void
    {
        $this->navigate('/messages/new');
    }

    public function newGroup(): void
    {
        $this->navigate('/messages/group');
    }

    public function toggleReceipts(): void
    {
        $on = $this->act(fn () => $this->koma()->setReadReceipts(! $this->readReceipts));

        if ($on !== null) {
            $this->readReceipts = $on;
        }
    }

    public function render(): View
    {
        return view('native.inbox');
    }
}
