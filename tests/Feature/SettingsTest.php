<?php

namespace Tests\Feature;

use App\NativeComponents\SettingsEmail;
use App\NativeComponents\SettingsPassword;
use App\NativeComponents\SettingsProfile;
use App\NativeComponents\SettingsSecurity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_me_opens_settings_and_settings_lists_every_page(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile(['handle' => 'mika'])]),
            'api.koma.example/api/v1/*' => Http::response(['data' => [], 'next' => null]),
        ]);

        Native::visit('/me')->call('openSettings')->assertNavigatedTo('/me/settings');

        Native::visit('/me/settings')
            ->assertSee('Profile')->assertSee('Security')->assertSee('Appearance')
            ->call('open', 3)->assertNavigatedTo('/me/settings/security');
    }

    public function test_the_profile_form_saves_and_keeps_a_draft_when_offline(): void
    {
        Http::fakeSequence('api.koma.example/api/v1/me/profile')
            ->pushFailedConnection()
            ->push(['profile' => $this->apiProfile(['handle' => 'mika', 'name' => 'ミカ'])]);
        Http::fake(['api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile(['handle' => 'mika'])])]);

        $screen = Native::test(SettingsProfile::class)
            ->assertSet('name', 'Hikari Sato')
            ->assertSet('links', 'https://hikari.example')
            ->input('name', 'ミカ')
            ->press('save')
            ->assertNativeCalled('Dialog.Toast');

        // The edit survives: opening the screen again shows the draft, not the API's copy.
        Native::test(SettingsProfile::class)->assertSet('name', 'ミカ');

        $screen->press('save')->assertSet('fieldErrors', [])->assertNativeCalled('Device.Vibrate');
        Native::test(SettingsProfile::class)->assertSet('name', 'Hikari Sato');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/me/profile' && $request->isMultipart());
    }

    public function test_a_taken_handle_is_shown_under_the_handle(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me' => Http::response(['me' => $this->apiMe(), 'profile' => $this->apiProfile(['handle' => 'mika'])]),
            'api.koma.example/api/v1/me/profile' => Http::response(['message' => 'Invalid.', 'errors' => ['handle' => ['That handle is taken.']]], 422),
        ]);

        Native::test(SettingsProfile::class)->input('handle', 'hikari')->press('save')
            ->assertSet('fieldErrors.handle.0', 'That handle is taken.');
    }

    public function test_a_new_email_waits_for_its_code(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/setup' => Http::response(['setup' => ['verified_email' => true, 'onboarded' => true, 'step' => 'done'], 'email' => 'mika@koma.example', 'pending_email' => null, 'genres' => []]),
            'api.koma.example/api/v1/me/email' => Http::response(['email' => 'mika@koma.example', 'pending_email' => 'new@koma.example', 'setup' => []]),
            'api.koma.example/api/v1/me/verification' => Http::response(['setup' => ['verified_email' => true, 'onboarded' => true, 'step' => 'done'], 'email' => 'new@koma.example', 'token' => null]),
        ]);

        Native::test(SettingsEmail::class)
            ->assertSee('mika@koma.example')
            ->input('newEmail', 'new@koma.example')->input('password', 'secret-password')
            ->press('change')
            ->assertSet('password', '')
            ->assertSet('pendingEmail', 'new@koma.example')
            ->input('code', '123456')->press('verify')
            ->assertSet('email', 'new@koma.example')
            ->assertSet('pendingEmail', null);

        $this->assertSame('koma_test-token', $this->tokens->get());
    }

    public function test_a_new_password_swaps_in_the_new_token(): void
    {
        Http::fake(['api.koma.example/api/v1/me/password' => Http::response(['token' => 'koma_after'])]);

        Native::test(SettingsPassword::class)
            ->input('current', 'old-password')->input('password', 'a-new-password')
            ->press('save')
            ->assertSet('current', '')
            ->assertSet('password', '')
            ->assertWentBack();

        $this->assertSame('koma_after', $this->tokens->get());
        Http::assertSent(fn (Request $request) => $request['current_password'] === 'old-password' && $request['password_confirmation'] === 'a-new-password');
    }

    public function test_a_double_tap_on_the_password_says_so_and_keeps_the_token(): void
    {
        Http::fake(['api.koma.example/api/v1/me/password' => Http::response(null, 409)]);

        Native::test(SettingsPassword::class)
            ->input('current', 'old-password')->input('password', 'a-new-password')
            ->press('save')
            ->assertNativeCalled('Dialog.Toast')
            ->assertNoNavigation();

        $this->assertSame('koma_test-token', $this->tokens->get());
    }

    public function test_two_step_setup_shows_the_key_once_then_the_recovery_codes_once(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/security' => Http::response($this->apiSecurity()),
            'api.koma.example/api/v1/me/two-factor' => Http::response(['secret' => 'JBSWY3DPEHPK3PXP', 'otpauth_url' => 'otpauth://totp/Koma:mika?secret=JBSWY3DPEHPK3PXP&issuer=Koma', 'qr_svg' => '<svg/>'], 201),
            'api.koma.example/api/v1/me/two-factor/confirmation' => Http::response(['recovery_codes' => ['aaaa-bbbb', 'cccc-dddd']]),
        ]);

        $screen = Native::test(SettingsSecurity::class)
            ->press('start-two-factor')
            ->assertSet('fieldErrors.password.0', 'Enter your current password first.')
            ->input('password', 'secret-password')
            ->press('start-two-factor')
            ->assertSet('password', '')
            ->assertSee('JBSW Y3DP EHPK 3PXP')
            ->input('code', '123456')
            ->press('confirm-two-factor')
            ->assertSet('setup', null)
            ->assertSee('aaaa-bbbb');

        // Leaving the screen forgets them.
        $screen->call('unmount')->assertSet('codes', [])->assertDontSee('aaaa-bbbb');
    }

    public function test_signing_out_another_phone_asks_first_and_never_this_one(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/security' => Http::response($this->apiSecurity()),
            'api.koma.example/api/v1/me/devices/41' => Http::response(null, 204),
        ]);

        Native::test(SettingsSecurity::class)
            ->assertSee('This phone')
            ->call('askSignOutDevice', 0)
            ->assertSet('confirming', null)
            ->call('askSignOutDevice', 1)
            ->assertSet('confirming', 1)
            ->emitNative(ButtonPressed::class, ['label' => 'Sign out', 'id' => 'sign-out-device'])
            ->assertSet('confirming', null);

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/me/devices/41'));
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/me/devices/40'));
    }

    public function test_a_429_on_account_changes_leaves_reading_alone(): void
    {
        Http::fake([
            'api.koma.example/api/v1/me/security' => Http::response($this->apiSecurity()),
            'api.koma.example/api/v1/me/browser-sessions' => Http::response(null, 429, ['Retry-After' => '600']),
        ]);

        Native::test(SettingsSecurity::class)
            ->input('password', 'secret-password')->press('sign-out-browsers')
            ->input('password', 'secret-password')->press('sign-out-browsers')
            ->call('refresh')
            ->assertSet('failure', null);

        Http::assertSentCount(3); // the load, one refused write, the refresh: the second write never left the phone
    }

    /** @return array<string, mixed> */
    private function apiSecurity(): array
    {
        return [
            'two_factor' => false,
            'recovery_codes_left' => 0,
            'setup_pending' => false,
            'devices' => [
                ['id' => 40, 'name' => 'Koma for iOS', 'last_used' => now()->toIso8601String(), 'current' => true],
                ['id' => 41, 'name' => 'Koma for Android', 'last_used' => now()->subDay()->toIso8601String(), 'current' => false],
            ],
            'browsers' => [['ip_address' => null, 'user_agent' => 'Safari', 'last_active' => 'now', 'current' => false]],
        ];
    }
}
