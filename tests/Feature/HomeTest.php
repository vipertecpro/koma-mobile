<?php

namespace Tests\Feature;

use App\NativeComponents\Home;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The same values on every machine, whatever .env says.
        config([
            'koma.api.url' => 'https://api.koma.example',
            'koma.api.ca' => true,
        ]);
    }

    public function test_home_shows_the_api_versions_when_the_api_answers(): void
    {
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response([
                'app' => 'Koma',
                'api' => 'v1',
                'version' => '0.1.0',
                'laravel_rust' => '0.1.4',
            ]),
        ]);

        Native::visit('/')
            ->assertScreen(Home::class)
            ->assertNavTitle('Home')
            ->assertHasTabBar()
            ->assertSee('Connected')
            ->assertSee('api.koma.example · API v1 0.1.0 · Laravel for Rust 0.1.4')
            ->assertSet('api', [
                'online' => true,
                'url' => 'https://api.koma.example',
                'app' => 'Koma',
                'api' => 'v1',
                'version' => '0.1.0',
                'laravelRust' => '0.1.4',
            ]);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://api.koma.example/api/v1/meta'
            && $request->hasHeader('Accept', 'application/json'));
    }

    #[DataProvider('failedCalls')]
    public function test_home_shows_the_offline_state_when_the_call_fails(callable $response, string $reason, ?int $status, string $says): void
    {
        Http::fake(['api.koma.example/*' => $response()]);

        $screen = Native::visit('/')
            ->assertSee("Can't reach Koma")
            ->assertSee($says)
            ->assertSee('Server https://api.koma.example')
            ->assertDontSee('Connected');

        $this->assertSame(false, $screen->get('api')['online']);
        $this->assertSame($reason, $screen->get('api')['reason']);
        $this->assertSame($status, $screen->get('api')['status']);
    }

    public static function failedCalls(): array
    {
        return [
            'server unreachable' => [fn () => Http::failedConnection(), 'unreachable', null, 'No answer from the server.'],
            'server error' => [fn () => Http::response('Server Error', 500), 'http_error', 500, 'The server answered with HTTP 500.'],
            'not the meta JSON' => [fn () => Http::response(['hello' => 'world']), 'bad_payload', 200, "The server answered, but not with Koma's API details."],
        ];
    }

    public function test_a_missing_ca_bundle_shows_the_offline_state_without_calling_the_api(): void
    {
        config(['koma.api.ca' => '/nowhere/ca.pem']);
        Http::fake();

        Native::visit('/')
            ->assertSee('The CA bundle set in KOMA_API_CA is not on this device.');

        Http::assertNothingSent();
    }

    public function test_check_again_asks_the_server_again(): void
    {
        Http::fakeSequence('api.koma.example/*')
            ->pushFailedConnection()
            ->push(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']);

        Native::visit('/')
            ->assertSee("Can't reach Koma")
            ->tap('Check again')
            ->assertDontSee("Can't reach Koma")
            ->assertSee('Connected');
    }
}
