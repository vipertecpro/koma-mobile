<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Join Koma: name, handle, email and password. The API answers the same whether or not the
 * email already has an account and never hands out a token here; the emailed code, entered on
 * the next screen, gets the first one.
 */
class Join extends Screen
{
    public string $name = '';

    public string $handle = '';

    public string $email = '';

    public string $password = '';

    public function mount(): void
    {
        //
    }

    public function join(): void
    {
        $form = [
            'name' => trim($this->name),
            'handle' => mb_strtolower(trim($this->handle)),
            'email' => trim($this->email),
            'password' => $this->password,
        ];

        $validator = Validator::make($form, [
            'name' => ['required', 'string', 'max:60'],
            'handle' => ['required', 'string', 'regex:/^[a-z0-9_.]{3,30}$/'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ], [
            'handle.regex' => 'Use 3 to 30 of a–z, 0–9, "_" and ".".',
        ]);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $message = $this->act(fn () => $this->koma()->join($form['name'], $form['handle'], $form['email'], $form['password']));

        if ($message === null) {
            // A handle that's taken is named (handles are public); an email that's taken never is.
            return;
        }

        $this->password = '';
        $this->navigate('/join/verify', ['email' => $form['email'], 'sent' => true, 'message' => $message]);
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
        return view('native.join');
    }
}
