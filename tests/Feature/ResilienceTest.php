<?php

namespace Tests\Feature;

use App\Exceptions\Api\TooManyAttempts;
use App\NativeComponents\Home;
use App\Services\KomaApi;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

/** docs/rulebook.md §3 on the phone: slow or no network, rate limits, and an API that grew. */
class ResilienceTest extends TestCase
{
    public function test_a_refresh_without_a_connection_keeps_the_last_screen(): void
    {
        $online = true;
        Http::fake(['api.koma.example/*' => function (Request $request) use (&$online) {
            if (! $online) {
                return Http::failedConnection();
            }

            return str_contains($request->url(), '/comments')
                ? Http::response(['comments' => [], 'next' => null])
                : Http::response($this->apiPost());
        }]);

        $this->signIn();
        $screen = Native::visit('/p/7')->assertSee('That ending!');

        $online = false;
        $screen->call('refresh')
            ->assertSet('failure', null)
            ->assertSee('That ending!')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === "Can't reach Koma's server. Check your connection and try again.");
    }

    public function test_the_first_load_without_a_connection_offers_try_again(): void
    {
        Http::fake(['api.koma.example/*' => Http::failedConnection()]);

        $this->signIn();
        Native::visit('/p/7')->assertSee("Can't reach Koma")->assertSee('Try again');
    }

    public function test_home_keeps_its_shelves_when_a_refresh_is_offline(): void
    {
        $online = true;
        Http::fake(['api.koma.example/*' => function (Request $request) use (&$online) {
            if (! $online) {
                return Http::failedConnection();
            }

            return match (true) {
                str_ends_with($request->url(), '/meta') => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
                str_ends_with($request->url(), '/me') => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
                default => Http::response(['featured' => null, 'continuing' => [], 'popular' => [], 'airing' => [], 'top_rated' => [], 'oshi' => null, 'born_today' => []]),
            };
        }]);

        $this->signIn();
        $screen = Native::test(Home::class);
        $this->assertNotNull($screen->get('discover'));

        $online = false;
        $screen->call('refresh');
        $this->assertNotNull($screen->get('discover'));
        $screen->assertNativeCalled('Dialog.Toast');
    }

    public function test_home_keeps_its_shelves_when_only_they_fail_to_refresh(): void
    {
        $shelves = true;
        Http::fake(['api.koma.example/*' => function (Request $request) use (&$shelves) {
            return match (true) {
                str_ends_with($request->url(), '/meta') => Http::response(['app' => 'Koma']),
                str_ends_with($request->url(), '/me') => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
                $shelves => Http::response($this->shelves()),
                default => Http::failedConnection(),
            };
        }]);

        $this->signIn();
        $screen = Native::test(Home::class);

        $shelves = false;
        $screen->call('refresh')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === "Home didn't refresh. Pull down to try again.");
        $this->assertNotNull($screen->get('discover'));
        $this->assertNotNull($screen->get('me'));
    }

    public function test_home_never_keeps_one_fans_shelves_for_the_next(): void
    {
        $online = true;
        Http::fake(['api.koma.example/*' => function (Request $request) use (&$online) {
            if (! $online) {
                return Http::failedConnection();
            }

            return match (true) {
                str_ends_with($request->url(), '/meta') => Http::response(['app' => 'Koma']),
                str_ends_with($request->url(), '/me') => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
                default => Http::response($this->shelves()),
            };
        }]);

        $this->signIn();
        $screen = Native::test(Home::class);

        $online = false;
        $this->signIn('koma_rin', 'rin');
        $screen->call('refresh');
        $this->assertNull($screen->get('discover'));
        $this->assertNull($screen->get('me'));
    }

    public function test_home_waits_out_a_429_before_asking_the_server_again(): void
    {
        Http::fake(['api.koma.example/api/v1/meta' => Http::sequence()
            ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '30'])
            ->push(['app' => 'Koma'])]);

        Native::test(Home::class)->assertSee('Too many tries from this device');
        Http::assertSentCount(1);

        $this->travel(10)->seconds();
        Native::test(Home::class)->assertSee('Too many tries from this device');
        Http::assertSentCount(1);

        $this->travel(21)->seconds();
        Native::test(Home::class)->assertDontSee('Too many tries from this device');
        Http::assertSentCount(2);
    }

    public function test_after_a_429_nothing_is_sent_until_retry_after_has_passed(): void
    {
        Http::fake([
            'api.koma.example/api/v1/users/hikari/follow' => Http::sequence()
                ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '42'])
                ->push(['following' => true]),
            ...$this->noPosts(),
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => false]),
        ]);

        $this->signIn();
        $screen = Native::visit('/@hikari')
            ->tap('Follow')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Too many tries. Wait 42 seconds and try again.');

        $this->travel(30)->seconds();
        $screen->tap('Follow')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Too many tries. Wait 12 seconds and try again.');
        Http::assertSentCount(3);

        $this->travel(13)->seconds();
        $screen->tap('Follow')->assertSet('following', true);
        Http::assertSentCount(4);
    }

    public function test_a_429_on_a_write_holds_back_only_that_write_for_as_long_as_it_says(): void
    {
        Http::fake([
            'api.koma.example/api/v1/users/hikari/follow' => Http::sequence()
                ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '18000'])
                ->push(['following' => true]),
            'api.koma.example/api/v1/places/3/stamps' => Http::response(['stamped' => true, 'stamps_count' => 1]),
            'api.koma.example/api/v1/me/card' => Http::response(['card' => ['number' => 'K-0001']]),
        ]);

        $this->signIn();
        $koma = app(KomaApi::class);

        // The daily follow limit: five hours, not capped at one.
        $this->assertSame('Too many tries. Wait 5 hours and try again.', $this->refused(fn () => $koma->follow('hikari')));

        // Reads and other writes carry on; following waits out its own Retry-After.
        $this->travel(2)->hours();
        $this->assertSame(['number' => 'K-0001'], $koma->card());
        $this->assertTrue($koma->stamp(3)['stamped']);
        $this->assertSame('Too many tries. Wait 3 hours and try again.', $this->refused(fn () => $koma->follow('hikari')));
        Http::assertSentCount(3);

        $this->travel(3 * 3600 + 1)->seconds();
        $this->assertTrue($koma->follow('hikari'));
        Http::assertSentCount(4);
    }

    public function test_a_429_on_a_read_holds_back_every_call_made_with_the_token(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/card' => Http::response(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '30']),
            'api.koma.example/api/v1/users/hikari/follow' => Http::response(['following' => true]),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
            'api.koma.example/api/v1/tokens' => Http::response(['token' => 'koma_fresh', 'user' => $this->apiMe()]),
        ]);

        $this->signIn();
        $koma = app(KomaApi::class);

        // The API's backstop counts every call with a token, so a refused read means all of them.
        $this->assertSame('Too many tries. Wait 30 seconds and try again.', $this->refused(fn () => $koma->card()));
        $this->assertSame('Too many tries. Wait 30 seconds and try again.', $this->refused(fn () => $koma->follow('hikari')));
        Http::assertSentCount(1);

        // Signing in has its own bucket, and signing out is never held back.
        $this->assertSame('koma_fresh', $koma->signIn('mika@koma.example', 'secret-password', 'Koma mobile')['token']);
        $koma->signOut();
        Http::assertSentCount(3);

        $this->travel(31)->seconds();
        $this->assertTrue($koma->follow('hikari'));
    }

    public function test_fields_a_newer_api_adds_are_ignored(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments*' => Http::response(['comments' => [], 'next' => null, 'reactions' => ['❤' => 3]]),
            'api.koma.example/api/v1/posts/7*' => Http::response([...$this->apiPost(), 'reactions' => ['❤' => 3], 'poll' => ['question' => '?']]),
        ]);

        $this->signIn();
        Native::visit('/p/7')->assertSee('That ending!')->assertSet('failure', null);
    }

    public function test_an_artwork_that_isnt_there_leaves_the_drawn_card(): void
    {
        Http::fake(['api.koma.example/api/v1/characters/mio-arata' => Http::response([
            'character' => ['slug' => 'mio-arata', 'name' => 'Mio Arata', 'name_native' => '新田澪', 'kind' => 'Human', 'image_url' => 'https://api.koma.example/storage/gone.jpg', 'voices' => []],
            'appearances' => [],
            'costars' => [],
            'bonds' => ['birthday' => null, 'oshi_count' => 0, 'is_oshi' => false, 'oshi_since' => null, 'wishes' => null],
        ])]);

        // The name is drawn under the picture, so a 404 on the picture still shows who it is.
        $this->signIn();
        Native::visit('/characters/mio-arata')->assertSee('新田澪');
    }

    /** @return array<string, mixed> */
    private function shelves(): array
    {
        return ['featured' => null, 'continuing' => [], 'popular' => [], 'airing' => [], 'top_rated' => [], 'oshi' => null, 'born_today' => []];
    }

    /** @return array<string, mixed> */
    private function apiPost(): array
    {
        return [
            'id' => 7,
            'author' => ['name' => 'Hikari Sato', 'handle' => 'hikari', 'avatar_url' => null, 'verified' => false],
            'body' => 'That ending!',
            'pictures' => [],
            'pictures_count' => 0,
            'series' => null,
            'episode' => null,
            'spoiler' => false,
            'covered' => false,
            'posted_at' => '2026-12-03T10:00:00Z',
            'is_own' => false,
            'removed' => null,
            'comments_count' => 0,
        ];
    }

    /** The message a call held back by a 429 gives. */
    private function refused(Closure $call): string
    {
        try {
            $call();
        } catch (TooManyAttempts $e) {
            return $e->getMessage();
        }

        $this->fail('The call was not held back.');
    }
}
