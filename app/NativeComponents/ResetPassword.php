<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Sets a new password from the emailed link (/reset/{token}). The token in the path goes only
 * to the API, never into a log or a toast. Every phone and browser is signed out afterwards,
 * so the fan signs in again with the new password.
 */
class ResetPassword extends Screen
{
    public string $email = '';

    public string $password = '';

    public function mount(): void
    {
        //
    }

    public function reset(): void
    {
        $form = ['email' => trim($this->email), 'password' => $this->password];
        $validator = Validator::make($form, [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $message = $this->act(fn () => $this->koma()->resetPassword((string) $this->param('token'), $form['email'], $form['password']));
        $this->password = '';

        if ($message === null) {
            // An expired or used link is a 422 on email or token; say so where the fan can act.
            if (isset($this->fieldErrors['token'])) {
                $this->fieldErrors['email'] = $this->fieldErrors['token'];
            }

            return;
        }

        $this->haptic();
        $this->replace('/login', ['status' => $message]);
    }

    public function forgot(): void
    {
        $this->replace('/forgot', ['email' => trim($this->email)]);
    }

    protected function guardedByLock(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view('native.reset-password');
    }
}
