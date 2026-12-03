<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireUnlock;
use App\Native\Qr;
use App\NativeComponents\FanCard;
use App\NativeComponents\Me;
use App\Services\AppLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Events\Scanner\CodeScanned;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class BondsTest extends TestCase
{
    public function test_a_fan_makes_a_character_their_oshi_and_the_phone_keeps_the_birthday(): void
    {
        Http::fake([
            'api.koma.example/api/v1/characters/kaguya-shinomiya/oshi' => Http::response([
                'character' => $this->card(),
                'bonds' => $this->bonds(isOshi: true),
            ]),
            'api.koma.example/api/v1/characters/kaguya-shinomiya' => Http::response($this->character(isOshi: false)),
        ]);

        $this->signIn()->visitCharacter()
            ->assertSee('1 January · in 29 days')
            ->tap('Make Kaguya your 推し')
            ->assertSet('bonds.is_oshi', true)
            ->assertSee('Kaguya is your 推し')
            ->assertSee('Since December 2026.')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Kaguya Shinomiya is your 推し now.');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://api.koma.example/api/v1/characters/kaguya-shinomiya/oshi');
        $this->assertSame('kaguya-shinomiya', $this->reminders->oshi[0]['character']['slug']);
        $this->assertSame(['month' => 1, 'day' => 1], array_intersect_key($this->reminders->oshi[0]['birthday'], ['month' => 0, 'day' => 0]));
    }

    public function test_letting_go_clears_the_birthday_reminder(): void
    {
        Http::fake([
            'api.koma.example/api/v1/characters/kaguya-shinomiya/oshi' => Http::response([
                'character' => $this->card(),
                'bonds' => $this->bonds(isOshi: false),
            ]),
            'api.koma.example/api/v1/characters/kaguya-shinomiya' => Http::response($this->character(isOshi: true)),
        ]);

        $this->signIn()->visitCharacter()->tap('Let go')->assertSet('bonds.is_oshi', false);

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
        $this->assertSame([['character' => null, 'birthday' => null]], $this->reminders->oshi);
    }

    public function test_a_birthday_wish_is_sent_and_any_other_day_is_turned_away(): void
    {
        $today = $this->character(isOshi: false);
        $today['bonds']['birthday']['today'] = true;
        $today['bonds']['wishes'] = ['count' => 41, 'mine' => false];
        $wished = [...$this->bonds(isOshi: false), 'wishes' => ['count' => 42, 'mine' => true]];
        $wished['birthday']['today'] = true;

        Http::fake([
            'api.koma.example/api/v1/characters/kaguya-shinomiya/wishes' => Http::sequence()
                ->push(['character' => $this->card(), 'bonds' => $wished])
                ->push(['message' => 'Invalid', 'errors' => ['character' => ["It isn't their birthday today."]]], 422),
            'api.koma.example/api/v1/characters/kaguya-shinomiya' => Http::response($today),
        ]);

        $screen = $this->signIn()->visitCharacter()
            ->assertSee("It's Kaguya's birthday today")
            ->assertSee('41 fans have wished Kaguya a happy birthday.')
            ->tap('お誕生日おめでとう!')
            ->assertSee('42 fans have wished Kaguya a happy birthday.')
            ->assertSee('You wished Kaguya a happy birthday this year.');

        $screen->call('wish')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === "It isn't their birthday today.");
    }

    public function test_home_shows_the_oshi_and_todays_birthdays_and_keeps_the_reminder_in_step(): void
    {
        Http::fake([
            'api.koma.example/api/v1/meta' => Http::response(['app' => 'Koma', 'api' => 'v1', 'version' => '0.1.0', 'laravel_rust' => '0.1.4']),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/discover' => Http::response([
                'featured' => null,
                'continuing' => [],
                'popular' => [],
                'airing' => [],
                'top_rated' => [],
                'oshi' => [
                    'character' => $this->spotlight(),
                    'since' => 'December 2026',
                    'birthday' => ['label' => '1 January', 'month' => 1, 'day' => 1, 'today' => false, 'days_until' => 29],
                    'wished' => false,
                ],
                'born_today' => [$this->spotlight()],
            ]),
        ]);

        $this->signIn();
        Native::visit('/')
            ->assertSee('YOUR 推し')
            ->assertSee('Kaguya-sama')
            ->assertSee('29 days to Kaguya’s birthday')
            ->assertSee('Born today')
            ->tap('Your 推し, Kaguya Shinomiya')
            ->assertNavigatedTo('/characters/kaguya-shinomiya');

        $this->assertSame('kaguya-shinomiya', $this->reminders->oshi[0]['character']['slug']);
        $this->assertSame(1, $this->reminders->oshi[0]['birthday']['month']);
    }

    public function test_the_fan_card_comes_from_the_api_with_a_code_drawn_on_the_phone(): void
    {
        $this->fakeCard();

        $screen = $this->signIn()->visitCard()
            ->assertScreen(FanCard::class)
            ->assertNavTitle('Fan card')
            ->assertSee('Mika Hoshino')
            ->assertSee('No. 000007')
            ->assertSee('A friend scans this with Koma to open your profile.')
            ->assertSee('Kaguya Shinomiya')
            ->assertSee('Completed');

        $this->assertSame('kaguya-shinomiya', $screen->get('card')['oshi']['slug']);
        $this->assertSame(Qr::rows('https://koma.example/@mika'), Qr::rows($screen->get('card')['url']));
    }

    public function test_scanning_a_friends_card_opens_their_profile(): void
    {
        $this->fakeCard();

        $this->signIn()->visitCard()
            ->tap('Scan a friend’s card')
            ->assertScanRequested("Point at a friend's Koma fan card")
            ->emitNative(CodeScanned::class, ['data' => 'https://koma.example/@hikari/card', 'format' => 'qr', 'id' => 'fan-card'])
            ->assertNavigatedTo('/@hikari');
    }

    public function test_only_a_koma_profile_on_komas_own_site_opens_anything(): void
    {
        foreach ([
            'https://koma.example/@hikari' => 'hikari',
            'https://KOMA.example/@ren_k.2/' => 'ren_k.2',
            'http://koma.example/@hikari' => null,
            'https://koma.example.evil.test/@hikari' => null,
            'https://evil.test/@hikari' => null,
            'https://user@koma.example/@hikari' => null,
            'https://koma.example:8443/@hikari' => null,
            'https://koma.example/@hikari/../me' => null,
            'https://koma.example/series/starlight-relay' => null,
            'javascript:alert(1)' => null,
            'koma.example/@hikari' => null,
        ] as $code => $handle) {
            $this->assertSame($handle, FanCard::handleFrom($code), $code);
        }
    }

    public function test_a_code_that_isnt_a_fan_card_is_turned_away(): void
    {
        $this->fakeCard();

        $screen = $this->signIn()->visitCard()->tap('Scan a friend’s card');
        $screen->emitNative(CodeScanned::class, ['data' => 'https://evil.test/@hikari', 'format' => 'qr', 'id' => 'fan-card'])
            ->assertNoNavigation()
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === "That isn't a Koma fan card.");

        // A scan this screen didn't ask for is ignored.
        $screen->emitNative(CodeScanned::class, ['data' => 'https://koma.example/@ren', 'format' => 'qr', 'id' => 'other'])->assertNoNavigation();
    }

    public function test_scanning_your_own_card_opens_me(): void
    {
        $this->fakeCard();
        session()->put('koma.handle', 'mika');

        $this->signIn()->visitCard()
            ->tap('Scan a friend’s card')
            ->emitNative(CodeScanned::class, ['data' => 'https://koma.example/@mika', 'format' => 'qr', 'id' => 'fan-card'])
            ->assertNavigatedTo('/me');
    }

    public function test_the_app_lock_asks_again_after_ten_minutes_away(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
        ]);

        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);
        Native::visit('/me')->assertNoNavigation()->assertSee('Face ID or fingerprint');

        $this->travel(11)->minutes();
        Native::visit('/me')->assertReplacedWith('/locked');
        // Only the answer to the lock screen's own prompt unlocks.
        Native::visit('/locked')
            ->emitNative(Completed::class, ['success' => true])
            ->assertReplacedWith('/me');
        Native::visit('/me')->assertNoNavigation();

        // Opening the app again starts a new launch, and it always asks, however soon.
        app()->forgetInstance(RequireUnlock::LAUNCHED);
        $this->travel(1)->minutes();
        Native::visit('/me')->assertReplacedWith('/locked');

        app(AppLock::class)->disable();
        $this->travel(30)->minutes();
        Native::visit('/me')->assertNoNavigation()->assertSet('lockOn', false);
    }

    public function test_signing_out_clears_the_lock_and_the_reminders(): void
    {
        Http::fake([
            ...$this->noPosts(),
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()]),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
        ]);

        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);
        Native::test(Me::class)->tap('Sign out')->assertReplacedWith('/login');

        $this->assertFalse(app(AppLock::class)->enabled());
        $this->assertSame([['character' => null, 'birthday' => null]], $this->reminders->oshi);
    }

    public function test_the_background_task_sets_reminders_for_upcoming_episodes(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/upcoming' => Http::response(['upcoming' => [
                ['series' => ['slug' => 'starlight-relay', 'title' => 'Starlight Relay'], 'number' => 9, 'expected_at' => 1_796_600_000],
                ['series' => ['slug' => 'broken'], 'number' => null, 'expected_at' => 0],
            ]]),
        ]);

        $this->signIn()->artisan('koma:remind')->assertSuccessful();

        $this->assertSame([[
            ['series' => ['slug' => 'starlight-relay', 'title' => 'Starlight Relay'], 'number' => 9, 'expected_at' => 1_796_600_000],
        ]], $this->reminders->episodes);
        $this->assertTrue(collect(app(Schedule::class)->events())
            ->contains(fn ($event) => str_contains($event->command, 'koma:remind') && $event->expression === '0 */6 * * *'));
    }

    public function test_the_background_task_does_nothing_when_signed_out(): void
    {
        $this->artisan('koma:remind')->assertSuccessful();

        $this->assertSame([], $this->reminders->episodes);
    }

    /** @return array<string, mixed> */
    private function card(): array
    {
        return [
            'slug' => 'kaguya-shinomiya',
            'name' => 'Kaguya Shinomiya',
            'name_native' => '四宮かぐや',
            'kind' => 'Human',
            'image_url' => null,
        ];
    }

    private function visitCharacter(): TestableComponent
    {
        return Native::visit('/characters/kaguya-shinomiya');
    }

    private function visitCard(): TestableComponent
    {
        return Native::visit('/me/card');
    }

    private function fakeCard(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/card' => Http::response(['card' => [
                'profile' => ['name' => 'Mika Hoshino', 'handle' => 'mika', 'avatar_url' => null, 'joined' => 'March 2025'],
                'oshi' => $this->spotlight(),
                'number' => 'No. 000007',
                'url' => 'https://koma.example/@mika',
                'qr' => '<svg></svg>',
                'watching' => 3,
                'completed' => 12,
                'stamps' => 2,
            ]]),
        ]);
    }

    /** @return array<string, mixed> */
    private function spotlight(): array
    {
        return $this->card() + [
            'series' => ['slug' => 'kaguya-sama', 'title' => 'Kaguya-sama', 'title_native' => null, 'theme_colour' => '#c8372d', 'cover_url' => null],
            'birthday' => '1 January',
            'oshi_count' => 3,
        ];
    }

    /** @return array<string, mixed> */
    private function bonds(bool $isOshi): array
    {
        return [
            'birthday' => ['label' => '1 January', 'month' => 1, 'day' => 1, 'today' => false, 'days_until' => 29],
            'oshi_count' => $isOshi ? 1 : 0,
            'is_oshi' => $isOshi,
            'oshi_since' => $isOshi ? 'December 2026' : null,
            'wishes' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function character(bool $isOshi): array
    {
        return [
            'character' => $this->card() + [
                'summary' => null,
                'biography' => null,
                'biography_url' => null,
                'gender' => 'Female',
                'affiliation' => null,
                'voices' => [],
                'wikidata_url' => null,
                'series_count' => 1,
            ],
            'appearances' => [],
            'costars' => [],
            'bonds' => $this->bonds($isOshi),
        ];
    }
}
