<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireSetup;
use App\Http\Middleware\RequireSignIn;
use App\NativeComponents\JoinVerify;
use App\NativeComponents\Welcome;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class JoiningTest extends TestCase
{
    public function test_joining_sends_the_form_and_opens_the_code_screen_without_a_token(): void
    {
        Http::fake([
            'api.koma.example/api/v1/accounts' => Http::response(['message' => 'Check your email for a code.'], 202),
        ]);

        Native::visit('/join')
            ->input('name', '星野 ミカ')
            ->input('handle', 'Mika.Hoshino')
            ->input('email', 'mika@koma.example')
            ->input('password', 'a-long-password')
            ->press('join')
            ->assertSet('fieldErrors', [])
            ->assertSet('password', '')
            ->assertNavigatedTo('/join/verify')
            ->follow()
            ->assertScreen(JoinVerify::class)
            ->assertSee('Check your email for a code.');

        $this->assertNull($this->tokens->get());
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/accounts'
            && $request['handle'] === 'mika.hoshino'
            && $request['name'] === '星野 ミカ'
            && $request['password_confirmation'] === 'a-long-password');
    }

    public function test_joining_checks_the_form_first_and_shows_the_api_field_errors(): void
    {
        Http::fake([
            'api.koma.example/api/v1/accounts' => Http::response(['message' => 'Invalid.', 'errors' => ['handle' => ['That handle is taken.']]], 422),
        ]);

        Native::visit('/join')->input('handle', 'no')->press('join')
            ->assertSet('fieldErrors.handle.0', 'Use 3 to 30 of a–z, 0–9, "_" and ".".')
            ->assertNoNavigation();
        Http::assertNothingSent();

        Native::visit('/join')
            ->input('name', 'Mika')->input('handle', 'mika')->input('email', 'mika@koma.example')->input('password', 'a-long-password')
            ->press('join')
            ->assertSet('fieldErrors.handle.0', 'That handle is taken.')
            ->assertNoNavigation();
    }

    public function test_the_right_code_keeps_a_setup_token_and_opens_the_welcome_steps(): void
    {
        Http::fake([
            'api.koma.example/api/v1/accounts/verification' => Http::response([
                'token' => 'koma_setup',
                'user' => $this->apiMe(),
                'setup' => ['verified_email' => true, 'onboarded' => false, 'step' => 'welcome'],
            ]),
        ]);

        Native::test(JoinVerify::class, data: ['email' => 'mika@koma.example', 'sent' => true])
            ->input('code', '123 456')
            ->press('verify')
            ->assertReplacedWith('/welcome');

        $this->assertSame('koma_setup', $this->tokens->get());
        $this->assertSame('welcome', session('koma.setup'));
        Http::assertSent(fn (Request $request) => $request['code'] === '123456' && $request['device_name'] === 'Koma mobile');
    }

    public function test_a_wrong_code_is_shown_under_the_code_and_a_new_one_is_sent_only_when_asked(): void
    {
        Http::fake([
            'api.koma.example/api/v1/accounts/verification' => Http::response(['message' => 'Invalid.', 'errors' => ['code' => ['That code is wrong or has expired.']]], 422),
            'api.koma.example/api/v1/accounts/verification/resend' => Http::response(['message' => 'If that address is waiting, a new code is on its way.'], 202),
        ]);

        $screen = Native::test(JoinVerify::class, data: ['email' => 'mika@koma.example'])
            ->input('code', '000000')
            ->press('verify')
            ->assertSet('fieldErrors.code.0', 'That code is wrong or has expired.')
            ->assertNoNavigation();
        Http::assertSentCount(1);

        $screen->press('resend')->assertSet('status', 'If that address is waiting, a new code is on its way.');
        Http::assertSentCount(2);
        $this->assertNull($this->tokens->get());
    }

    public function test_a_429_on_codes_waits_for_its_own_bucket_only(): void
    {
        Http::fake([
            'api.koma.example/api/v1/accounts/verification' => Http::response(['message' => 'Too many.'], 429, ['Retry-After' => '40']),
            'api.koma.example/api/v1/accounts/verification/resend' => Http::response(['message' => 'Sent.'], 202),
        ]);

        $screen = Native::test(JoinVerify::class, data: ['email' => 'mika@koma.example'])
            ->input('code', '111111')->press('verify')
            ->input('code', '222222')->press('verify')
            ->assertNativeCalled('Dialog.Toast');
        Http::assertSentCount(1);

        $screen->press('resend')->assertSet('status', 'Sent.');
        Http::assertSentCount(2);
    }

    public function test_forgot_password_says_the_same_thing_for_any_address(): void
    {
        Http::fake([
            'api.koma.example/api/v1/password-reset-links' => Http::response(['message' => 'If that address has an account, a link is on its way.'], 202),
        ]);

        Native::visit('/forgot')->press('send')->assertSet('fieldErrors.email.0', 'Enter the email you sign in with.');
        Http::assertNothingSent();

        Native::visit('/forgot')->input('email', 'nobody@koma.example')->press('send')
            ->assertSet('sent', 'If that address has an account, a link is on its way.')
            ->assertSee('Send it again');
    }

    public function test_the_reset_link_sets_a_new_password_and_signs_in_again(): void
    {
        Http::fake([
            'api.koma.example/api/v1/password-resets' => Http::response(['message' => 'Your password has been reset. Sign in with the new one.']),
        ]);

        Native::visit('/reset/abcdefghijklmnop1234')
            ->input('email', 'mika@koma.example')->input('password', 'a-new-password')
            ->press('reset')
            ->assertSet('password', '')
            ->assertReplacedWith('/login');

        Http::assertSent(fn (Request $request) => $request['token'] === 'abcdefghijklmnop1234' && $request['password_confirmation'] === 'a-new-password');
    }

    public function test_an_expired_reset_link_says_so_under_email_and_offers_a_new_one(): void
    {
        Http::fake([
            'api.koma.example/api/v1/password-resets' => Http::response(['message' => 'Invalid.', 'errors' => ['token' => ['This reset link has expired.']]], 422),
        ]);

        Native::visit('/reset/abcdefghijklmnop1234')
            ->input('email', 'mika@koma.example')->input('password', 'a-new-password')
            ->press('reset')
            ->assertSet('fieldErrors.email.0', 'This reset link has expired.')
            ->press('forgot')
            ->assertReplacedWith('/forgot');
    }

    public function test_a_malformed_reset_token_never_reaches_the_screen(): void
    {
        Native::visit('/reset/short')->assertSee('Not in this app');
    }

    public function test_the_welcome_steps_save_the_profile_then_trade_the_setup_token_for_a_full_one(): void
    {
        $this->settingUp();
        Http::fake([
            'api.koma.example/api/v1/me/setup' => Http::response($this->apiSetup()),
            'api.koma.example/api/v1/me/onboarding/profile' => Http::response(['profile' => $this->apiProfile(['handle' => 'mika_h'])]),
            'api.koma.example/api/v1/me/onboarding/interests' => Http::response([
                'user' => $this->apiMe(['handle' => 'mika_h']),
                'setup' => ['verified_email' => true, 'onboarded' => true, 'step' => 'done'],
                'token' => 'koma_full',
            ]),
        ]);

        Native::test(Welcome::class, data: ['name' => 'Mika', 'handle' => 'mika'])
            ->assertSet('step', 'profile')
            ->assertSet('name', 'Mika')
            ->input('handle', 'mika_h')
            ->input('bio', 'مرحبا — 推しは星野です 🌟')
            ->press('save-profile')
            ->assertSet('fieldErrors', [])
            ->assertSet('step', 'interests')
            ->call('toggleGenre', 1)
            ->call('toggleGenre', 99)
            ->press('finish')
            ->assertReplacedWith('/')
            ->assertNativeCalled('Device.Vibrate');

        $this->assertSame('koma_full', $this->tokens->get());
        $this->assertNull(session('koma.setup'));
        $this->assertSame('mika_h', session('koma.handle'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/interests') && $request['genres'] === ['Mecha']);
    }

    public function test_an_older_account_proves_its_email_first_inside_the_welcome_steps(): void
    {
        $this->settingUp();
        Http::fake([
            'api.koma.example/api/v1/me/setup' => Http::response($this->apiSetup(['verified_email' => false])),
            'api.koma.example/api/v1/me/verification' => Http::response([
                'setup' => ['verified_email' => true, 'onboarded' => false, 'step' => 'welcome'],
                'email' => 'mika@koma.example',
                'token' => null,
            ]),
        ]);

        Native::test(Welcome::class)
            ->assertSet('step', 'verify')
            ->input('code', '12')->press('verify')
            ->assertSet('fieldErrors.code.0', 'Enter the six-digit code from the email.')
            ->input('code', '123456')->press('verify')
            ->assertSet('step', 'profile');

        $this->assertSame('koma_setup', $this->tokens->get());
    }

    public function test_a_setup_token_opens_only_the_welcome_steps(): void
    {
        $this->settingUp();

        $redirect = app(RequireSignIn::class)->handle(HttpRequest::create('/me'), fn () => response('passed'));
        $this->assertStringEndsWith('/welcome', $redirect->headers->get('Location'));

        $this->assertSame('passed', app(RequireSetup::class)->handle(HttpRequest::create('/welcome'), fn () => response('passed'))->getContent());

        // With a full token the welcome steps are done: Home instead.
        session()->forget('koma.setup');
        $redirect = app(RequireSetup::class)->handle(HttpRequest::create('/welcome'), fn () => response('passed'));
        $this->assertSame(route('home'), $redirect->headers->get('Location'));
    }

    public function test_an_expired_setup_token_goes_back_to_sign_in(): void
    {
        $this->settingUp();
        Http::fake(['api.koma.example/api/v1/me/setup' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        Native::test(Welcome::class)->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
        $this->assertNull(session('koma.setup'));
    }

    public function test_setup_finished_on_the_website_signs_in_again(): void
    {
        $this->settingUp();
        Http::fake([
            'api.koma.example/api/v1/me/setup' => Http::response($this->apiSetup(['onboarded' => true, 'step' => 'done'])),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
        ]);

        Native::test(Welcome::class)->assertReplacedWith('/login');

        $this->assertNull($this->tokens->get());
    }

    private function settingUp(): void
    {
        $this->signIn('koma_setup');
        session()->put('koma.setup', 'welcome');
    }

    /** @return array<string, mixed> */
    private function apiSetup(array $setup = []): array
    {
        return [
            'setup' => ['verified_email' => true, 'onboarded' => false, 'step' => 'welcome', ...$setup],
            'email' => 'mika@koma.example',
            'pending_email' => null,
            'genres' => ['Action', 'Mecha', 'Slice of life'],
        ];
    }
}
