<?php

namespace Tests\Feature;

use App\Native\Layouts\AppLayout;
use App\NativeComponents\Home;
use App\NativeComponents\PostCreate;
use App\NativeComponents\PostShow;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Events\Gallery\MediaSelected;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class PostTest extends TestCase
{
    /** Where the gallery picker puts its copies, as on a phone. */
    private string $gallery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gallery = storage_path('framework/testing/koma-phone/Gallery');
        File::ensureDirectoryExists($this->gallery);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->gallery));

        parent::tearDown();
    }

    public function test_an_episode_lists_its_posts_with_pictures_on_the_api_host(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay/episodes/2/posts*' => Http::response([
                'posts' => [$this->apiPost(7, covered: false), $this->apiPost(6, covered: true)],
                'next' => 5,
            ]),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
        ]);

        $screen = $this->signIn();
        $screen = Native::visit('/series/starlight-relay/episodes/2')
            ->assertSee('That ending!')
            ->assertSee('Spoiler for Starlight Relay episode 2')
            ->assertSee('Older posts')
            ->assertSet('older', 5);

        $this->assertSame('https://api.koma.example/storage/posts/abc.jpg', $screen->get('posts')[0]['pictures'][0]['url']);
        $this->assertNull($screen->get('posts')[1]['body']);

        $screen->tap('Show the spoiler anyway')->assertNavigatedTo('/p/6');
    }

    public function test_the_composer_sends_words_pictures_and_the_episode_to_the_api(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
            'api.koma.example/api/v1/posts' => Http::response($this->apiPost(9, covered: false)),
        ]);
        $picture = $this->picked('sketch.png');

        $this->signIn('koma_mine');
        $screen = Native::test(PostCreate::class, data: ['series' => 'starlight-relay', 'episode' => 2])
            ->assertSee('About Starlight Relay · Episode 2')
            ->input('body', 'That ending!')
            ->tap('Add pictures')
            ->assertMediaPicked(fn (array $p) => $p['multiple'] === true)
            ->emitNative(MediaSelected::class, ['success' => true, 'files' => [['path' => $picture, 'latitude' => 35.68, 'longitude' => 139.72]], 'count' => 1])
            ->assertSee('Picture 1')
            ->call('describe', 0)
            ->input('alt', 'A sketch')
            ->call('saveDescription')
            ->call('toggleSpoiler', true)
            ->tap('Post')
            ->assertReplacedWith('/p/9');

        Http::assertSent(function (Request $request) {
            $parts = collect($request->data())->keyBy('name');

            return $request->url() === 'https://api.koma.example/api/v1/posts'
                && $request->isMultipart()
                && $request->hasHeader('Authorization', 'Bearer koma_mine')
                && $parts['body']['contents'] === 'That ending!'
                && $parts['alts[]']['contents'] === 'A sketch'
                && $parts['series']['contents'] === 'starlight-relay'
                && $parts['episode']['contents'] === '2'
                && $parts['spoiler']['contents'] === '1'
                && $parts->has('photos[]')
                && ! $parts->has('latitude') && ! $parts->has('longitude');
        });

        // The picker's copy of the photo doesn't stay on the phone, and the draft is gone.
        $this->assertFileDoesNotExist($picture);
        $this->assertNull(session('koma.drafts.post.starlight-relay.2'));
        $screen->assertSet('pictures', []);
    }

    public function test_only_pictures_from_the_picker_that_are_images_are_kept(): void
    {
        $elsewhere = dirname($this->gallery).'/secret.png';
        File::put($elsewhere, File::get($this->picked('a.png')));
        File::put($this->gallery.'/notes.png', 'not a picture');

        $this->signIn();
        $screen = Native::test(PostCreate::class)
            ->tap('Add pictures')
            ->emitNative(MediaSelected::class, ['success' => true, 'files' => [
                ['path' => $elsewhere],
                ['path' => $this->gallery.'/notes.png'],
                ['path' => $this->gallery.'/../secret.png'],
                ['path' => $this->gallery.'/missing.jpg'],
            ], 'count' => 4]);

        $screen->assertSet('pictures', [])
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => str_starts_with($payload['message'], 'Up to 4 pictures'));
    }

    public function test_a_post_can_have_four_pictures(): void
    {
        $files = array_map(fn (int $n) => ['path' => $this->picked("p{$n}.png")], range(1, 5));

        $this->signIn();
        Native::test(PostCreate::class)
            ->tap('Add pictures')
            ->emitNative(MediaSelected::class, ['success' => true, 'files' => $files, 'count' => 5])
            ->assertSee('Picture 4')
            ->assertDontSee('Picture 5')
            ->assertDontSee('Add more pictures');

        // The fifth isn't kept on the phone either.
        $this->assertFileDoesNotExist($files[4]['path']);
    }

    public function test_an_empty_post_never_reaches_the_api(): void
    {
        Http::fake();

        $this->signIn();
        Native::test(PostCreate::class)
            ->tap('Post')
            ->assertSee('Write something or add a picture.')
            ->assertNoNavigation();

        Http::assertNothingSent();
    }

    public function test_the_apis_reason_for_refusing_a_post_comes_back_and_the_words_stay(): void
    {
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
            'api.koma.example/api/v1/posts' => Http::response([
                'message' => 'Invalid',
                'errors' => ['episode' => ['Starlight Relay has no episode 40 yet.']],
            ], 422),
        ]);

        $this->signIn();
        Native::test(PostCreate::class, data: ['series' => 'starlight-relay', 'episode' => 40])
            ->input('body', 'Hi')
            ->tap('Post')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Starlight Relay has no episode 40 yet.')
            ->assertSet('body', 'Hi')
            ->assertNoNavigation();
    }

    public function test_an_expired_sign_in_keeps_the_draft_for_when_the_fan_is_back(): void
    {
        session()->put('koma.handle', 'mika');
        Http::fake(['api.koma.example/api/v1/posts' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->signIn();
        Native::test(PostCreate::class)
            ->input('body', 'Half a thought')
            ->tap('Post')
            ->assertReplacedWith('/login');

        $this->signIn();
        Native::test(PostCreate::class)->assertSet('body', 'Half a thought');

        // Another account signing in on this phone doesn't get it.
        session()->put('koma.handle', 'someone-else');
        Native::test(PostCreate::class)->assertSet('body', '');
    }

    public function test_the_tabs_step_aside_where_there_is_a_box_to_write_in(): void
    {
        $layout = new AppLayout;

        $this->assertNull($layout->tabBar(app(PostShow::class)));
        $this->assertNull($layout->tabBar(app(PostCreate::class)));
        $this->assertNotNull($layout->tabBar(app(Home::class)));
    }

    public function test_a_draft_is_kept_when_the_session_has_forgotten_whose_it_is(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/posts' => Http::response(['message' => 'Unauthenticated.'], 401),
        ]);

        $this->signIn();
        session()->forget('koma.handle');

        Native::test(PostCreate::class)->input('body', 'Still here')->tap('Post')->assertReplacedWith('/login');

        $this->signIn();
        Native::test(PostCreate::class)->assertSet('body', 'Still here');
    }

    public function test_signing_out_deletes_the_picker_copies_of_unsent_drafts_and_nothing_else(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
        ]);
        $picture = $this->picked('beach.jpg');
        $elsewhere = dirname($this->gallery).'/keep.jpg';
        File::put($elsewhere, 'not the picker\'s');

        $this->signIn();
        Native::test(PostCreate::class)
            ->input('body', 'A day out')
            ->tap('Add pictures')
            ->emitNative(MediaSelected::class, ['success' => true, 'files' => [['path' => $picture]], 'count' => 1])
            ->assertSee('Picture 1');

        // A draft naming a file outside the Gallery folder: signing out leaves that file alone.
        session()->put('koma.drafts.forged.post', ['pictures' => [['path' => $elsewhere]]]);

        Native::visit('/me')->tap('Sign out')->assertReplacedWith('/login');

        $this->assertFileDoesNotExist($picture);
        $this->assertFileExists($elsewhere);
        $this->assertNull(session('koma.drafts'));
    }

    public function test_a_tap_opens_the_picture_the_card_shows_in_that_place(): void
    {
        $post = $this->apiPost(7, covered: false);
        $post['pictures'] = [
            ['url' => 'http://elsewhere.example/a.jpg', 'alt' => 'Not over https'],
            ['url' => '/storage/posts/b.jpg', 'alt' => 'The one shown'],
        ];
        Http::fake([
            'api.koma.example/api/v1/series/starlight-relay/episodes/2/posts*' => Http::response(['posts' => [$post], 'next' => null]),
            'api.koma.example/api/v1/series/starlight-relay' => Http::response($this->detail()),
        ]);

        $this->signIn();
        Native::visit('/series/starlight-relay/episodes/2')
            ->call('viewPicture', 7, 0)
            ->assertSet('picture', ['url' => 'https://api.koma.example/storage/posts/b.jpg', 'alt' => 'The one shown']);
    }

    public function test_show_anyway_asks_the_api_to_uncover_the_post(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/6/comments*' => Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/6*' => fn (Request $request) => Http::response($this->apiPost(6, covered: ! str_contains($request->url(), 'show=1'))),
        ]);

        $this->signIn();
        Native::visit('/p/6')
            ->assertScreen(PostShow::class)
            ->assertSee('Spoiler for Starlight Relay episode 2')
            ->assertSee('The comments are covered too')
            ->tap('Show the spoiler anyway')
            ->assertSee('That ending!')
            ->assertSet('reveal', true);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/posts/6?show=1');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/posts/6/comments?show=1');
    }

    public function test_deleting_your_post_asks_first_then_goes_back_to_me(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/9/comments*' => Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/9' => fn (Request $request) => $request->method() === 'DELETE'
                ? Http::response(['deleted' => true])
                : Http::response([...$this->apiPost(9, covered: false), 'is_own' => true]),
        ]);

        $this->signIn();
        Native::visit('/p/9')
            ->tap('Delete post')
            ->assertNativeCalled('Dialog.Alert')
            ->emitNative(ButtonPressed::class, ['label' => 'Delete', 'id' => 'delete-post'])
            ->assertReplacedWith('/me');

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/posts/9');
    }

    public function test_an_unknown_post_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/posts/*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->signIn();
        Native::visit('/p/404')->assertSee("This post isn't on Koma any more, or it was never there.");
    }

    /** A picture as the gallery picker leaves it: a real image in the app's Gallery folder. */
    private function picked(string $name): string
    {
        $path = $this->gallery.'/'.$name;
        File::put($path, UploadedFile::fake()->image($name, 40, 30)->getContent());

        return $path;
    }

    /** @return array<string, mixed> */
    private function apiPost(int $id, bool $covered): array
    {
        return [
            'id' => $id,
            'author' => ['name' => 'Hikari Sato', 'handle' => 'hikari', 'avatar_url' => '/storage/avatars/12-hikari.jpg', 'verified' => false],
            'body' => $covered ? null : 'That ending!',
            'pictures' => $covered ? [] : [['url' => '/storage/posts/abc.jpg', 'width' => 400, 'height' => 300, 'alt' => 'A sketch', 'colour' => '#336699']],
            'pictures_count' => 1,
            'series' => ['slug' => 'starlight-relay', 'title' => 'Starlight Relay', 'theme_colour' => '#3366cc'],
            'episode' => 2,
            'spoiler' => true,
            'covered' => $covered,
            'posted_at' => '2026-12-03T10:00:00Z',
            'is_own' => false,
            'removed' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(): array
    {
        return [
            'series' => ['id' => 1, 'slug' => 'starlight-relay', 'title' => 'Starlight Relay', 'episodes_count' => 3, 'theme_colour' => '#3366cc', 'cover_url' => null],
            'synopsis' => null,
            'synopsis_url' => null,
            'tags' => [],
            'cast' => [],
            'episodes' => [
                ['number' => 1, 'title' => 'Episode 1', 'aired' => '1 Jan 2026', 'duration_minutes' => 24],
                ['number' => 2, 'title' => 'Episode 2', 'aired' => '8 Jan 2026', 'duration_minutes' => 24],
                ['number' => 3, 'title' => 'Episode 3', 'aired' => '15 Jan 2026', 'duration_minutes' => 24],
            ],
            'entry' => null,
            'covered' => [2, 3],
            'places' => [],
        ];
    }
}
