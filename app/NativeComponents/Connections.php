<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\View\View;

/** A fan's followers, or the people they follow, 30 at a time, newest first. */
class Connections extends Screen
{
    public string $handle = '';

    /** 'followers' or 'following'. */
    public string $direction = 'followers';

    /** @var list<array<string, mixed>> */
    public array $people = [];

    public ?string $next = null;

    public function mount(): void
    {
        $this->handle = (string) $this->param('handle');
        $this->direction = $this->param('direction') === 'following' ? 'following' : 'followers';

        $page = $this->load(fn () => $this->page(null));

        if ($page !== null) {
            $this->people = $page['data'];
            $this->next = $page['next'];
        }
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return $this->direction === 'following' ? 'Following' : 'Followers';
    }

    public function more(): void
    {
        if ($this->next === null) {
            return;
        }

        $page = $this->optional(fn () => $this->page($this->next));

        if ($page === null) {
            $this->say("More people didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($this->people, 'handle');
        $this->people = [...$this->people, ...array_values(array_filter($page['data'], fn (array $p) => ! in_array($p['handle'] ?? null, $seen, true)))];
        $this->next = $page['next'];
    }

    public function render(): View
    {
        return view('native.connections');
    }

    protected function missingMessage(): string
    {
        return "There's no fan called @{$this->handle} on Koma.";
    }

    /** @return array{data: list<array<string, mixed>>, next: string|null} */
    private function page(?string $before): array
    {
        return $this->direction === 'following'
            ? $this->koma()->following($this->handle, $before)
            : $this->koma()->followers($this->handle, $before);
    }
}
