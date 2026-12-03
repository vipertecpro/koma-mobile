<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Native\SeriesTheme;
use App\Native\Ui;
use App\Native\WearsSeriesColour;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Geolocation\LocationReceived;
use Native\Mobile\Facades\Geolocation;

/**
 * One series, in its own colour: the hero, the fan's watchlist entry (status, progress, score),
 * the story, the cast, the episodes with the spoiler shield, and 聖地巡礼, the real places the
 * story is set in.
 *
 * The pilgrimage asks the phone where it is and measures the distance here, on the phone; only a
 * place's id goes to Koma when the fan stamps it, never their position.
 */
class SeriesShow extends Screen implements WearsSeriesColour
{
    /** Close enough to stamp a place: about ten minutes' walk. */
    public const STAMP_RANGE = 1000;

    public const STATUSES = ['watching' => 'Watching', 'completed' => 'Completed', 'planned' => 'Plan to watch', 'paused' => 'Paused', 'dropped' => 'Dropped'];

    /** The first episodes shown before "Show all". */
    private const FIRST_EPISODES = 24;

    public string $slug = '';

    /** @var array<string, mixed> */
    public array $series = [];

    public ?string $synopsis = null;

    public ?string $synopsisUrl = null;

    /** @var list<string> */
    public array $tags = [];

    /** @var list<array<string, mixed>> */
    public array $cast = [];

    /** @var list<array<string, mixed>> */
    public array $episodes = [];

    /** @var array{status: string, progress: int, score: int|null}|null */
    public ?array $entry = null;

    /** @var list<int> Episodes whose discussion is behind the spoiler shield for this fan. */
    public array $covered = [];

    /** @var list<array<string, mixed>> */
    public array $places = [];

    public bool $allEpisodes = false;

    public bool $storyOpen = false;

    public bool $saving = false;

    public bool $scoring = false;

    /** @var array{latitude: float, longitude: float}|null Where the phone is. Never sent anywhere. */
    public ?array $here = null;

    /** 'idle', 'finding' or 'failed'. */
    public string $locating = 'idle';

    public function mount(): void
    {
        $this->slug = (string) $this->param('slug');
        $detail = $this->load(fn () => $this->koma()->series($this->slug));

        if ($detail === null) {
            return;
        }

        $this->series = $detail['series'];
        $this->synopsis = $detail['synopsis'];
        $this->synopsisUrl = Ui::image($detail['synopsis_url']) ?? null;
        $this->tags = $detail['tags'];
        $this->cast = $detail['cast'];
        $this->episodes = $detail['episodes'];
        $this->entry = $this->entryFrom($detail['entry']);
        $this->covered = $detail['covered'];
        $this->places = $detail['places'];
        $this->storyOpen = mb_strlen((string) $this->synopsis) <= 320;
        SeriesTheme::wear($this->series['theme_colour'] ?? null);
    }

    public function onResume(): void
    {
        SeriesTheme::wear($this->series['theme_colour'] ?? null);
    }

    /** Pull to refresh. */
    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return (string) ($this->series['title'] ?? 'Series');
    }

    public function add(): void
    {
        $this->save(['status' => 'watching', 'progress' => 0]);
    }

    public function plan(): void
    {
        $this->save(['status' => 'planned', 'progress' => 0]);
    }

    public function chooseStatus(int $index): void
    {
        $status = array_keys(self::STATUSES)[$index] ?? null;

        if ($status !== null && $status !== ($this->entry['status'] ?? null)) {
            $this->save(['status' => $status]);
        }
    }

    public function openScore(): void
    {
        $this->scoring = true;
    }

    public function closeScore(): void
    {
        $this->scoring = false;
    }

    /** 1 to 10, or 0 for no score. */
    public function chooseScore(int $score): void
    {
        $this->scoring = false;

        if ($score >= 0 && $score <= 10) {
            $this->save(['score' => $score === 0 ? null : $score]);
        }
    }

    public function episodeLess(): void
    {
        if ($this->entry !== null && $this->entry['progress'] > 0) {
            $this->save(['progress' => $this->entry['progress'] - 1]);
        }
    }

    public function episodeMore(): void
    {
        if ($this->entry !== null && $this->entry['progress'] < $this->total()) {
            $this->save(['progress' => $this->entry['progress'] + 1]);
        }
    }

    public function showAllEpisodes(): void
    {
        $this->allEpisodes = true;
    }

    public function toggleStory(): void
    {
        $this->storyOpen = ! $this->storyOpen;
    }

    /** "How far am I?": asks the phone for one fix. The answer arrives as LocationReceived. */
    public function locate(): void
    {
        $this->locating = 'finding';
        Geolocation::getCurrentPosition(true);
    }

    #[On(LocationReceived::class)]
    public function located($success = null, $latitude = null, $longitude = null, $accuracy = null, $timestamp = null, $provider = null, $error = null): void
    {
        if ($this->locating !== 'finding') {
            return;
        }

        if ($success && is_numeric($latitude) && is_numeric($longitude)) {
            $this->here = ['latitude' => (float) $latitude, 'longitude' => (float) $longitude];
            $this->locating = 'idle';

            return;
        }

        $this->locating = 'failed';
    }

    public function stamp(int $place): void
    {
        $line = $this->place($place);

        if ($line === null || ! empty($line['stamped']) || ($this->metres($line) ?? INF) > self::STAMP_RANGE) {
            return;
        }

        $this->stampChanged($place, $this->act(fn () => $this->koma()->stamp($place)), 'Stamped. 巡礼, おつかれさまでした.');
    }

    public function unstamp(int $place): void
    {
        $line = $this->place($place);

        if ($line !== null && ! empty($line['stamped'])) {
            $this->stampChanged($place, $this->act(fn () => $this->koma()->unstamp($place)), 'The stamp is out of your book.');
        }
    }

    /** How many episodes the stepper counts to. */
    public function total(): int
    {
        return max((int) ($this->series['episodes_count'] ?? 0), count($this->episodes), 0);
    }

    /** Episodes the fan has seen: all of them once completed. */
    public function watched(): int
    {
        if ($this->entry === null) {
            return 0;
        }

        return $this->entry['status'] === 'completed' ? count($this->episodes) : $this->entry['progress'];
    }

    /** @param  array<string, mixed>  $place */
    public function metres(array $place): ?float
    {
        if ($this->here === null || ! is_numeric($place['latitude'] ?? null) || ! is_numeric($place['longitude'] ?? null)) {
            return null;
        }

        return Ui::metres($this->here, ['latitude' => (float) $place['latitude'], 'longitude' => (float) $place['longitude']]);
    }

    public function render(): View
    {
        $places = array_map(fn (array $place) => [...$place, 'metres' => $this->metres($place)], $this->places);

        if ($this->here !== null) {
            usort($places, fn (array $a, array $b) => ($a['metres'] ?? INF) <=> ($b['metres'] ?? INF));
        }

        return view('native.series-show', [
            'shown' => $this->allEpisodes ? $this->episodes : array_slice($this->episodes, 0, self::FIRST_EPISODES),
            'watched' => $this->watched(),
            'total' => $this->total(),
            'pilgrimage' => $places,
            'statuses' => array_values(self::STATUSES),
            'statusIndex' => $this->entry !== null ? array_search($this->entry['status'], array_keys(self::STATUSES), true) : false,
        ]);
    }

    protected function missingMessage(): string
    {
        return "This series isn't on Koma, or it has been taken down.";
    }

    /** @param  array{status?: string, progress?: int, score?: int|null}  $changes */
    private function save(array $changes): void
    {
        if ($this->saving) {
            return;
        }

        $next = [...($this->entry ?? ['status' => 'watching', 'progress' => 0, 'score' => null]), ...$changes];
        $next['progress'] = max(0, min((int) $next['progress'], $this->total()));
        $this->saving = true;

        $saved = $this->act(fn () => $this->koma()->saveWatchlistEntry($this->slug, $next['status'], $next['progress'], $next['score']));

        $this->saving = false;

        if (is_array($saved)) {
            $this->entry = $this->entryFrom($saved) ?? $next;
        }
    }

    /**
     * @param  array<string, mixed>|null  $entry
     * @return array{status: string, progress: int, score: int|null}|null
     */
    private function entryFrom(?array $entry): ?array
    {
        if ($entry === null || ! is_string($entry['status'] ?? null)) {
            return null;
        }

        return [
            'status' => $entry['status'],
            'progress' => max(0, (int) ($entry['progress'] ?? 0)),
            'score' => is_int($entry['score'] ?? null) ? $entry['score'] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function place(int $id): ?array
    {
        return collect($this->places)->firstWhere('id', $id);
    }

    /** @param  array{stamped: bool, stamps_count: int}|null  $result */
    private function stampChanged(int $place, ?array $result, string $message): void
    {
        if ($result === null) {
            return;
        }

        $this->places = array_map(
            fn (array $line) => ($line['id'] ?? null) === $place ? [...$line, ...$result] : $line,
            $this->places,
        );
        $this->haptic();
        $this->say($message);
    }
}
