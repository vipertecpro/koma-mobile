<?php

namespace Tests\Feature;

use App\NativeComponents\Connections;
use App\NativeComponents\Profile;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_a_fans_profile_shows_whether_you_follow_them(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => true]),
        ]);

        $screen = $this->signIn('koma_mine')->visitProfile()
            ->assertScreen(Profile::class)
            ->assertNavTitle('@hikari')
            ->assertSee('Hikari Sato')
            ->assertSee('Rewatching Starlight Relay for the fourth time.')
            ->assertSee('Following')
            ->assertSee('Mecha')
            ->assertSee('1,520')
            ->assertSee('No posts yet');

        $this->assertSame('https://api.koma.example/storage/avatars/12-hikari.jpg', $screen->get('profile')['avatar_url']);
        $screen->tap('1,520 followers')->assertNavigatedTo('/@hikari/followers');
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_your_own_handle_opens_me(): void
    {
        Http::fake();
        session()->put('koma.handle', 'mika');

        $this->signIn();
        Native::visit('/@mika')->assertReplacedWith('/me');

        Http::assertNothingSent();
    }

    public function test_an_unknown_or_banned_fan_says_so(): void
    {
        Http::fake(['api.koma.example/api/v1/users/nobody' => Http::response(['message' => 'Not Found'], 404)]);

        $this->signIn();
        Native::visit('/@nobody')->assertSee("There's no fan called @nobody on Koma.");
    }

    public function test_follow_and_unfollow(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/users/hikari/follow' => fn (Request $request) => Http::response(['following' => $request->method() === 'POST']),
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => false]),
        ]);

        $this->signIn('koma_mine')->visitProfile()
            ->tap('Follow')
            ->assertSet('following', true)
            ->assertSee('1,521')
            ->assertNativeCalled('Device.Vibrate')
            ->tap('Following')
            ->assertSet('following', false)
            ->assertSee('1,520');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/users/hikari/follow'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/users/hikari/follow');
    }

    public function test_following_with_a_revoked_token_sends_the_fan_to_sign_in(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/users/hikari/follow' => Http::response(['message' => 'Unauthenticated.'], 401),
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => false]),
        ]);

        $this->signIn()->visitProfile()->tap('Follow')->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
    }

    public function test_following_while_offline_keeps_the_screen_and_says_so(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/users/hikari/follow' => Http::failedConnection(),
            'api.koma.example/api/v1/users/hikari' => Http::response(['profile' => $this->apiProfile(), 'following' => false]),
        ]);

        $this->signIn()->visitProfile()
            ->tap('Follow')
            ->assertSet('following', false)
            ->assertSee('Hikari Sato')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === "Can't reach Koma's server. Check your connection and try again.");
    }

    public function test_followers_lists_the_newest_page_and_more_follow_the_cursor(): void
    {
        Http::fake([
            'api.koma.example/api/v1/users/hikari/followers?before=*' => Http::response([
                'data' => [$this->apiPerson(1, 'sora')],
                'next' => null,
            ]),
            'api.koma.example/api/v1/users/hikari/followers' => Http::response([
                'data' => [$this->apiPerson(3, 'ren'), $this->apiPerson(2, 'aoi')],
                'next' => '2026-11-30T10:00:00Z|2',
            ]),
        ]);

        $this->signIn();
        Native::visit('/@hikari/followers')
            ->assertScreen(Connections::class)
            ->assertNavTitle('Followers')
            ->assertSee('@ren')
            ->assertSee('@aoi')
            ->assertSee('More')
            ->call('more')
            ->assertSee('@sora')
            ->assertSet('next', null);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.koma.example/api/v1/users/hikari/followers?')
            && $request['before'] === '2026-11-30T10:00:00Z|2');
    }

    public function test_following_lists_who_they_follow(): void
    {
        Http::fake(['api.koma.example/api/v1/users/hikari/following' => Http::response(['data' => [], 'next' => null])]);

        $this->signIn();
        Native::visit('/@hikari/following')
            ->assertNavTitle('Following')
            ->assertSee('@hikari hasn’t followed anyone yet.');
    }

    public function test_lists_of_an_unknown_fan_say_so(): void
    {
        Http::fake(['api.koma.example/*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->signIn();
        Native::visit('/@nobody/following')->assertSee("There's no fan called @nobody on Koma.");
    }

    private function visitProfile(): TestableComponent
    {
        return Native::visit('/@hikari');
    }
}
