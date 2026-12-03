<?php

namespace App\NativeComponents;

use App\Exceptions\Api\Unauthenticated;
use App\Native\Qr;
use App\Native\Screen;
use App\Services\AppLock;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Facades\Dialog;

/**
 * Security: two-step sign-in, recovery codes, the phones signed in and the browsers.
 *
 * The two-step secret and the recovery codes come from the API once. They're shown on this
 * screen and dropped when it closes; nothing writes them to storage or a log. Only this phone
 * can finish a two-step setup it started (another gets 409).
 */
class SettingsSecurity extends Screen
{
    /** @var array{two_factor: bool, recovery_codes_left: int, setup_pending: bool, devices: list<array<string, mixed>>, browsers: list<array<string, mixed>>}|null */
    public ?array $security = null;

    /** The current password, asked for by every change here except signing out one phone. */
    public string $password = '';

    public string $code = '';

    /** @var array{secret: string, otpauth_url: string}|null A two-step setup waiting for its first code. */
    public ?array $setup = null;

    /** @var list<string> Recovery codes, shown once. */
    public array $codes = [];

    /** The phone a "Sign out" alert is asking about, as a position in the devices list. */
    public ?int $confirming = null;

    public function mount(): void
    {
        $this->security = $this->load(fn () => $this->koma()->security()) ?? $this->security;
    }

    public function refresh(): void
    {
        $this->mount();
    }

    /** Back from the background past the lock: the codes and the key go before anything shows. */
    public function onResume(): void
    {
        if (app(AppLock::class)->locked()) {
            $this->unmount();
            $this->lockedOut();
        }
    }

    protected function lockedOut(): bool
    {
        if (parent::lockedOut()) {
            $this->unmount();

            return true;
        }

        return false;
    }

    protected function signedOut(Unauthenticated $e): void
    {
        $this->unmount();
        parent::signedOut($e);
    }

    public function unmount(): void
    {
        $this->setup = null;
        $this->codes = [];
        $this->password = $this->code = '';
    }

    public function navTitle(): string
    {
        return 'Security';
    }

    public function startTwoFactor(): void
    {
        if (! $this->passwordGiven()) {
            return;
        }

        $setup = $this->act(fn () => $this->koma()->startTwoFactor($this->password));
        $this->password = '';

        if ($setup !== null) {
            $this->setup = $setup;
            $this->codes = [];
        }
    }

    public function confirmTwoFactor(): void
    {
        $code = preg_replace('/\s+/', '', $this->code) ?? '';

        if (strlen($code) < 6) {
            $this->fieldErrors = ['code' => ['Enter the six-digit code your authenticator shows.']];

            return;
        }

        $codes = $this->act(fn () => $this->koma()->confirmTwoFactor($code));

        if ($codes === null) {
            return;
        }

        $this->code = '';
        $this->setup = null;
        $this->codes = $codes;
        $this->haptic();
        $this->refresh();
    }

    public function cancelSetup(): void
    {
        $this->setup = null;
        $this->code = '';
    }

    public function disableTwoFactor(): void
    {
        if (! $this->passwordGiven()) {
            return;
        }

        $done = $this->act(fn () => $this->koma()->disableTwoFactor($this->password) ?? true);
        $this->password = '';

        if ($done) {
            $this->codes = [];
            $this->say('Two-step sign-in is off.');
            $this->refresh();
        }
    }

    public function newCodes(): void
    {
        if (! $this->passwordGiven()) {
            return;
        }

        $codes = $this->act(fn () => $this->koma()->newRecoveryCodes($this->password));
        $this->password = '';

        if ($codes !== null) {
            $this->codes = $codes;
            $this->refresh();
        }
    }

    /** "Sign out" on a phone: confirm first, naming it. */
    public function askSignOutDevice(int $index): void
    {
        $device = $this->security['devices'][$index] ?? null;

        if (! is_array($device) || ! empty($device['current'])) {
            return;
        }

        $this->confirming = $index;
        Dialog::alert('Sign out this phone?', 'Koma on “'.$device['name'].'” will need to sign in again.', [
            ['label' => 'Cancel', 'style' => 'cancel'],
            ['label' => 'Sign out', 'style' => 'destructive'],
        ])->id('sign-out-device');
    }

    #[On(ButtonPressed::class)]
    public function answered(string $label, ?string $id = null): void
    {
        if ($id !== 'sign-out-device' || $this->confirming === null) {
            return;
        }

        if ($label !== 'Sign out') {
            $this->confirming = null;

            return;
        }

        $this->signOutDevice($this->confirming);
        $this->confirming = null;
    }

    public function signOutDevice(int $index): void
    {
        $id = $this->security['devices'][$index]['id'] ?? null;

        if (! is_int($id) || ! empty($this->security['devices'][$index]['current'])) {
            return;
        }

        if ($this->act(fn () => $this->koma()->signOutDevice($id) ?? true)) {
            $this->say('Signed out.');
            $this->refresh();
        }
    }

    public function signOutBrowsers(): void
    {
        if (! $this->passwordGiven()) {
            return;
        }

        $done = $this->act(fn () => $this->koma()->signOutBrowsers($this->password) ?? true);
        $this->password = '';

        if ($done) {
            $this->say('Every browser is signed out.');
            $this->refresh();
        }
    }

    public function render(): View
    {
        $qr = $this->setup !== null ? Qr::rows($this->setup['otpauth_url']) : [];

        return view('native.settings-security', ['qr' => $qr, 'modules' => Qr::width($qr)]);
    }

    private function passwordGiven(): bool
    {
        if ($this->password === '') {
            $this->fieldErrors = ['password' => ['Enter your current password first.']];

            return false;
        }

        return true;
    }
}
