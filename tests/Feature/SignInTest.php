<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireSignIn;
use App\NativeComponents\Login;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class SignInTest extends TestCase
{
    public function test_guests_see_the_sign_in_screen(): void
    {
        Native::visit('/login')
            ->assertScreen(Login::class)
            ->assertSee('Sign in')
            ->assertSee('Server https://api.koma.example');
    }

    public function test_a_successful_sign_in_stores_the_token_and_opens_home(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response(['token' => 'koma_fresh', 'user' => $this->apiMe()]),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSet('fieldErrors', [])
            ->assertReplacedWith('/');

        $this->assertSame('koma_fresh', $this->tokens->get());
        $this->assertSame('mika', session('koma.handle'));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/tokens'
            && $request->data() === [
                'email' => 'mika@koma.example',
                'password' => 'secret-password',
                'device_name' => 'Koma mobile',
            ]);
    }

    public function test_after_signing_in_a_guest_lands_where_they_were_going(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response(['token' => 'koma_fresh', 'user' => $this->apiMe()]),
        ]);

        // What NativePHP does when a guest opens Series: the guard sends them to sign in.
        $redirect = app(RequireSignIn::class)->handle(HttpRequest::create('/series'), fn () => response('passed'));
        $this->assertStringEndsWith('/login', $redirect->headers->get('Location'));

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertReplacedWith('/series');
    }

    public function test_only_a_screen_in_the_app_counts_as_where_they_were_going(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response(['token' => 'koma_fresh', 'user' => $this->apiMe()]),
        ]);

        session()->put('url.intended', 'https://elsewhere.example/phish');

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertReplacedWith('/');
    }

    public function test_a_422_shows_the_api_field_errors(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response([
                'message' => 'These credentials do not match our records.',
                'errors' => ['email' => ['These credentials do not match our records.']],
            ], 422),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'wrong')
            ->press('sign-in')
            ->assertSee('These credentials do not match our records.')
            ->assertNoNavigation();

        $this->assertNull($this->tokens->get());
    }

    public function test_api_errors_for_fields_the_form_does_not_have_are_shown_under_email(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response([
                'message' => 'The given data was invalid.',
                'errors' => ['device_name' => ['The device name is too long.']],
            ], 422),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSet('fieldErrors', ['email' => ['The device name is too long.']]);
    }

    public function test_two_step_sign_in_asks_for_the_code_then_signs_in_with_it(): void
    {
        Http::fake(fn (Request $request) => ($request['code'] ?? null) === '123456'
            ? Http::response(['token' => 'koma_two_step', 'user' => $this->apiMe(['two_factor' => true])])
            : Http::response([
                'message' => 'Enter the code from your authenticator app.',
                'errors' => ['code' => ['Enter the code from your authenticator app.']],
            ], 422));

        $screen = $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->assertDontSee('Authenticator code')
            ->press('sign-in')
            ->assertSet('askForCode', true)
            ->assertSet('fieldErrors', [])
            ->assertSee('Authenticator code')
            ->assertSee('Enter the six-digit code from your authenticator app.')
            ->assertNoNavigation();
        $this->assertNull($this->tokens->get());

        $screen->input('code', '000000')
            ->press('sign-in')
            ->assertSee('Enter the code from your authenticator app.')
            ->assertNoNavigation();
        $this->assertNull($this->tokens->get());

        $screen->input('code', '123456')
            ->press('sign-in')
            ->assertReplacedWith('/');
        $this->assertSame('koma_two_step', $this->tokens->get());

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => ! array_key_exists('code', $request->data()));
    }

    public function test_an_account_still_in_its_welcome_steps_is_sent_to_the_website_and_its_token_revoked(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response([
                'token' => 'koma_setup',
                'user' => $this->apiMe(),
                'setup' => ['verified_email' => true, 'onboarded' => false, 'step' => 'welcome'],
            ]),
            'api.koma.example/api/v1/tokens/current' => Http::response(null, 204),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSet('fieldErrors', [])
            ->assertSee('Your account is almost ready. Finish setting it up on the website, then sign in here.')
            ->assertSee('https://koma.example/welcome')
            ->assertNoNavigation();

        // Not kept as a sign-in, so Home can't bounce the fan back here, and not left live.
        $this->assertNull($this->tokens->get());
        $this->assertNull(session('koma.handle'));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/tokens/current'
            && $request->header('Authorization') === ['Bearer koma_setup']);
        Http::assertSentCount(2);
    }

    public function test_an_account_that_is_set_up_signs_in_as_usual(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response([
                'token' => 'koma_full',
                'user' => $this->apiMe(),
                'setup' => ['verified_email' => true, 'onboarded' => true, 'step' => 'done'],
            ]),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSet('finishOnWeb', null)
            ->assertReplacedWith('/');

        $this->assertSame('koma_full', $this->tokens->get());
    }

    public function test_an_unverified_account_is_told_to_check_its_email_and_nothing_is_retried(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response([
                'message' => 'Verify your email first: we sent you a new code.',
                'setup' => ['verified_email' => false, 'onboarded' => false, 'step' => 'verify'],
            ], 403),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSet('fieldErrors', [])
            ->assertSee('Verify your email first: we sent you a new code. Check your email, then enter the code on the website and sign in here.')
            ->assertSee('https://koma.example/verify')
            ->assertDontSee("didn't expect")
            ->assertNoNavigation();

        $this->assertNull($this->tokens->get());
        // One request, so one code: the app never asks again on its own.
        Http::assertSentCount(1);
    }

    public function test_too_many_attempts_says_how_long_to_wait(): void
    {
        Http::fake([
            'api.koma.example/api/v1/tokens' => Http::response(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '42']),
        ]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSee('Too many tries. Wait 42 seconds and try again.');
    }

    public function test_an_unreachable_server_is_reported_on_the_form(): void
    {
        Http::fake(['api.koma.example/*' => Http::failedConnection()]);

        $this->fill(Native::visit('/login'), 'mika@koma.example', 'secret-password')
            ->press('sign-in')
            ->assertSee("Can't reach Koma's server. Check your connection and try again.");

        $this->assertNull($this->tokens->get());
    }

    public function test_the_form_is_checked_before_calling_the_api(): void
    {
        Http::fake();

        $screen = $this->fill(Native::visit('/login'), 'not-an-email', '')->press('sign-in');

        $this->assertArrayHasKey('email', $screen->get('fieldErrors'));
        $this->assertArrayHasKey('password', $screen->get('fieldErrors'));
        Http::assertNothingSent();
    }

    public function test_the_status_from_the_screen_before_is_shown(): void
    {
        Native::test(Login::class, data: ['status' => 'Signed out. See you soon!'])
            ->assertSee('Signed out. See you soon!');
    }

    private function fill(TestableComponent $screen, string $email, string $password): TestableComponent
    {
        return $screen->input('email', $email)->input('password', $password);
    }
}
