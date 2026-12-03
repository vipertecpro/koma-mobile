<?php

namespace Tests\Feature;

use App\Native\SeriesTheme;
use App\NativeComponents\CharacterShow;
use App\NativeComponents\Episode;
use App\NativeComponents\SeriesShow;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Geolocation\LocationReceived;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class SeriesTest extends TestCase
{
    public function test_a_series_shows_its_episodes_your_entry_and_what_is_shielded(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => 8],
                covered: [3],
            )),
        ]);

        $screen = $this->signIn()->series()
            ->assertScreen(SeriesShow::class)
            ->assertNavTitle('Starlight Relay')
            ->assertSee('Four couriers race a comet across a drowned city.')
            ->assertSee('Episode 1 of 3')
            ->assertSee('Your score: 8 / 10')
            ->assertSee('1 of 3 watched')
            ->assertSee('Shielded')
            ->assertSee('racing')
            ->assertSee('Mio Arata')
            ->assertSee('Suga Shrine');

        $this->assertSame([3], $screen->get('covered'));
        $screen->tap('Mio Arata')->assertNavigatedTo('/characters/mio-arata');
    }

    public function test_a_series_wears_its_own_colour(): void
    {
        Http::fake(['api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail())]);

        $this->signIn()->series();

        $this->assertSame('#3a7bd5', SeriesTheme::worn());
    }

    public function test_an_unknown_series_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/series/nope' => Http::response(['message' => 'Not Found'], 404)]);

        $this->signIn();
        Native::visit('/series/nope')->assertSee("This series isn't on Koma, or it has been taken down.");
    }

    public function test_adding_to_the_watchlist_goes_through_the_api(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
            'api.koma.example/api/v1/series/starlight-relay/watchlist' => Http::response([
                'entry' => ['series_id' => 1, 'status' => 'watching', 'progress' => 0, 'score' => null],
            ]),
        ]);

        $this->signIn('koma_mine')->series()
            ->assertSee('Add to watchlist')
            ->tap('Add to watchlist')
            ->assertSet('entry', ['status' => 'watching', 'progress' => 0, 'score' => null])
            ->assertSee('Episode 0 of 3');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://api.koma.example/api/v1/series/starlight-relay/watchlist'
            && $request->hasHeader('Authorization', 'Bearer koma_mine')
            && $request->data() === ['status' => 'watching', 'progress' => 0, 'score' => null]);
    }

    public function test_the_stepper_and_score_change_the_entry(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => 8],
            )),
            'api.koma.example/api/v1/series/starlight-relay/watchlist' => fn (Request $request) => Http::response([
                'entry' => ['series_id' => 1, ...$request->data()],
            ]),
        ]);

        $screen = $this->signIn()->series()
            ->call('episodeMore')
            ->assertSet('entry.progress', 2)
            ->call('chooseScore', 0)
            ->assertSet('entry.score', null)
            ->call('chooseStatus', 1)
            ->assertSet('entry.status', 'completed');

        // The stepper stops at the last episode, and nothing out of range reaches the API.
        $screen->call('episodeMore')->call('episodeMore')->call('chooseScore', 11);
        Http::assertSent(fn (Request $request) => $request->data() === ['status' => 'watching', 'progress' => 2, 'score' => 8]);
        Http::assertSent(fn (Request $request) => $request->data() === ['status' => 'watching', 'progress' => 2, 'score' => null]);
        Http::assertNotSent(fn (Request $request) => ($request->data()['progress'] ?? 0) > 3 || ($request->data()['score'] ?? 0) > 10);
    }

    public function test_a_status_the_api_rejects_is_said_and_the_entry_stays(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => null],
            )),
            'api.koma.example/api/v1/series/starlight-relay/watchlist' => Http::response([
                'message' => 'Choose watching, completed, planned, paused or dropped.',
                'errors' => ['status' => ['Choose watching, completed, planned, paused or dropped.']],
            ], 422),
        ]);

        $this->signIn()->series()
            ->call('chooseStatus', 4)
            ->assertSet('entry.status', 'watching')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Choose watching, completed, planned, paused or dropped.');
    }

    public function test_the_phone_measures_the_distance_and_only_the_place_is_sent(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
            'api.koma.example/api/v1/places/5/stamps' => Http::response(['stamped' => true, 'stamps_count' => 4]),
        ]);

        $screen = $this->signIn()->series()
            ->tap('How far am I?')
            ->assertSet('locating', 'finding');

        // Far away: no stamp, and nothing is sent.
        $screen->emitNative(LocationReceived::class, ['success' => true, 'latitude' => 34.69, 'longitude' => 135.50])
            ->assertSee('km')
            ->call('stamp', 5);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/stamps'));

        // At the shrine steps.
        $screen->call('locate')
            ->emitNative(LocationReceived::class, ['success' => true, 'latitude' => 35.6858, 'longitude' => 139.7225])
            ->assertSee('Stamp')
            ->tap('Stamp')
            ->assertSee('4 pilgrims');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/places/5/stamps'
            && $request->data() === []);
    }

    public function test_a_fan_takes_a_stamp_back_out(): void
    {
        $detail = $this->detail();
        $detail['places'][0]['stamped'] = true;

        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($detail),
            'api.koma.example/api/v1/places/5/stamps' => Http::response(['stamped' => false, 'stamps_count' => 2]),
        ]);

        $this->signIn()->series()
            ->call('unstamp', 5)
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'The stamp is out of your book.')
            ->assertSee('2 pilgrims');

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/places/5/stamps');
    }

    public function test_a_covered_episode_keeps_its_discussion_shielded(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => null],
                covered: [2, 3],
            )),
        ]);

        $this->signIn()->episode(2)
            ->assertScreen(Episode::class)
            ->assertNavTitle('Episode 2')
            ->assertSee('The Second Leg')
            ->assertSee('Spoiler shield is up')
            ->assertSee("You're at episode 1.")
            ->assertSee("I've watched it")
            ->assertSet('previous', 1)
            ->assertSet('next', 3);
    }

    public function test_a_watched_episode_is_not_shielded(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => null],
                covered: [2, 3],
            )),
        ]);

        $this->signIn()->episode(1)
            ->assertDontSee('Spoiler shield is up')
            ->assertSee("You've watched this one.")
            ->assertSet('previous', null)
            ->assertSet('next', 2)
            ->tap('Next ›')
            ->assertReplacedWith('/series/starlight-relay/episodes/2');
    }

    public function test_an_episode_the_series_does_not_have_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail())]);

        $this->signIn()->episode(9)->assertSee('This series has no episode 9.');
        Http::assertSentCount(1);
    }

    public function test_ive_watched_it_marks_the_episode_and_opens_the_discussion(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail(
                entry: ['series_id' => 1, 'status' => 'watching', 'progress' => 1, 'score' => null],
                covered: [2, 3],
            )),
            'api.koma.example/api/v1/series/starlight-relay/episodes/2/watched' => Http::response([
                'entry' => ['series_id' => 1, 'status' => 'watching', 'progress' => 2, 'score' => null],
            ]),
        ]);

        $this->signIn('koma_mine')->episode(2)
            ->tap("I've watched it")
            ->assertSet('watched', true)
            ->assertSet('covered', false)
            ->assertDontSee('Spoiler shield is up');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/series/starlight-relay/episodes/2/watched'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_post_about_this_episode_opens_the_composer_about_it(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
        ]);

        $this->signIn()->episode(1)->tap('Post about this episode')->assertNavigatedTo('/compose');
    }

    public function test_a_character_shows_where_they_appear_and_who_with(): void
    {
        Http::fake([
            'api.koma.example/api/v1/characters/mio-arata' => Http::response([
                'character' => $this->character('mio-arata', 'Mio Arata') + [
                    'summary' => 'anchor runner of the relay team',
                    'biography' => null,
                    'biography_url' => null,
                    'gender' => 'Female',
                    'affiliation' => null,
                    'voices' => ['Aoi Sato'],
                    'wikidata_id' => null,
                ],
                'appearances' => [$this->card(1, 'starlight-relay')],
                'costars' => [$this->character('ren-kudo', 'Ren Kudo')],
                'bonds' => ['birthday' => null, 'oshi_count' => 0, 'is_oshi' => false, 'oshi_since' => null, 'wishes' => null],
            ]),
        ]);

        $this->signIn('koma_mine');
        Native::visit('/characters/mio-arata')
            ->assertScreen(CharacterShow::class)
            ->assertNavTitle('Mio Arata')
            ->assertSee('Anchor runner of the relay team')
            ->assertSee('Aoi Sato')
            ->assertSee('Starlight Relay')
            ->assertSee('Ren Kudo')
            ->assertSee('Make Mio your 推し');

        $this->assertSame('#3a7bd5', SeriesTheme::worn());
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/characters/mio-arata'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_an_unknown_character_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/characters/*' => Http::response(['message' => 'Not found.'], 404)]);

        $this->signIn();
        Native::visit('/characters/nobody')->assertSee("This character isn't on Koma, or they have been taken down.");
    }

    public function test_leaving_for_a_screen_without_a_series_takes_the_colour_off(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
            'api.koma.example/api/v1/me' => Http::response($this->apiMe()),
            'api.koma.example/api/v1/users/mika/posts*' => Http::response(['posts' => [], 'next' => null]),
        ]);

        $this->signIn()->series();
        $this->assertSame('#3a7bd5', SeriesTheme::worn());

        Native::visit('/me');
        $this->assertNull(SeriesTheme::worn());
    }

    private function series(): TestableComponent
    {
        return Native::visit('/series/starlight-relay');
    }

    private function episode(int $number): TestableComponent
    {
        return Native::visit('/series/starlight-relay/episodes/'.$number);
    }

    /**
     * A SeriesCard as the API sends it. The series are invented, like all of Koma's catalogue.
     *
     * @return array<string, mixed>
     */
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
            'theme_colour' => '#3a7bd5',
        ];
    }

    /**
     * A CharacterCard as the API sends it.
     *
     * @return array<string, mixed>
     */
    private function character(string $slug, string $name): array
    {
        return [
            'slug' => $slug,
            'name' => $name,
            'name_native' => '新田澪',
            'kind' => 'Human',
            'image_url' => null,
        ];
    }

    /**
     * GET /api/v1/series/starlight-relay as the API answers it.
     *
     * @param  array<string, mixed>|null  $entry
     * @param  list<int>  $covered
     * @return array<string, mixed>
     */
    private function detail(?array $entry = null, array $covered = []): array
    {
        return [
            'series' => $this->card(1, 'starlight-relay'),
            'synopsis' => 'Four couriers race a comet across a drowned city.',
            'synopsis_url' => null,
            'tags' => ['racing', 'found family'],
            'cast' => [$this->character('mio-arata', 'Mio Arata')],
            'episodes' => [
                ['number' => 1, 'title' => 'The Starting Gun', 'aired' => '2 Oct 2026', 'duration_minutes' => 24],
                ['number' => 2, 'title' => 'The Second Leg', 'aired' => '9 Oct 2026', 'duration_minutes' => 24],
                ['number' => 3, 'title' => 'Baton Pass', 'aired' => null, 'duration_minutes' => 24],
            ],
            'entry' => $entry,
            'covered' => $covered,
            'places' => [
                ['id' => 5, 'name' => 'Suga Shrine', 'name_native' => '須賀神社', 'latitude' => 35.6857, 'longitude' => 139.7224, 'stamps_count' => 3, 'stamped' => false],
            ],
        ];
    }
}
