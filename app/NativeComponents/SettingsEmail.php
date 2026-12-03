<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Change the sign-in email. The new address waits as pending until the code sent to it comes
 * back; the account stays on the old one meanwhile. Every other phone and browser is signed out
 * when the change is asked for, and this phone stays signed in.
 */
class SettingsEmail extends Screen
{
    public ?string $email = null;

    public ?string $pendingEmail = null;

    public string $newEmail = '';

    public string $password = '';

    public string $code = '';

    public function mount(): void
    {
        $setup = $this->load(fn () => $this->koma()->setup());

        if ($setup !== null) {
            $this->email = $setup['email'];
            $this->pendingEmail = $setup['pending_email'];
        }
    }

    public function navTitle(): string
    {
        return 'Email';
    }

    public function change(): void
    {
        $form = ['email' => trim($this->newEmail), 'password' => $this->password];
        $validator = Validator::make($form, ['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string']]);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $result = $this->act(fn () => $this->koma()->changeEmail($form['email'], $form['password']));
        $this->password = '';

        if ($result === null) {
            return;
        }

        $this->email = $result['email'] ?? $this->email;
        $this->pendingEmail = $result['pending_email'];
        $this->newEmail = '';
        $this->say('Check the new address for a code. Your other devices have been signed out.');
    }

    public function verify(): void
    {
        $code = preg_replace('/\s+/', '', $this->code) ?? '';

        if (strlen($code) < 6 || strlen($code) > 10) {
            $this->fieldErrors = ['code' => ['Enter the six-digit code sent to the new address.']];

            return;
        }

        $result = $this->act(fn () => $this->koma()->verifyEmail($code));

        if ($result === null) {
            return;
        }

        $this->code = '';
        $this->email = $result['email'] ?? $this->pendingEmail;
        $this->pendingEmail = null;
        $this->haptic();
        $this->say('Your email is changed.');

        // Only a setup token is ever swapped here, but take a token if the API sends one.
        if ($result['token'] !== null) {
            $this->swapToken($result['token']);
        }
    }

    public function resend(): void
    {
        $message = $this->act(fn () => $this->koma()->resendEmailCode());

        if ($message !== null) {
            $this->say($message);
        }
    }

    public function render(): View
    {
        return view('native.settings-email');
    }
}
