<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Change the password. The API revokes every token, this phone's too, and answers with a new
 * one for this phone, which is swapped in at once. A double tap gets 409, so the second request
 * can't revoke the token the first one handed back.
 */
class SettingsPassword extends Screen
{
    public string $current = '';

    public string $password = '';

    public bool $saving = false;

    public function mount(): void
    {
        //
    }

    public function navTitle(): string
    {
        return 'Password';
    }

    public function save(): void
    {
        if ($this->saving) {
            return;
        }

        $form = ['current_password' => $this->current, 'password' => $this->password];
        $validator = Validator::make($form, [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'different:current_password'],
        ], ['password.different' => 'Choose a password you haven’t used here.']);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $this->saving = true;
        $token = $this->act(fn () => $this->koma()->changePassword($form['current_password'], $form['password']));
        $this->saving = false;
        $this->current = $this->password = '';

        if ($token === null || ! $this->swapToken($token)) {
            return;
        }

        $this->haptic();
        $this->say('Password changed. Your other devices and browsers have been signed out.');
        $this->back();
    }

    public function render(): View
    {
        return view('native.settings-password');
    }
}
