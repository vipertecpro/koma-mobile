<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * The six-digit code emailed when a fan joins, or when they sign in before proving their email
 * (the API sends a fresh one then). The right code gets the phone its first token: a setup token
 * that opens the welcome steps, or a full one when they're already done.
 *
 * The screen never asks for a code by itself: every request sends an email, and the account
 * allows ten a day. "Send a new code" is the fan's choice.
 */
class JoinVerify extends Screen
{
    public string $email = '';

    public string $code = '';

    /** A line saying a code was sent, from the screen before or after "Send a new code". */
    public ?string $status = null;

    public function mount(): void
    {
        $email = $this->data('email');
        $this->email = is_string($email) ? mb_substr(trim($email), 0, 255) : '';

        $message = $this->data('message');
        $this->status = is_string($message) && $message !== ''
            ? $message
            : ($this->data('sent') ? 'We sent a six-digit code to your email. It lasts an hour.' : null);
    }

    public function verify(): void
    {
        $form = ['email' => trim($this->email), 'code' => preg_replace('/\s+/', '', $this->code) ?? ''];
        $validator = Validator::make($form, [
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'min:6', 'max:12'],
        ]);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $issued = $this->act(fn () => $this->koma()->verifyJoin($form['email'], $form['code'], $this->deviceName()));

        if ($issued === null) {
            return;
        }

        if (! $this->holdToken($issued['token'], $issued['user']['handle'] ?? null, $issued['step'])) {
            $this->fieldErrors = ['code' => ["This device couldn't save your sign-in. Try again."]];

            return;
        }

        $this->code = '';
        $this->haptic();

        $this->replace($issued['step'] === 'done' ? $this->pullIntended('/') : '/welcome', [
            'name' => $issued['user']['name'] ?? null,
            'handle' => $issued['user']['handle'] ?? null,
        ]);
    }

    public function resend(): void
    {
        $email = trim($this->email);

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->fieldErrors = ['email' => ['Enter the email you joined with.']];

            return;
        }

        $message = $this->act(fn () => $this->koma()->resendJoinCode($email));

        if ($message !== null) {
            $this->status = $message;
            $this->say($message);
        }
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
        return view('native.join-verify');
    }
}
