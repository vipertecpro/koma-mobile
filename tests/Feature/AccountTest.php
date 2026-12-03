<?php

namespace Tests\Feature;

use App\NativeComponents\Home;
use App\NativeComponents\Login;
use App\NativeComponents\Me;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class AccountTest extends TestCase
{
    public function test_me_shows_the_signed_in_fans_profile(): void
    {
        Http::fake([
            ...$this->noPosts(),
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response([
                'me' => $this->apiMe(['verified_email' => false]),
                'profile' => $this->apiProfile([
                    'id' => 7,
                    'name' => 'Mika Hoshino',
                    'handle' => 'mika',
                    'avatar_url' => '/storage/avatars/7-mika.jpg',
                    'cover_url' => null,
                ]),
            ]),
        ]);

        $screen = $this->signIn('koma_mine')
            ->visitMe()
            ->assertNavTitle('Me')
            ->assertSee('Mika Hoshino')
            ->assertSee('@mika')
            ->assertSee('1,520')
            ->assertSee('mika@koma.example · Not verified')
            ->assertSee('Your fan card')
            ->assertSee('Sign out');

        $this->assertSame('https://api.koma.example/storage/avatars/7-mika.jpg', $screen->get('profile')['avatar_url']);
        $this->assertSame('mika', session('koma.handle'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/me'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_a_401_forgets_the_token_and_sends_the_fan_to_sign_in(): void
    {
        Http::fake(['api.koma.example/api/v1/me' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->signIn()
            ->visitMe()
            ->assertReplacedWith('/login')
            ->follow()
            ->assertScreen(Login::class)
            ->assertSee('You were signed out. Sign in again to carry on.');

        $this->assertNull($this->tokens->get());
    }

    public function test_sign_in_says_why_when_a_401_escaped_a_screen(): void
    {
        session()->flash('status', 'You were signed out. Sign in again to carry on.');

        Native::visit('/login')->assertSee('You were signed out. Sign in again to carry on.');
    }

    public function test_me_says_so_when_the_api_cannot_be_reached(): void
    {
        Http::fake(['api.koma.example/*' => Http::failedConnection()]);

        $this->signIn()
            ->visitMe()
            ->assertSee("Can't reach Koma")
            ->assertSee('Try again')
            ->assertNoNavigation();

        $this->assertNotNull($this->tokens->get());
    }

    public function test_signing_out_revokes_the_token_on_the_server_and_on_the_device(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
        ]);

        $this->signIn('koma_mine')
            ->visitMe()
            ->tap('Sign out')
            ->assertReplacedWith('/login')
            ->follow()
            ->assertSee('Signed out. See you soon!');

        $this->assertNull($this->tokens->get());
        $this->assertNull(session('koma.handle'));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/tokens/current'
            && $request->hasHeader('Authorization', 'Bearer koma_mine'));
    }

    public function test_signing_out_while_offline_still_forgets_the_token(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/tokens/current' => Http::failedConnection(),
        ]);

        $this->signIn()->visitMe()->tap('Sign out')->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
    }

    public function test_home_greets_a_signed_in_fan(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/discover' => Http::response([
                'featured' => null,
                'continuing' => [['series' => ['id' => 1, 'slug' => 'starlight-relay', 'title' => 'Starlight Relay', 'episodes_count' => 12], 'progress' => 2]],
                'popular' => [['id' => 2, 'slug' => 'paper-lantern-club', 'title' => 'Paper Lantern Club', 'year' => 2024, 'format' => 'tv']],
                'airing' => [],
                'top_rated' => [],
                'oshi' => null,
                'born_today' => [],
            ]),
        ]);

        $this->signIn()
            ->visitHome()
            ->assertSee('おかえり · Welcome back')
            ->assertSee('Mika')
            ->assertSee('Continue watching')
            ->assertSee('EP 2 / 12')
            ->assertSee('Popular on Koma')
            ->assertSee('2024 · TV')
            ->tap('Paper Lantern Club')
            ->assertNavigatedTo('/series/paper-lantern-club');
    }

    public function test_home_still_draws_when_the_shelves_fail(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/discover' => Http::response(['message' => 'Busy'], 500),
        ]);

        $this->signIn()
            ->visitHome()
            ->assertSee('Mika')
            ->assertSee("Your shelves didn't load")
            ->assertSet('discover', null);
    }

    public function test_home_for_guests_has_no_greeting_and_does_not_ask_who_they_are(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
        ]);

        $this->visitHome()
            ->assertSee('Every series you love, one panel at a time.')
            ->assertDontSee('Welcome back')
            ->assertSet('me', null)
            ->tap('Sign in')
            ->assertNavigatedTo('/login');

        Http::assertSentCount(1);
    }

    public function test_home_sends_a_fan_with_a_revoked_token_to_sign_in(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
            'api.koma.example/api/v1/me' => Http::response(['message' => 'Unauthenticated.'], 401),
        ]);

        $this->signIn()->visitHome()->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
        Http::assertSentCount(2);
    }

    private function visitMe()
    {
        return Native::visit('/me')->assertScreen(Me::class);
    }

    private function visitHome()
    {
        return Native::visit('/')->assertScreen(Home::class);
    }
}
