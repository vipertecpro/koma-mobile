<?php

namespace Tests\Feature;

use App\NativeComponents\NotFound;
use Illuminate\Support\Facades\Route;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

/**
 * NativePHP runs a screen's middleware on every navigation, on the device; the screen tests mount
 * screens directly. So this checks the guards themselves are on every screen that needs them.
 */
class RoutesTest extends TestCase
{
    /** Screens anyone may open: sign in, Home (which greets guests too), and the not-found screen. */
    private const OPEN = ['login', 'locked', 'home', 'missing'];

    /** Screens for before there is a token: joining, the emailed code, and resetting a password. */
    private const GUEST = ['join', 'join.verify', 'forgot', 'reset'];

    /** Screens a setup token opens, and nothing else. */
    private const SETUP = ['welcome'];

    public function test_the_app_opens_on_the_native_home_screen(): void
    {
        $this->assertSame('/', config('nativephp.start_url'));
    }

    public function test_every_other_screen_needs_an_account_and_an_unlocked_app(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();

            // Route::native() registers each screen as a named GET route with a closure action.
            if (! is_string($name) || in_array($name, [...self::OPEN, ...self::GUEST, ...self::SETUP], true) || str_starts_with($name, 'storage.') || $route->getActionName() !== 'Closure' || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $this->assertContains('signed-in', $middleware, "{$name} needs signed-in");
            $this->assertContains('unlocked', $middleware, "{$name} needs unlocked");
            $checked++;
        }

        $this->assertGreaterThanOrEqual(5, $checked);
    }

    public function test_screens_before_signing_in_send_a_signed_in_fan_home_and_setup_needs_a_setup_token(): void
    {
        foreach (self::GUEST as $name) {
            $this->assertContains('signed-out', Route::getRoutes()->getByName($name)->gatherMiddleware(), "{$name} needs signed-out");
        }

        foreach (self::SETUP as $name) {
            $this->assertContains('in-setup', Route::getRoutes()->getByName($name)->gatherMiddleware(), "{$name} needs in-setup");
        }
    }

    public function test_a_path_the_app_has_no_screen_for_says_so(): void
    {
        Native::visit('/settings/two-step')
            ->assertScreen(NotFound::class)
            ->assertSee('Not in this app')
            ->tap('Go to Home')
            ->assertReplacedWith('/');
    }
}
