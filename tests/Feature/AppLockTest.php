<?php

namespace Tests\Feature;

use App\Http\Middleware\RedirectIfSignedIn;
use App\Http\Middleware\RequireSignIn;
use App\Http\Middleware\RequireUnlock;
use App\NativeComponents\Locked;
use App\Services\AppLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class AppLockTest extends TestCase
{
    public function test_turning_the_lock_on_asks_for_the_face_or_finger_first(): void
    {
        $this->fakeMe();

        $screen = $this->signIn()->visitMe()
            ->assertSee('App lock')
            ->tap('Turn on')
            ->assertSet('asking', true)
            ->assertSet('lockOn', false);

        $this->assertFalse(app(AppLock::class)->enabled());

        $screen->emitNative(Completed::class, ['success' => true])
            ->assertSet('lockOn', true)
            ->assertSee('Face ID or fingerprint')
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'Koma is locked when you step away for 10 minutes.');

        $this->assertTrue(app(AppLock::class)->enabled());
        $this->assertFalse(app(AppLock::class)->locked());
    }

    public function test_a_face_or_finger_that_does_not_match_leaves_the_lock_off(): void
    {
        $this->fakeMe();

        $this->signIn()->visitMe()
            ->tap('Turn on')
            ->emitNative(Completed::class, ['success' => false])
            ->assertSet('asking', false)
            ->assertSet('lockOn', false);

        $this->assertFalse(app(AppLock::class)->enabled());
    }

    public function test_a_biometric_answer_nobody_asked_for_changes_nothing(): void
    {
        $this->fakeMe();

        $this->signIn()->visitMe()
            ->emitNative(Completed::class, ['success' => true])
            ->assertSet('lockOn', false);

        $this->assertFalse(app(AppLock::class)->enabled());
    }

    public function test_turning_the_lock_off(): void
    {
        $this->fakeMe();
        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);

        $screen = $this->visitMe()
            ->assertSee('Turn off')
            ->tap('Turn off')
            ->assertSet('asking', true)
            ->assertSet('lockOn', true);

        // Whoever holds an unlocked phone still needs the fan's face or finger to switch it off.
        $this->assertTrue(app(AppLock::class)->enabled());

        $screen->emitNative(Completed::class, ['success' => true])
            ->assertSet('lockOn', false)
            ->assertNativeCalled('Dialog.Toast', fn (array $payload) => $payload['message'] === 'The app lock is off.');

        $this->assertFalse(app(AppLock::class)->enabled());
    }

    public function test_a_face_or_finger_that_does_not_match_leaves_the_lock_on(): void
    {
        $this->fakeMe();
        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);

        $this->visitMe()
            ->tap('Turn off')
            ->emitNative(Completed::class, ['success' => false])
            ->assertSet('asking', false)
            ->assertSet('lockOn', true);

        $this->assertTrue(app(AppLock::class)->enabled());
    }

    public function test_a_screen_left_open_for_ten_minutes_locks_before_its_next_press(): void
    {
        $this->fakeMe();
        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);

        $turnOff = $this->visitMe()->assertSee('Turn off');
        $signOut = $this->visitMe();

        $this->travel(AppLock::IDLE + 1)->seconds();

        $turnOff->tap('Turn off')
            ->assertReplacedWith('/locked')
            ->assertSet('asking', false);
        $signOut->call('signOut')->assertReplacedWith('/locked');

        $this->assertTrue(app(AppLock::class)->enabled());
        $this->assertNotNull($this->tokens->get());
    }

    public function test_using_a_screen_keeps_the_app_unlocked(): void
    {
        $this->fakeMe();
        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);

        $screen = $this->visitMe();

        $this->travel(AppLock::IDLE - 60)->seconds();
        $screen->call('retry');
        $this->travel(AppLock::IDLE - 60)->seconds();

        $this->assertFalse(app(AppLock::class)->locked());
    }

    public function test_the_lock_screen_asks_at_once_and_carries_on_where_the_fan_was_going(): void
    {
        $this->signIn();
        app(AppLock::class)->enable();
        app(AppLock::class)->relock();
        session()->put('url.intended', '/series');

        Native::visit('/locked')
            ->assertScreen(Locked::class)
            ->assertSee('Koma is locked')
            ->assertSet('asking', true)
            ->assertNoNavigation()
            ->emitNative(Completed::class, ['success' => true])
            ->assertReplacedWith('/series');

        $this->assertFalse(app(AppLock::class)->locked());
    }

    public function test_a_failed_unlock_stays_locked_and_offers_to_try_again(): void
    {
        $this->signIn();
        app(AppLock::class)->enable();
        app(AppLock::class)->relock();

        Native::visit('/locked')
            ->emitNative(Completed::class, ['success' => false])
            ->assertSee("That didn't match. Try again.")
            ->assertSee('Unlock')
            ->assertNoNavigation()
            // A second answer without a new prompt doesn't count.
            ->emitNative(Completed::class, ['success' => true])
            ->assertNoNavigation();

        $this->assertTrue(app(AppLock::class)->locked());
    }

    public function test_the_lock_screen_steps_aside_when_nothing_is_locked(): void
    {
        $this->signIn();

        Native::visit('/locked')->assertReplacedWith('/');
    }

    public function test_the_first_screen_after_launch_asks_for_the_lock(): void
    {
        $this->signIn();
        app(AppLock::class)->enable(); // also marks the fan as just seen

        $response = $this->guard(RequireUnlock::class, '/series');

        $this->assertSame(url('/locked'), $response->headers->get('Location'));
        $this->assertSame('/series', session('url.intended'));
    }

    public function test_later_screens_pass_until_the_fan_steps_away_for_ten_minutes(): void
    {
        $this->signIn();
        app(AppLock::class)->enable();
        app()->instance(RequireUnlock::LAUNCHED, true);

        $this->assertSame('passed', $this->guard(RequireUnlock::class, '/series')->getContent());

        Date::setTestNow(now()->addMinutes(11));

        $this->assertSame(url('/locked'), $this->guard(RequireUnlock::class, '/me')->headers->get('Location'));
    }

    public function test_without_the_lock_screens_always_pass(): void
    {
        $this->assertSame('passed', $this->guard(RequireUnlock::class, '/')->getContent());
    }

    public function test_screens_that_need_an_account_send_guests_to_sign_in(): void
    {
        $this->assertSame(url('/login'), $this->guard(RequireSignIn::class, '/me')->headers->get('Location'));
        $this->assertSame('/me', session('url.intended'));

        $this->signIn();
        $this->assertSame('passed', $this->guard(RequireSignIn::class, '/me')->getContent());
    }

    public function test_signed_in_fans_who_open_sign_in_go_home(): void
    {
        $this->assertSame('passed', $this->guard(RedirectIfSignedIn::class, '/login')->getContent());

        $this->signIn();
        $this->assertSame(url('/'), $this->guard(RedirectIfSignedIn::class, '/login')->headers->get('Location'));
    }

    public function test_opening_a_screen_runs_its_guards(): void
    {
        Native::visit('/series')->assertReplacedWith('/login');
        Native::visit('/me')->assertReplacedWith('/login');
        Native::visit('/locked')->assertReplacedWith('/login');

        $this->signIn();
        Native::visit('/login')->assertReplacedWith('/');

        app(AppLock::class)->enable();
        Native::visit('/me')->assertReplacedWith('/locked');
        Native::visit('/series')->assertReplacedWith('/locked');
    }

    public function test_every_screen_has_its_guards(): void
    {
        $guards = fn (string $name) => Route::getRoutes()->getByName($name)?->gatherMiddleware();

        $this->assertSame(['web', 'signed-out'], $guards('login'));
        $this->assertSame(['web', 'signed-in'], $guards('locked'));
        $this->assertSame(['web', 'unlocked'], $guards('home'));
        $this->assertSame(['web', 'signed-in', 'unlocked'], $guards('series.index'));
        $this->assertSame(['web', 'signed-in', 'unlocked'], $guards('me'));
    }

    private function guard(string $middleware, string $path)
    {
        return app($middleware)->handle(Request::create($path), fn () => response('passed'));
    }

    private function fakeMe(): void
    {
        Http::fake([...$this->noPosts(), 'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile()])]);
    }

    private function visitMe()
    {
        return Native::visit('/me');
    }
}
