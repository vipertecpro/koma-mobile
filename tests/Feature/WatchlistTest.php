<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class WatchlistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_a_profile_links_to_their_watchlist_card_and_a_message(): void
    {
        Http::fake([
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => false]),
            'api.koma.example/api/v1/users/hikari/posts*' => Http::response(['data' => [], 'next' => null]),
        ]);

        Native::visit('/@hikari')->press('watchlist')->assertNavigatedTo('/@hikari/watchlist');
        Native::visit('/@hikari')->press('card')->assertNavigatedTo('/@hikari/card');
        Native::visit('/@hikari')->press('message')->assertNavigatedTo('/messages/new');
    }

    public function test_another_fans_watchlist_pages_and_narrows_by_status(): void
    {
        Http::fakeSequence('api.koma.example/api/v1/users/hikari/watchlist*')
            ->push(['data' => [$this->line('spirited-away', '千と千尋の神隠し', 'completed', 1, 9), $this->line('frieren', 'Frieren', 'watching', 3, null), ['series' => 'broken']], 'next' => 'c1'])
            ->push(['data' => [$this->line('frieren', 'Frieren', 'watching', 3, null), $this->line('mushishi', 'Mushishi', 'planned', 0, null)], 'next' => null]);

        Native::visit('/@hikari/watchlist')
            ->assertSee('千と千尋の神隠し')
            ->assertSee('★ 9')
            ->assertDontSee('Mushishi')
            ->call('more')
            ->assertSee('Mushishi')
            ->assertSet('next', null)
            ->call('show', 0)
            ->assertSet('status', 'watching')
            ->assertSee('Frieren')
            ->assertDontSee('千と千尋の神隠し');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'before=c1'));
    }

    public function test_an_empty_watchlist_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/users/hikari/watchlist*' => Http::response(['data' => [], 'next' => null])]);

        Native::visit('/@hikari/watchlist')->assertSee('Nothing here yet');
    }

    public function test_a_banned_fans_watchlist_and_card_are_not_found(): void
    {
        Http::fake([
            'api.koma.example/api/v1/users/gone/watchlist*' => Http::response(['message' => 'Not found.'], 404),
            'api.koma.example/api/v1/users/gone/card' => Http::response(['message' => 'Not found.'], 404),
        ]);

        Native::visit('/@gone/watchlist')->assertSee("There's no fan called @gone on Koma.");
        Native::visit('/@gone/card')->assertSee("There's no fan called @gone on Koma.");
    }

    public function test_another_fans_card_shows_their_code_without_the_scanner(): void
    {
        Http::fake(['api.koma.example/api/v1/users/hikari/card' => Http::response(['card' => [
            'profile' => ['name' => 'ひかり', 'handle' => 'hikari', 'avatar_url' => null, 'joined' => 'March 2025'],
            'number' => 'No. 000012',
            'url' => 'https://koma.example/@hikari',
            'watching' => 1, 'completed' => 2, 'stamps' => 0,
        ]])]);

        Native::visit('/@hikari/card')
            ->assertSee('ひかり')
            ->assertSee('No. 000012')
            ->assertDontSee('Scan a friend’s card')
            ->call('scan')
            ->assertSet('scanning', false);
    }

    public function test_offline_keeps_the_watchlist_with_a_retry(): void
    {
        Http::fakeSequence('api.koma.example/api/v1/users/hikari/watchlist*')
            ->pushFailedConnection()
            ->push(['data' => [$this->line('frieren', 'Frieren', 'watching', 3, null)], 'next' => null])
            ->pushFailedConnection();

        Native::visit('/@hikari/watchlist')
            ->assertSee('Try again')
            ->call('retry')
            ->assertSee('Frieren')
            ->call('refresh')
            ->assertSee('Frieren')
            ->assertNativeCalled('Dialog.Toast');
    }

    /** @return array<string, mixed> */
    private function line(string $slug, string $title, string $status, int $progress, ?int $score): array
    {
        return [
            'series' => ['id' => crc32($slug), 'slug' => $slug, 'title' => $title, 'format' => 'tv', 'year' => 2023, 'episodes_count' => 12, 'cover_url' => null, 'theme_colour' => '#d18275'],
            'status' => $status,
            'progress' => $progress,
            'score' => $score,
        ];
    }
}
