<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Asks for a password reset link. The API answers the same for any address, so this screen
 * says the same thing whatever happened. The emailed link opens /reset/{token}, in the app when
 * it's installed (a universal link) and on the website otherwise.
 */
class ForgotPassword extends Screen
{
    public string $email = '';

    public ?string $sent = null;

    public function mount(): void
    {
        $email = $this->data('email');
        $this->email = is_string($email) ? mb_substr($email, 0, 255) : '';
    }

    public function send(): void
    {
        $email = trim($this->email);

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->fieldErrors = ['email' => ['Enter the email you sign in with.']];

            return;
        }

        $this->sent = $this->act(fn () => $this->koma()->sendResetLink($email)) ?? $this->sent;
    }

    public function signIn(): void
    {
        $this->replace('/login');
    }

    protected function guardedByLock(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view('native.forgot-password');
    }
}
