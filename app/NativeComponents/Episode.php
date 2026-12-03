<?php

namespace App\NativeComponents;

use App\Native\Concerns\ListsPosts;
use App\Native\Screen;
use App\Native\SeriesTheme;
use App\Native\WearsSeriesColour;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * One episode and what fans say about it, in the series' colour.
 *
 * The spoiler shield: until the fan has watched this episode, the API sends posts about it
 * covered (no text, no pictures), and this screen says why. "I've watched it" moves the fan's
 * progress on, and the discussion uncovers.
 */
class Episode extends Screen implements WearsSeriesColour
{
    use ListsPosts;

    public string $slug = '';

    public int $number = 0;

    /** @var array<string, mixed> */
    public array $series = [];

    /** @var array<string, mixed> */
    public array $episode = [];

    public bool $watched = false;

    /** The API keeps this episode's discussion shielded for the fan. */
    public bool $covered = false;

    public int $progress = 0;

    public ?int $previous = null;

    public ?int $next = null;

    public bool $marking = false;

    public function mount(): void
    {
        $this->slug = (string) $this->param('slug');
        $this->number = (int) $this->param('number');

        $detail = $this->load(fn () => $this->koma()->series($this->slug));

        if ($detail === null) {
            return;
        }

        $episode = Arr::first($detail['episodes'], fn (array $episode) => ($episode['number'] ?? null) === $this->number);

        if ($episode === null) {
            $this->failure = ['kind' => 'missing', 'message' => "This series has no episode {$this->number}.", 'reason' => null];

            return;
        }

        $numbers = array_column($detail['episodes'], 'number');
        $this->series = $detail['series'];
        $this->episode = $episode;
        $this->progress = (int) ($detail['entry']['progress'] ?? 0);
        $this->watched = $this->number <= $this->progress || ($detail['entry']['status'] ?? null) === 'completed';
        $this->covered = ! $this->watched && in_array($this->number, $detail['covered'], true);
        $this->previous = in_array($this->number - 1, $numbers, true) ? $this->number - 1 : null;
        $this->next = in_array($this->number + 1, $numbers, true) ? $this->number + 1 : null;

        SeriesTheme::wear($this->series['theme_colour'] ?? null);
        $this->loadPosts();
    }

    public function onResume(): void
    {
        SeriesTheme::wear($this->series['theme_colour'] ?? null);
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return 'Episode '.$this->number;
    }

    /** "I've watched it": progress only ever moves forward, so this never undoes anything. */
    public function markWatched(): void
    {
        if ($this->watched || $this->marking) {
            return;
        }

        $this->marking = true;
        $entry = $this->act(fn () => $this->koma()->markWatched($this->slug, $this->number));
        $this->marking = false;

        if (is_array($entry)) {
            $this->progress = max($this->progress, (int) ($entry['progress'] ?? $this->number));
            $this->watched = true;
            $this->covered = false;
            $this->loadPosts();
            $this->haptic();
            $this->say('Marked as watched. The discussion is open.');
        }
    }

    public function previousEpisode(): void
    {
        if ($this->previous !== null) {
            $this->replace("/series/{$this->slug}/episodes/{$this->previous}");
        }
    }

    public function nextEpisode(): void
    {
        if ($this->next !== null) {
            $this->replace("/series/{$this->slug}/episodes/{$this->next}");
        }
    }

    /** "Post about this episode": the composer, already about it. */
    public function compose(): void
    {
        $this->navigate('/compose', ['series' => $this->slug, 'episode' => $this->number]);
    }

    public function render(): View
    {
        return view('native.episode');
    }

    protected function fetchPosts(?int $before): array
    {
        return $this->koma()->episodePosts($this->slug, $this->number, $before);
    }

    protected function missingMessage(): string
    {
        return "This series isn't on Koma, or it has been taken down.";
    }
}
