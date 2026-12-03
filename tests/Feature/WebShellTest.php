<?php

namespace Tests\Feature;

use App\NativeComponents\WebShell;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class WebShellTest extends TestCase
{
    public function test_the_app_opens_on_the_native_home_screen(): void
    {
        $this->assertSame('/', config('nativephp.start_url'));
    }

    public function test_the_old_web_view_is_still_reachable_while_screens_move_over(): void
    {
        Native::visit('/shell')
            ->assertScreen(WebShell::class)
            ->assertElement('webview', fn (array $node) => ($node['props']['php'] ?? null) === true
                && ($node['props']['src'] ?? null) === '/'
                && ($node['props']['fullscreen'] ?? null) === true);
    }
}
