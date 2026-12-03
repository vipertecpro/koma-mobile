<?php

namespace App\Services;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\TooManyAttempts;
use App\Exceptions\Api\Unauthenticated;
use App\Exceptions\Api\Unreachable;
use App\Exceptions\Api\Unverified;
use App\Services\Api\AccountCalls;
use App\Services\Api\MessageCalls;
use App\Services\Api\SettingsCalls;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Koma's Rust API, called from PHP. On a phone this PHP runs on the device, so the request
 * goes from the app straight to the API: no browser in between, so no CORS.
 *
 * Every call except status() throws a subclass of ApiFailed when the API can't do what was
 * asked: Unauthenticated (401), Unverified (403 from sign-in), NotFound (404), InvalidInput (422),
 * TooManyAttempts (429) or Unreachable. Each one knows how to render itself, so controllers only
 * catch what they handle.
 */
class KomaApi
{
    use AccountCalls;
    use MessageCalls;
    use SettingsCalls;

    private const MENU_KEY = 'koma.browse-menu';

    /** Where each rate-limit bucket's wait ends after a 429, as Unix times keyed by bucket. */
    private const WAITS_KEY = 'koma.api.waits';

    /**
     * The bucket reads count against: the API's `api` backstop, which sits behind every call made
     * with a token. A 429 on a read means the backstop is spent, so every call with a token waits.
     * A 429 on a write holds back only that write's own bucket (named as in the API's
     * `src/routes/throttles.rs`), so a fan at their daily follow limit can still read Home.
     */
    private const BACKSTOP = 'api';

    /** Signing in has its own bucket, per address, outside the backstop. */
    private const SIGN_IN = 'api-tokens';

    /** The longest wait kept from a Retry-After: the API's longest window is a day. */
    private const MAX_WAIT = 86_400;

    /** Seconds a post with pictures may take to upload. */
    private const UPLOAD_TIMEOUT = 120;

    /** A handle as the server allows it (3 to 30 of a-z, 0-9, "_" and "."), so never "." or "..". */
    public const HANDLE = '[A-Za-z0-9_.]{3,30}';

    public function __construct(private readonly TokenStore $tokens) {}

    /**
     * Asks the API who it is. Answers what the home screen's status panel shows: the API's
     * versions when it replied as expected, or the reason it couldn't be used.
     *
     * @return array{online: true, url: string, app: string, api: string, version: string, laravelRust: string}|array{online: false, url: string, reason: 'ca_missing'|'unreachable'|'http_error'|'bad_payload', status: int|null}
     */
    public function status(): array
    {
        $url = $this->baseUrl();

        // After a 429 on a read the app doesn't call at all until Retry-After has passed, this
        // check included.
        if ($this->waitLeft(self::BACKSTOP) > 0) {
            return $this->offline($url, 'busy', 429);
        }

        try {
            $response = $this->request()->get('/api/v1/meta');
        } catch (Unreachable $e) {
            return $this->offline($url, $e->reason);
        } catch (ConnectionException $e) {
            $this->unreachable($e);

            return $this->offline($url, 'unreachable');
        }

        if ($response->status() === 429) {
            $this->tooMany($response, self::BACKSTOP);

            return $this->offline($url, 'busy', 429);
        }

        if ($response->failed()) {
            return $this->offline($url, 'http_error', $response->status());
        }

        $meta = $response->json();

        // Koma's API names itself in "app". The version fields are only shown when they're there,
        // so a newer API that renames one doesn't show every fan as offline.
        if (! is_array($meta) || ! is_string($meta['app'] ?? null)) {
            return $this->offline($url, 'bad_payload', $response->status());
        }

        $text = fn (string $key) => is_string($meta[$key] ?? null) ? $meta[$key] : '';

        return [
            'online' => true,
            'url' => $url,
            'app' => $text('app'),
            'api' => $text('api'),
            'version' => $text('version'),
            'laravelRust' => $text('laravel_rust'),
        ];
    }

    /**
     * Trades an email and password (and the authenticator code, for accounts with two-step
     * sign-in) for a token. A missing or wrong code is an InvalidInput with a "code" error; an
     * account whose email isn't verified yet is an Unverified, with no token.
     *
     * "step" is the account's setup step: anything but "done" means the token has the `setup`
     * scope, which opens only the welcome steps, and every other call answers 401.
     *
     * @return array{token: string, user: array<string, mixed>, step: string}
     */
    public function signIn(string $email, #[\SensitiveParameter] string $password, string $deviceName, #[\SensitiveParameter] ?string $code = null): array
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/tokens', array_filter([
            'email' => $email,
            'password' => $password,
            'device_name' => $deviceName,
            'code' => $code,
        ], fn ($value) => $value !== null)), self::SIGN_IN);

        if (! is_string($body['token'] ?? null) || ! is_array($body['user'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        // An API from before setup tokens issued only full ones, and sent no "setup".
        $step = is_array($body['setup'] ?? null) ? ($body['setup']['step'] ?? null) : 'done';

        return [
            'token' => $body['token'],
            'user' => $this->person($body['user']),
            'step' => is_string($step) ? $step : 'unknown',
        ];
    }

    /**
     * Revokes the stored token on the server, or $token when given. A token that's already gone
     * counts as done.
     */
    public function signOut(#[\SensitiveParameter] ?string $token = null): void
    {
        try {
            // Revoking is never held back by a 429 wait: a fan signing out must not leave a
            // working token on the server.
            $this->send(fn () => $this->authorized($token)->delete('/api/v1/tokens/current'), bucket: null);
        } catch (Unauthenticated) {
            //
        }
    }

    /**
     * @return array{me: array<string, mixed>, profile: array<string, mixed>}
     */
    public function me(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/me'));

        return [
            'me' => $this->person($this->expectArray($body, 'me')),
            'profile' => $this->person($this->expectArray($body, 'profile')),
        ];
    }

    /**
     * @return array{profile: array<string, mixed>, following: bool}
     */
    public function profile(string $handle): array
    {
        $body = $this->json(fn () => $this->authorized()->get($this->userPath($handle)));

        return [
            'profile' => $this->person($this->expectArray($body, 'profile')),
            'following' => (bool) ($body['following'] ?? false),
        ];
    }

    /** @return bool Whether the signed-in fan now follows them. */
    public function follow(string $handle): bool
    {
        return (bool) ($this->json(fn () => $this->authorized()->post($this->userPath($handle, 'follow')), 'follows')['following'] ?? false);
    }

    /** @return bool Whether the signed-in fan still follows them. */
    public function unfollow(string $handle): bool
    {
        return (bool) ($this->json(fn () => $this->authorized()->delete($this->userPath($handle, 'follow')), 'follows')['following'] ?? false);
    }

    /**
     * One page of the people following $handle, newest first.
     *
     * @return array{data: list<array<string, mixed>>, next: string|null}
     */
    public function followers(string $handle, ?string $before = null): array
    {
        return $this->connections($handle, 'followers', $before);
    }

    /**
     * One page of the people $handle follows, newest first.
     *
     * @return array{data: list<array<string, mixed>>, next: string|null}
     */
    public function following(string $handle, ?string $before = null): array
    {
        return $this->connections($handle, 'following', $before);
    }

    /** The query keys Browse understands; anything else a screen passes is left out. */
    public const BROWSE_KEYS = ['sort', 'genre', 'format', 'status', 'origin', 'letter', 'q'];

    /**
     * One page of 24 series from one of Browse's lists (popular, newest, added, A to Z), narrowed
     * by type, origin, genre, status, letter or title. The API ignores values its menu doesn't
     * offer and answers with the filters it applied. `letters` (how many series start with each
     * letter) comes only with A to Z.
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, page: int, has_more: bool, filters: array<string, mixed>, letters: list<array<string, mixed>>|null}
     */
    public function browseSeries(array $filters = [], int $page = 1): array
    {
        $query = array_filter(
            array_intersect_key($filters, array_flip(self::BROWSE_KEYS)),
            fn (mixed $value) => is_string($value) && $value !== '',
        );
        // What an API from before Browse, which doesn't echo its filters, was asked for.
        $asked = [...array_fill_keys(self::BROWSE_KEYS, null), 'sort' => 'popular', ...$query];
        if ($page > 1) {
            $query['page'] = $page;
        }

        $body = $this->json(fn () => $this->authorized()->get('/api/v1/series', $query));

        return [
            'data' => $this->records($body, 'data'),
            'page' => (int) ($body['page'] ?? $page),
            'has_more' => (bool) ($body['has_more'] ?? false),
            'filters' => is_array($body['filters'] ?? null) ? $body['filters'] : $asked,
            'letters' => is_array($body['letters'] ?? null) ? $this->records($body, 'letters') : null,
        ];
    }

    /**
     * Browse's menu (lists, types, origins, statuses and genres), as the API's meta describes it,
     * so the app never keeps a second copy to fall out of step. Read once per session. An API from
     * before Browse has none: the screen then offers the plain list, and asks again next time.
     *
     * @return array{lists: list<array{label: string, query: array<string, string>}>, formats: list<array{value: string, label: string}>, origins: list<array{value: string, label: string, hint: string|null}>, statuses: list<array{value: string, label: string}>, genres: list<string>}
     */
    public function browseMenu(): array
    {
        $cached = session(self::MENU_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $menu = $this->json(fn () => $this->request()->get('/api/v1/meta'))['browse'] ?? null;
        if (! is_array($menu)) {
            return ['lists' => [['label' => 'Popular', 'query' => []]], 'formats' => [], 'origins' => [], 'statuses' => [], 'genres' => []];
        }
        $options = fn (string $key) => array_values(array_map(
            fn (array $option) => [
                'value' => (string) ($option['value'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
                'hint' => is_string($option['hint'] ?? null) ? $option['hint'] : null,
            ],
            $this->records($menu, $key),
        ));
        $menu = [
            'lists' => array_values(array_map(
                fn (array $list) => [
                    'label' => (string) ($list['label'] ?? ''),
                    'query' => array_filter(is_array($list['query'] ?? null) ? $list['query'] : [], 'is_string'),
                ],
                $this->records($menu, 'lists'),
            )),
            'formats' => $options('formats'),
            'origins' => $options('origins'),
            'statuses' => $options('statuses'),
            'genres' => array_values(array_filter($this->expectArray($menu, 'genres'), 'is_string')),
        ];
        session()->put(self::MENU_KEY, $menu);

        return $menu;
    }

    /**
     * A series with its cast, its episodes, the fan's watchlist entry, and the episode numbers
     * whose discussion stays under the spoiler shield for them. The synopsis comes from Wikipedia
     * when synopsis_url is set, so the screen credits it.
     *
     * The real places the story is set in come too, with whether the fan has stamped each one.
     *
     * @return array{series: array<string, mixed>, synopsis: string|null, synopsis_url: string|null, tags: list<string>, cast: list<array<string, mixed>>, episodes: list<array<string, mixed>>, entry: array<string, mixed>|null, covered: list<int>, places: list<array<string, mixed>>}
     */
    public function series(string $slug): array
    {
        $body = $this->json(fn () => $this->authorized()->get($this->seriesPath($slug)));

        return [
            'series' => $this->expectArray($body, 'series'),
            'synopsis' => $this->stringOrNull($body, 'synopsis'),
            'synopsis_url' => $this->stringOrNull($body, 'synopsis_url'),
            'tags' => array_values(array_filter($this->expectArray($body, 'tags'), 'is_string')),
            'cast' => $this->records($body, 'cast'),
            'episodes' => $this->records($body, 'episodes'),
            'entry' => is_array($body['entry'] ?? null) ? $body['entry'] : null,
            'covered' => array_values(array_map('intval', array_filter($this->expectArray($body, 'covered'), 'is_numeric'))),
            'places' => $this->records($body, 'places'),
        ];
    }

    /**
     * A character, the series they appear in (best known first), and the rest of the cast of
     * that first series. The biography comes from Wikipedia when biography_url is set. Bonds are
     * what ties fans to them: their birthday, how many hold them as their 推し, and whether this fan does.
     *
     * @return array{character: array<string, mixed>, appearances: list<array<string, mixed>>, costars: list<array<string, mixed>>, bonds: array<string, mixed>}
     */
    public function character(string $slug): array
    {
        $body = $this->json(fn () => $this->authorized()->get($this->characterPath($slug)));

        return [
            'character' => $this->expectArray($body, 'character'),
            'appearances' => $this->records($body, 'appearances'),
            'costars' => $this->records($body, 'costars'),
            'bonds' => $this->expectArray($body, 'bonds'),
        ];
    }

    /**
     * Makes the character the fan's 推し (one at a time: the last one is let go).
     *
     * @return array{character: array<string, mixed>, bonds: array<string, mixed>}
     */
    public function chooseOshi(string $slug): array
    {
        return $this->bonds(fn () => $this->authorized()->put($this->characterPath($slug, 'oshi')), 'oshi');
    }

    /** @return array{character: array<string, mixed>, bonds: array<string, mixed>} */
    public function releaseOshi(string $slug): array
    {
        return $this->bonds(fn () => $this->authorized()->delete($this->characterPath($slug, 'oshi')), 'oshi');
    }

    /**
     * Wishes the character a happy birthday. Only on the day, in Japan; any other day is an
     * InvalidInput with a "character" error.
     *
     * @return array{character: array<string, mixed>, bonds: array<string, mixed>}
     */
    public function wish(string $slug): array
    {
        return $this->bonds(fn () => $this->authorized()->post($this->characterPath($slug, 'wishes')), 'wishes');
    }

    /**
     * Stamps a real place in the fan's pilgrimage book. Only the place goes to the server: the
     * phone decides whether the fan is there.
     *
     * @return array{stamped: bool, stamps_count: int}
     */
    public function stamp(int $place): array
    {
        $body = $this->json(fn () => $this->authorized()->post("/api/v1/places/{$place}/stamps"), 'stamps');

        return ['stamped' => (bool) ($body['stamped'] ?? false), 'stamps_count' => (int) ($body['stamps_count'] ?? 0)];
    }

    /**
     * Takes a stamp back out of the fan's book.
     *
     * @return array{stamped: bool, stamps_count: int}
     */
    public function unstamp(int $place): array
    {
        $body = $this->json(fn () => $this->authorized()->delete("/api/v1/places/{$place}/stamps"), 'stamps');

        return ['stamped' => (bool) ($body['stamped'] ?? false), 'stamps_count' => (int) ($body['stamps_count'] ?? 0)];
    }

    /**
     * The fan's own card: their 推し, their numbers, and a QR code (SVG) of their profile URL.
     *
     * @return array<string, mixed>
     */
    public function card(): array
    {
        return $this->expectArray($this->json(fn () => $this->authorized()->get('/api/v1/me/card')), 'card');
    }

    /**
     * The next episode of each airing series the fan watches or plans to, soonest first, with
     * when it's expected (Unix seconds). For the episode-day reminders.
     *
     * @return list<array{series: array{slug: string, title: string}, number: int, expected_at: int}>
     */
    public function upcoming(): array
    {
        $upcoming = [];

        foreach ($this->records($this->json(fn () => $this->authorized()->get('/api/v1/me/upcoming')), 'upcoming') as $item) {
            $series = is_array($item['series'] ?? null) ? $item['series'] : [];

            if (! is_string($series['slug'] ?? null) || ! is_numeric($item['number'] ?? null) || ! is_numeric($item['expected_at'] ?? null)) {
                continue;
            }

            $upcoming[] = [
                'series' => ['slug' => $series['slug'], 'title' => (string) ($series['title'] ?? $series['slug'])],
                'number' => (int) $item['number'],
                'expected_at' => (int) $item['expected_at'],
            ];
        }

        return $upcoming;
    }

    /**
     * What the home screen shows, in one request: today's featured series, where the fan left
     * off, the rails everyone sees, their 推し, and the characters whose birthday it is in Japan.
     *
     * @return array{featured: array{series: array<string, mixed>, synopsis: string|null, synopsis_url: string|null}|null, continuing: list<array{series: array<string, mixed>, progress: int}>, popular: list<array<string, mixed>>, airing: list<array<string, mixed>>, top_rated: list<array<string, mixed>>, oshi: array<string, mixed>|null, born_today: list<array<string, mixed>>}
     */
    public function discover(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/discover'));
        $featured = is_array($body['featured'] ?? null) ? $body['featured'] : null;

        return [
            'featured' => $featured === null ? null : [
                'series' => $this->expectArray($featured, 'series'),
                'synopsis' => $this->stringOrNull($featured, 'synopsis'),
                'synopsis_url' => $this->stringOrNull($featured, 'synopsis_url'),
            ],
            'continuing' => array_map(fn (array $item) => [
                'series' => $this->expectArray($item, 'series'),
                'progress' => (int) ($item['progress'] ?? 0),
            ], $this->records($body, 'continuing')),
            'popular' => $this->records($body, 'popular'),
            'airing' => $this->records($body, 'airing'),
            'top_rated' => $this->records($body, 'top_rated'),
            'oshi' => is_array($body['oshi'] ?? null) ? $body['oshi'] : null,
            'born_today' => $this->records($body, 'born_today'),
        ];
    }

    /**
     * Adds the series to the fan's watchlist or changes their entry. An unknown status is an
     * InvalidInput with a "status" error.
     *
     * @return array<string, mixed> The saved entry.
     */
    public function saveWatchlistEntry(string $slug, string $status, int $progress, ?int $score): array
    {
        $body = $this->json(fn () => $this->authorized()->put($this->seriesPath($slug, 'watchlist'), [
            'status' => $status,
            'progress' => $progress,
            'score' => $score,
        ]), 'watchlist');

        return $this->expectArray($body, 'entry');
    }

    /**
     * Records that the fan has seen episode $number. Progress never moves back; a number past
     * the last episode is a NotFound.
     *
     * @return array<string, mixed> The saved entry.
     */
    public function markWatched(string $slug, int $number): array
    {
        $body = $this->json(fn () => $this->authorized()->post($this->seriesPath($slug, "episodes/{$number}/watched")), 'watched');

        return $this->expectArray($body, 'entry');
    }

    /**
     * One page of $handle's posts, newest first. Spoilers the fan hasn't reached arrive covered:
     * without their text or pictures.
     *
     * @return array{posts: list<array<string, mixed>>, next: int|null}
     */
    public function userPosts(string $handle, ?int $before = null): array
    {
        return $this->feed(fn () => $this->authorized()->get(
            $this->userPath($handle, 'posts'),
            array_filter(['before' => $before]),
        ));
    }

    /**
     * One page of the posts about an episode, newest first, covered the same way.
     *
     * @return array{posts: list<array<string, mixed>>, next: int|null}
     */
    public function episodePosts(string $slug, int $number, ?int $before = null): array
    {
        return $this->feed(fn () => $this->authorized()->get(
            $this->seriesPath($slug, "episodes/{$number}/posts"),
            array_filter(['before' => $before]),
        ));
    }

    /**
     * One post. $reveal uncovers a spoiler the fan chose to read anyway.
     *
     * @return array<string, mixed>
     */
    public function post(int $id, bool $reveal = false): array
    {
        return $this->postRecord($this->json(fn () => $this->authorized()->get("/api/v1/posts/{$id}", array_filter(['show' => $reveal ? '1' : null]))));
    }

    /**
     * Publishes a post. Pictures go up as they are; the server re-encodes them, which strips
     * their location. A rejected field (an unreadable picture, an episode that doesn't exist)
     * is an InvalidInput naming it.
     *
     * @param  list<string>  $photos  Paths of pictures on the phone, already checked by the composer.
     * @param  list<string>  $alts
     * @return array<string, mixed> The new post.
     */
    public function publish(string $body, array $photos, array $alts, ?string $series, ?int $episode, bool $spoiler): array
    {
        $parts = [['name' => 'body', 'contents' => $body]];

        foreach ($photos as $index => $photo) {
            $parts[] = ['name' => 'photos[]', 'contents' => fopen($photo, 'r'), 'filename' => 'picture-'.($index + 1).'.'.(pathinfo($photo, PATHINFO_EXTENSION) ?: 'jpg')];
            $parts[] = ['name' => 'alts[]', 'contents' => $alts[$index] ?? ''];
        }
        if ($series !== null) {
            $parts[] = ['name' => 'series', 'contents' => $series];
        }
        if ($series !== null && $episode !== null) {
            $parts[] = ['name' => 'episode', 'contents' => (string) $episode];
        }
        if ($spoiler) {
            $parts[] = ['name' => 'spoiler', 'contents' => '1'];
        }

        // Up to four pictures over mobile data: connect quickly, then give the upload time.
        return $this->postRecord($this->json(fn () => $this->authorized()
            ->connectTimeout(config('koma.api.timeout'))
            ->timeout(self::UPLOAD_TIMEOUT)
            ->asMultipart()
            ->post('/api/v1/posts', $parts), 'posts'));
    }

    public function deletePost(int $id): void
    {
        $this->send(fn () => $this->authorized()->delete("/api/v1/posts/{$id}"), 'deletions');
    }

    /**
     * A page of a post's comments, newest first, each with its first replies. Empty while the
     * post itself is covered for this fan: what people answer to a spoiler gives it away too.
     *
     * @return array{comments: list<array<string, mixed>>, next: int|null}
     */
    public function comments(int $post, ?int $before = null, bool $reveal = false): array
    {
        $body = $this->json(fn () => $this->authorized()->get(
            "/api/v1/posts/{$post}/comments",
            array_filter(['before' => $before, 'show' => $reveal ? '1' : null]),
        ));

        return [
            'comments' => array_map(fn (array $comment) => $this->commentRecord($comment), $this->records($body, 'comments')),
            'next' => is_int($body['next'] ?? null) ? $body['next'] : null,
        ];
    }

    /**
     * The next replies in a thread, oldest first, after the reply $after.
     *
     * @return array{thread: int, replies: list<array<string, mixed>>, next: int|null}
     */
    public function replies(int $thread, ?int $after = null, bool $reveal = false): array
    {
        $body = $this->json(fn () => $this->authorized()->get(
            "/api/v1/comments/{$thread}/replies",
            array_filter(['after' => $after, 'show' => $reveal ? '1' : null]),
        ));

        return [
            'thread' => is_int($body['thread'] ?? null) ? $body['thread'] : $thread,
            'replies' => array_map(fn (array $reply) => $this->commentRecord($reply), $this->records($body, 'replies')),
            'next' => is_int($body['next'] ?? null) ? $body['next'] : null,
        ];
    }

    /**
     * Comments on a post. A refused body comes back as an InvalidInput naming the field.
     *
     * @return array<string, mixed> The new comment.
     */
    public function comment(int $post, string $body, bool $spoiler): array
    {
        return $this->commentRecord($this->json(fn () => $this->authorized()->post(
            "/api/v1/posts/{$post}/comments",
            ['body' => $body, 'spoiler' => $spoiler],
        ), 'comments'));
    }

    /**
     * Replies to a comment. Replying to a reply joins the same thread.
     *
     * @return array<string, mixed> The new reply.
     */
    public function reply(int $comment, string $body, bool $spoiler): array
    {
        return $this->commentRecord($this->json(fn () => $this->authorized()->post(
            "/api/v1/comments/{$comment}/replies",
            ['body' => $body, 'spoiler' => $spoiler],
        ), 'comments'));
    }

    /** Deletes the fan's own comment, or one under their post, with its replies. */
    public function deleteComment(int $id): void
    {
        $this->send(fn () => $this->authorized()->delete("/api/v1/comments/{$id}"), 'deletions');
    }

    /**
     * @param  Closure(): Response  $call
     * @return array{posts: list<array<string, mixed>>, next: int|null}
     */
    private function feed(Closure $call): array
    {
        $body = $this->json($call);

        return [
            'posts' => array_map(fn (array $post) => $this->postRecord($post), $this->records($body, 'posts')),
            'next' => is_int($body['next'] ?? null) ? $body['next'] : null,
        ];
    }

    /**
     * A post with its author's avatar and its pictures on the API's host, like person() does.
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    private function postRecord(array $post): array
    {
        if (! is_int($post['id'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        $post['author'] = $this->person(is_array($post['author'] ?? null) ? $post['author'] : []);
        $post['pictures'] = array_values(array_map(function ($picture) {
            $picture = is_array($picture) ? $picture : [];
            if (is_string($picture['url'] ?? null) && str_starts_with($picture['url'], '/')) {
                $picture['url'] = $this->baseUrl().$picture['url'];
            }

            return $picture;
        }, is_array($post['pictures'] ?? null) ? $post['pictures'] : []));

        return $post;
    }

    /**
     * A comment with its author's avatar on the API's host, and its reply previews the same way.
     *
     * @param  array<string, mixed>  $comment
     * @return array<string, mixed>
     */
    private function commentRecord(array $comment): array
    {
        if (! is_int($comment['id'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        $comment['author'] = $this->person(is_array($comment['author'] ?? null) ? $comment['author'] : []);
        $replies = is_array($comment['replies'] ?? null) ? array_filter($comment['replies'], 'is_array') : [];
        $comment['replies'] = array_values(array_map(fn (array $reply) => $this->commentRecord($reply), $replies));

        return $comment;
    }

    /**
     * @param  'followers'|'following'  $direction
     * @return array{data: list<array<string, mixed>>, next: string|null}
     */
    private function connections(string $handle, string $direction, ?string $before): array
    {
        $body = $this->json(fn () => $this->authorized()->get(
            $this->userPath($handle, $direction),
            array_filter(['before' => $before]),
        ));

        return [
            'data' => array_values(array_map(
                fn ($person) => $this->person(is_array($person) ? $person : []),
                $this->expectArray($body, 'data'),
            )),
            'next' => is_string($body['next'] ?? null) ? $body['next'] : null,
        ];
    }

    private function request(): PendingRequest
    {
        $ca = config('koma.api.ca');

        // Guzzle throws on a CA path that isn't there. On a device that's the usual case
        // when the Mac's Herd CA path was left in .env, so say that instead of crashing.
        if (is_string($ca) && ! is_file($ca)) {
            throw new Unreachable('ca_missing');
        }

        return Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout(config('koma.api.timeout'))
            ->withOptions(['verify' => $ca]);
    }

    private function authorized(#[\SensitiveParameter] ?string $token = null): PendingRequest
    {
        $token ??= $this->tokens->get();

        if ($token === null) {
            throw new Unauthenticated;
        }

        return $this->request()->withToken($token);
    }

    /**
     * @param  Closure(): Response  $call
     * @param  string|null  $bucket  The API's rate-limit bucket the call counts against (reads share
     *                               the backstop), or null for a call no wait may hold back.
     */
    private function send(Closure $call, ?string $bucket = self::BACKSTOP): Response
    {
        // After a 429, nothing goes to that bucket until its Retry-After has passed.
        $wait = $bucket === null ? 0 : $this->waitLeft($bucket);
        if ($wait > 0) {
            throw new TooManyAttempts($wait);
        }

        try {
            $response = $call();
        } catch (ConnectionException $e) {
            $this->unreachable($e);

            throw new Unreachable;
        }

        if ($response->successful()) {
            return $response;
        }

        throw match ($response->status()) {
            401 => new Unauthenticated,
            403 => $this->forbidden($response),
            404 => new NotFound,
            // The account's state changed under the request, or the same change is already running
            // (a double tap). Nothing was done twice.
            409 => new ApiFailed('http_error', 409, "That's already been done, or is still going. Refresh and try again."),
            422 => new InvalidInput(
                (string) ($response->json('message') ?? 'The API rejected the request.'),
                $this->fieldErrors($response->json('errors')),
            ),
            // A call no wait holds back (signing out) sits behind the backstop.
            429 => $this->tooMany($response, $bucket ?? self::BACKSTOP),
            default => new ApiFailed('http_error', $response->status()),
        };
    }

    /** Sign-in's 403 names the account's setup state; any other 403 is unexpected. */
    private function forbidden(Response $response): ApiFailed
    {
        $setup = $response->json('setup');
        $message = $response->json('message');

        if (! is_array($setup)) {
            return new ApiFailed('http_error', 403);
        }

        return new Unverified(is_string($message) && $message !== '' ? $message : 'Verify your email first.', $setup);
    }

    /**
     * Seconds left before $bucket may be called again after a 429, or 0. Every bucket behind the
     * token guard also waits for the backstop.
     */
    private function waitLeft(string $bucket): int
    {
        $until = (int) ($this->waits()[$bucket] ?? 0);
        $left = max(0, $until - now()->getTimestamp());

        // Signing in and the guest buckets (joining, codes and resets before there is a token)
        // sit outside the token guard, so the backstop never holds them back.
        if ($bucket !== self::BACKSTOP && $bucket !== self::SIGN_IN && ! in_array($bucket, self::GUEST_BUCKETS, true)) {
            $left = max($left, $this->waitLeft(self::BACKSTOP));
        }

        return $left;
    }

    /**
     * Remembers the rate limiter's wait for $bucket: Retry-After as given (60 seconds when it gives
     * none, at most a day), since a daily limit really does last hours.
     */
    private function tooMany(Response $response, string $bucket): TooManyAttempts
    {
        $after = $response->header('Retry-After');
        $seconds = is_numeric($after) ? min(max((int) $after, 1), self::MAX_WAIT) : null;
        $now = now()->getTimestamp();

        $waits = array_filter($this->waits(), fn ($until) => (int) $until > $now);
        $waits[$bucket] = $now + ($seconds ?? 60);
        session()->put(self::WAITS_KEY, $waits);

        return new TooManyAttempts($seconds);
    }

    /** @return array<string, int> */
    private function waits(): array
    {
        $waits = session(self::WAITS_KEY, []);

        return is_array($waits) ? $waits : [];
    }

    /**
     * @param  Closure(): Response  $call
     * @return array<string, mixed>
     */
    private function json(Closure $call, string $bucket = self::BACKSTOP): array
    {
        $response = $this->send($call, $bucket);
        $body = $response->json();

        if (! is_array($body)) {
            throw new ApiFailed('bad_payload', $response->status());
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     */
    private function expectArray(array $body, string $key): array
    {
        if (! is_array($body[$key] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        return $body[$key];
    }

    /**
     * The objects in a list, such as the series cards in a rail. Anything else in it is dropped.
     *
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function records(array $body, string $key): array
    {
        return array_values(array_filter($this->expectArray($body, $key), 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function stringOrNull(array $body, string $key): ?string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : null;
    }

    /**
     * The API sends image paths such as "/storage/avatars/1-ab.jpg". Make them absolute, so the
     * image element loads them from the API's host.
     *
     * @param  array<mixed>  $person
     * @return array<string, mixed>
     */
    private function person(array $person): array
    {
        foreach (['avatar_url', 'cover_url'] as $key) {
            if (is_string($person[$key] ?? null) && str_starts_with($person[$key], '/')) {
                $person[$key] = $this->baseUrl().$person[$key];
            }
        }

        return $person;
    }

    /**
     * @return array<string, list<string>>
     */
    private function fieldErrors(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }

        $fields = [];

        foreach ($errors as $field => $messages) {
            $fields[(string) $field] = array_values(array_filter((array) $messages, 'is_string'));
        }

        return $fields;
    }

    private function userPath(string $handle, ?string $sub = null): string
    {
        if (preg_match('/^'.self::HANDLE.'$/', $handle) !== 1) {
            throw new NotFound;
        }

        return '/api/v1/users/'.rawurlencode($handle).($sub ? "/{$sub}" : '');
    }

    private function seriesPath(string $slug, ?string $sub = null): string
    {
        return '/api/v1/series/'.rawurlencode($slug).($sub ? "/{$sub}" : '');
    }

    private function characterPath(string $slug, ?string $sub = null): string
    {
        return '/api/v1/characters/'.rawurlencode($slug).($sub ? "/{$sub}" : '');
    }

    /**
     * @param  Closure(): Response  $call
     * @return array{character: array<string, mixed>, bonds: array<string, mixed>}
     */
    private function bonds(Closure $call, string $bucket): array
    {
        $body = $this->json($call, $bucket);

        return ['character' => $this->expectArray($body, 'character'), 'bonds' => $this->expectArray($body, 'bonds')];
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('koma.api.url'), '/');
    }

    /** What the HTTP client said (DNS, TLS, timeout), for the app's log. Never the token. */
    private function unreachable(ConnectionException $e): void
    {
        Log::warning('Koma API unreachable', ['error' => $e->getMessage()]);
    }

    /**
     * @return array{online: false, url: string, reason: string, status: int|null}
     */
    private function offline(string $url, string $reason, ?int $status = null): array
    {
        return ['online' => false, 'url' => $url, 'reason' => $reason, 'status' => $status];
    }
}
