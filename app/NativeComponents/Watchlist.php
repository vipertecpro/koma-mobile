<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\View\View;

/**
 * Another fan's watchlist (or the fan's own): fifty lines at a time, most recently changed first,
 * narrowed by status on the phone. A banned fan's watchlist is a 404, shown as not found.
 */
class Watchlist extends Screen
{
    public string $handle = '';

    /** @var list<array{series: array<string, mixed>, status: string, progress: int, score: int|null}> */
    public array $lines = [];

    public ?string $next = null;

    /** The status being shown, or '' for all. */
    public string $status = '';

    public function mount(): void
    {
        $this->handle = (string) $this->param('handle');
        $page = $this->load(fn () => $this->koma()->watchlist($this->handle));

        if ($page !== null) {
            $this->lines = $page['data'];
            $this->next = $page['next'];
        }
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return 'Watchlist';
    }

    public function more(): void
    {
        if ($this->next === null) {
            return;
        }

        $page = $this->optional(fn () => $this->koma()->watchlist($this->handle, $this->next));

        if ($page === null) {
            $this->say("More didn't load. Try again in a moment.");

            return;
        }

        $seen = array_map(fn (array $line) => $line['series']['slug'], $this->lines);
        $this->lines = [...$this->lines, ...array_values(array_filter($page['data'], fn (array $line) => ! in_array($line['series']['slug'], $seen, true)))];
        $this->next = $page['next'];
    }

    public function show(int $index): void
    {
        $keys = array_keys(SeriesShow::STATUSES);
        $this->status = $index >= 0 && isset($keys[$index]) ? $keys[$index] : '';
    }

    public function render(): View
    {
        return view('native.watchlist', [
            'statuses' => SeriesShow::STATUSES,
            'shown' => $this->status === '' ? $this->lines : array_values(array_filter($this->lines, fn (array $line) => $line['status'] === $this->status)),
        ]);
    }

    protected function missingMessage(): string
    {
        return "There's no fan called @{$this->handle} on Koma.";
    }
}
