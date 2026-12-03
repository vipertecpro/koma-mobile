<?php

namespace Tests\Feature;

use App\NativeComponents\SeriesBrowse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class BrowseTest extends TestCase
{
    public function test_the_series_list_shows_a_page_of_the_catalogue(): void
    {
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response($this->meta()),
            'api.koma.example/api/v1/series*' => Http::response($this->page([$this->card(1, 'starlight-relay'), $this->card(2, 'paper-lantern-club')], hasMore: true)),
        ]);

        $screen = $this->signIn('koma_mine')
            ->browse()
            ->assertNavTitle('Popular')
            ->assertSee('Starlight Relay')
            ->assertSee('Paper Lantern Club')
            ->assertSee('2026 · TV')
            ->assertSee('Ongoing')
            ->assertSee('More series')
            ->assertSet('page', 1)
            ->assertSet('hasMore', true)
            ->assertSet('letters', null);

        $this->assertSame('Donghua', $screen->get('menu')['origins'][1]['label']);
        $screen->tap('Starlight Relay')->assertNavigatedTo('/series/starlight-relay');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/series'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_scrolling_to_the_end_loads_the_next_page_once(): void
    {
        $this->fakeSeries(fn (array $query) => (string) ($query['page'] ?? '1') === '2'
            ? $this->page([$this->card(2, 'paper-lantern-club'), $this->card(3, 'tidal-archive')], page: 2)
            : $this->page([$this->card(1, 'starlight-relay'), $this->card(2, 'paper-lantern-club')], hasMore: true));

        $screen = $this->signIn()->browse()
            ->call('loadMore')
            ->assertSet('page', 2)
            ->assertSet('hasMore', false)
            ->assertSee('Tidal Archive')
            ->assertDontSee('More series');

        // The duplicate from page two isn't listed twice; there is nothing more to ask for.
        $this->assertSame([1, 2, 3], array_column($screen->get('series'), 'id'));
        $screen->call('loadMore');
        Http::assertSentCount(3);
    }

    public function test_search_is_passed_to_the_api(): void
    {
        $this->fakeSeries(fn (array $query) => isset($query['q'])
            ? $this->page([$this->card(30, 'starlight-relay-zero')], filters: ['q' => $query['q']])
            : $this->page([$this->card(1, 'starlight-relay')]));

        $this->signIn()->browse()
            ->set('query', '  starlight ')
            ->call('search')
            ->assertSee('Starlight Relay Zero')
            ->assertSee('“starlight”')
            ->assertNavTitle('Popular');

        $this->assertAsked(['sort' => 'popular', 'q' => 'starlight']);
    }

    public function test_lists_filters_and_letters_send_only_what_the_menu_offers(): void
    {
        // The API echoes what it applied; A to Z also counts the first letters.
        $this->fakeSeries(fn (array $query) => ($query['sort'] ?? 'popular') === 'title'
            ? $this->page([$this->card(4, 'link-click')], filters: $query, letters: [['letter' => 'l', 'count' => 1]])
            : $this->page([$this->card(1, 'starlight-relay')], filters: $query));

        $screen = $this->signIn()->browse()
            ->call('chooseList', 4)
            ->assertNavTitle('A to Z')
            ->assertSee('#')
            ->call('openFilters')
            ->assertSet('filtering', true)
            ->assertSee('Show results')
            ->call('pickOrigin', 1)
            ->call('pickGenre', 0)
            ->call('pickFormat', 99)
            ->call('applyFilters')
            ->assertSet('filtering', false)
            ->assertSee('Donghua')
            ->assertSee('Filters · 2')
            ->call('chooseLetter', 12)
            ->assertSee('Link Click');

        $this->assertSame('l', $screen->get('filters')['letter']);
        $this->assertAsked(['sort' => 'title', 'origin' => 'cn', 'genre' => 'Action']);
        $this->assertAsked(['sort' => 'title', 'origin' => 'cn', 'genre' => 'Action', 'letter' => 'l']);
    }

    public function test_what_the_screen_is_opened_with_is_checked_too(): void
    {
        $meta = $this->meta();
        unset($meta['browse']);
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response($meta),
            'api.koma.example/api/v1/series*' => Http::response(['data' => [$this->card(1, 'starlight-relay')], 'page' => 1, 'has_more' => false]),
        ]);

        $screen = $this->signIn();
        $screen = Native::test(SeriesBrowse::class, data: ['filters' => ['q' => str_repeat('a', 120), 'letter' => 'M', 'origin' => 'cn', 'debug' => '1']])
            ->assertSet('filters.letter', 'm')
            ->assertSet('filters.sort', 'popular')
            ->assertSee('Starlight Relay');

        $this->assertCount(1, $screen->get('menu')['lists']);
        // Nothing to check `origin` against, so it is dropped; the search is cut to 100.
        $this->assertAsked(['letter' => 'm', 'q' => str_repeat('a', 100)]);
        $this->assertFalse(session()->has('koma.browse-menu'), 'The fallback menu is not kept.');
    }

    public function test_removing_a_filter_and_clearing_them_all(): void
    {
        $this->fakeSeries(fn (array $query) => $this->page([$this->card(1, 'starlight-relay')], filters: $query));

        $this->signIn();
        Native::test(SeriesBrowse::class, data: ['filters' => ['origin' => 'cn', 'q' => 'relay']])
            ->assertSee('Remove filter: Donghua')
            ->call('removeChip', 0)
            ->assertDontSee('Remove filter: Donghua')
            ->assertSee('“relay”')
            ->call('clearFilters')
            ->assertDontSee('“relay”')
            ->assertSet('query', '');
    }

    public function test_nothing_found_says_so(): void
    {
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response($this->meta()),
            'api.koma.example/api/v1/series*' => Http::response($this->page([])),
        ]);

        $this->signIn()->browse()->assertSee('Nothing matches')->assertSee('Show everything');
    }

    public function test_a_revoked_token_sends_the_fan_to_sign_in(): void
    {
        Http::fake(['api.koma.example/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->signIn()->browse()->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
    }

    /** @param  callable(array<string, string>): array<string, mixed>  $answer */
    private function fakeSeries(callable $answer): void
    {
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response($this->meta()),
            'api.koma.example/api/v1/series*' => fn (Request $request) => Http::response($answer($request->data())),
        ]);
    }

    /** @param  array<string, string>  $query */
    private function assertAsked(array $query): void
    {
        Http::assertSent(function (Request $request) use ($query) {
            $sent = $request->data();
            ksort($sent);
            ksort($query);

            return str_starts_with($request->url(), 'https://api.koma.example/api/v1/series') && $sent === $query;
        });
    }

    private function browse()
    {
        return Native::visit('/series')->assertScreen(SeriesBrowse::class);
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @param  array<string, string>  $filters
     * @param  list<array{letter: string, count: int}>|null  $letters
     * @return array<string, mixed>
     */
    private function page(array $data, int $page = 1, bool $hasMore = false, array $filters = [], ?array $letters = null): array
    {
        return [
            'data' => $data,
            'page' => $page,
            'has_more' => $hasMore,
            'filters' => [...array_fill_keys(['genre', 'format', 'status', 'origin', 'letter', 'q'], null), 'sort' => 'popular', ...$filters],
            'letters' => $letters,
        ];
    }

    /** @return array<string, mixed> */
    private function card(int $id, string $slug): array
    {
        return [
            'id' => $id,
            'slug' => $slug,
            'title' => str($slug)->replace('-', ' ')->title()->toString(),
            'title_native' => null,
            'format' => 'tv',
            'status' => 'airing',
            'season' => 'fall',
            'year' => 2026,
            'studio' => 'Studio Kumo',
            'genres' => ['Sports', 'Drama'],
            'episodes_count' => 3,
            'watchers_count' => 2400,
        ];
    }

    /** @return array<string, mixed> */
    private function meta(): array
    {
        return [
            'app' => 'Koma',
            'api' => 'v1',
            'version' => '0.1.0',
            'laravel_rust' => '0.1.4',
            'browse' => [
                'lists' => [
                    ['label' => 'Popular', 'query' => []],
                    ['label' => 'Newest', 'query' => ['sort' => 'newest']],
                    ['label' => 'Ongoing', 'query' => ['status' => 'airing']],
                    ['label' => 'Recently added', 'query' => ['sort' => 'added']],
                    ['label' => 'A to Z', 'query' => ['sort' => 'title']],
                ],
                'formats' => [['value' => 'tv', 'label' => 'TV'], ['value' => 'movie', 'label' => 'Movies']],
                'origins' => [
                    ['value' => 'jp', 'label' => 'Anime', 'hint' => 'Japan'],
                    ['value' => 'cn', 'label' => 'Donghua', 'hint' => 'China'],
                ],
                'statuses' => [['value' => 'airing', 'label' => 'Ongoing']],
                'genres' => ['Action', 'Mystery'],
            ],
        ];
    }
}
