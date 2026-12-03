<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Browse the catalogue: Koma's lists (popular, newest, recently added, A to Z), a title search,
 * filters for type, origin and genre in a sheet, and the first letter when the list is A to Z.
 * The list loads 24 series at a time as the fan scrolls.
 *
 * The buttons pass positions in the menu (integers), never the API's strings, so nothing the
 * server sends ends up inside a press handler.
 */
class SeriesBrowse extends Screen
{
    /** The first letters A to Z offers; "0" stands for a number or symbol. */
    public const LETTERS = ['0', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z'];

    private const KEYS = ['sort', 'status', 'format', 'origin', 'genre', 'letter', 'q'];

    private const LAST_PAGE = 200;

    /** @var array{lists: list<array{label: string, query: array<string, string>}>, formats: list<array{value: string, label: string, hint: string|null}>, origins: list<array{value: string, label: string, hint: string|null}>, statuses: list<array{value: string, label: string, hint: string|null}>, genres: list<string>} */
    public array $menu = ['lists' => [], 'formats' => [], 'origins' => [], 'statuses' => [], 'genres' => []];

    /** @var array<string, string|null> The filters the API applied, as it echoed them. */
    public array $filters = [];

    /** @var list<array{letter: string, count: int}>|null How many series start with each letter, with A to Z only. */
    public ?array $letters = null;

    /** @var list<array<string, mixed>> */
    public array $series = [];

    public int $page = 1;

    public bool $hasMore = false;

    /** What is typed in the search field. */
    public string $query = '';

    /** The filters sheet is open, with these choices not yet applied. */
    public bool $filtering = false;

    /** @var array{format: string|null, origin: string|null, genre: string|null} */
    public array $draft = ['format' => null, 'origin' => null, 'genre' => null];

    public function mount(): void
    {
        $this->menu = $this->optional(fn () => $this->koma()->browseMenu()) ?? $this->menu;

        $asked = $this->data('filters');
        $this->show(is_array($asked) ? $asked : []);
    }

    /** Pull to refresh (iOS) and "Try again": the same filters, from the first page. */
    public function reload(): void
    {
        $this->show($this->filters);
    }

    public function search(): void
    {
        $this->show([...$this->filters, 'letter' => null, 'q' => $this->query]);
    }

    public function chooseList(int $index): void
    {
        $list = $this->menu['lists'][$index] ?? null;

        if ($list === null) {
            return;
        }

        $this->show([
            'format' => $this->filters['format'] ?? null,
            'origin' => $this->filters['origin'] ?? null,
            'genre' => $this->filters['genre'] ?? null,
            'q' => $this->filters['q'] ?? null,
            ...$list['query'],
        ]);
    }

    public function chooseLetter(int $index): void
    {
        $this->show([...$this->filters, 'sort' => 'title', 'letter' => self::LETTERS[$index] ?? null]);
    }

    /** The × on an applied filter's chip. */
    public function removeFilter(string $key): void
    {
        if (! in_array($key, ['format', 'origin', 'genre', 'status', 'q'], true)) {
            return;
        }

        if ($key === 'q') {
            $this->query = '';
        }

        $this->show([...$this->filters, $key => null]);
    }

    /** The × on the chip at this position in applied(). */
    public function removeChip(int $index): void
    {
        $key = $this->applied()[$index]['key'] ?? null;

        if ($key !== null) {
            $this->removeFilter($key);
        }
    }

    public function clearFilters(): void
    {
        $this->query = '';
        $this->show(['sort' => $this->filters['sort'] ?? null]);
    }

    public function openFilters(): void
    {
        $this->draft = [
            'format' => $this->filters['format'] ?? null,
            'origin' => $this->filters['origin'] ?? null,
            'genre' => $this->filters['genre'] ?? null,
        ];
        $this->filtering = true;
    }

    public function closeFilters(): void
    {
        $this->filtering = false;
    }

    /** The chips in the sheet: each picks its option, or clears it when it was already picked. */
    public function pickFormat(int $index): void
    {
        $this->pick('format', $this->menu['formats'][$index]['value'] ?? null);
    }

    public function pickOrigin(int $index): void
    {
        $this->pick('origin', $this->menu['origins'][$index]['value'] ?? null);
    }

    public function pickGenre(int $index): void
    {
        $this->pick('genre', $this->menu['genres'][$index] ?? null);
    }

    public function applyFilters(): void
    {
        $this->filtering = false;
        $this->show([...$this->filters, ...$this->draft]);
    }

    /** The next 24, when the list nears its end or "More series" is tapped. */
    public function loadMore(): void
    {
        if (! $this->hasMore || $this->page >= self::LAST_PAGE) {
            return;
        }

        $next = $this->optional(fn () => $this->koma()->browseSeries($this->filters, $this->page + 1));

        if ($next === null) {
            $this->say("More series didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($this->series, 'id');
        $this->series = [
            ...$this->series,
            ...array_values(array_filter($next['data'], fn (array $series) => ! in_array($series['id'] ?? null, $seen, true))),
        ];
        $this->page = $next['page'];
        $this->hasMore = $next['has_more'];
    }

    /** The title in the bar: the list's name, or "Browse series" when filters make it a search. */
    public function navTitle(): string
    {
        return $this->currentList()['label'] ?? 'Browse series';
    }

    public function isTabRoot(): bool
    {
        return true;
    }

    /**
     * The menu's list these filters stand for (sort and status match), if any.
     *
     * @return array{label: string, query: array<string, string>}|null
     */
    public function currentList(): ?array
    {
        foreach ($this->menu['lists'] as $list) {
            $sort = $list['query']['sort'] ?? 'popular';
            $status = $list['query']['status'] ?? null;

            if ($sort === ($this->filters['sort'] ?? 'popular') && $status === ($this->filters['status'] ?? null)) {
                return $list;
            }
        }

        return null;
    }

    /**
     * The applied filters as chips the fan can remove: key and label.
     *
     * @return list<array{key: string, label: string}>
     */
    public function applied(): array
    {
        $label = fn (string $group, ?string $value) => collect($this->menu[$group])->firstWhere('value', $value)['label'] ?? $value;
        $chips = [];

        foreach (['format' => 'formats', 'origin' => 'origins'] as $key => $group) {
            if (filled($this->filters[$key] ?? null)) {
                $chips[] = ['key' => $key, 'label' => (string) $label($group, $this->filters[$key])];
            }
        }

        if (filled($this->filters['genre'] ?? null)) {
            $chips[] = ['key' => 'genre', 'label' => (string) $this->filters['genre']];
        }

        if (filled($this->filters['status'] ?? null) && $this->currentList() === null) {
            $chips[] = ['key' => 'status', 'label' => (string) $label('statuses', $this->filters['status'])];
        }

        if (filled($this->filters['q'] ?? null)) {
            $chips[] = ['key' => 'q', 'label' => '“'.$this->filters['q'].'”'];
        }

        return $chips;
    }

    public function render(): View
    {
        return view('native.series-browse', [
            'current' => $this->currentList(),
            'chips' => $this->applied(),
        ]);
    }

    private function pick(string $group, ?string $value): void
    {
        if ($value !== null) {
            $this->draft[$group] = $this->draft[$group] === $value ? null : $value;
        }
    }

    /**
     * Loads the first page for these filters. Values the menu doesn't offer are dropped here, as
     * the API would drop them, so the chips only ever show what was applied.
     *
     * @param  array<string, mixed>  $asked
     */
    private function show(array $asked): void
    {
        $values = fn (array $options) => array_column($options, 'value');
        $rules = [
            'sort' => [Rule::in(['popular', 'newest', 'added', 'title'])],
            'status' => [Rule::in($values($this->menu['statuses']))],
            'format' => [Rule::in($values($this->menu['formats']))],
            'origin' => [Rule::in($values($this->menu['origins']))],
            'genre' => [Rule::in($this->menu['genres'])],
            'letter' => ['regex:/^[a-z0]$/'],
            'q' => ['string', 'max:100'],
        ];
        $input = array_filter(
            array_intersect_key($asked, array_flip(self::KEYS)),
            fn (mixed $value) => is_string($value) && trim($value) !== '',
        );
        // As the API reads them: a long search is cut rather than dropped, and `M` is `m`.
        if (isset($input['q'])) {
            $input['q'] = mb_substr(trim($input['q']), 0, 100);
        }
        if (isset($input['letter'])) {
            $input['letter'] = strtolower($input['letter']);
        }
        $filters = array_map('trim', Validator::make($input, $rules)->valid());

        $result = $this->load(fn () => $this->koma()->browseSeries($filters));

        if ($result === null) {
            $this->filters = [...array_fill_keys(self::KEYS, null), ...$filters];

            return;
        }

        $this->filters = $result['filters'];
        $this->letters = $result['letters'];
        $this->series = $result['data'];
        $this->page = $result['page'];
        $this->hasMore = $result['has_more'];
        $this->query = (string) ($this->filters['q'] ?? '');
    }
}
