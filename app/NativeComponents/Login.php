<?php

namespace App\NativeComponents;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\Unverified;
use App\Native\Screen;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Native\Mobile\Facades\System;
use RuntimeException;

/**
 * Sign in. The API checks the email and password (and the authenticator code when two-step
 * sign-in is on) and issues one token for this phone, which TokenStore keeps in the Keychain or
 * Android Keystore. Nothing else about the fan is stored on the phone.
 */
class Login extends Screen
{
    public string $email = '';

    public string $password = '';

    public string $code = '';

    /** The API asked for the six-digit code: two-step sign-in is on for this account. */
    public bool $askForCode = false;

    /** A line from the screen before, such as "Signed out. See you soon!". */
    public ?string $status = null;

    /**
     * The account needs a step the app has no screen for yet (verifying the email, or the welcome
     * steps), so the fan finishes it on the website. Track G brings those screens to the app.
     *
     * @var array{message: string, url: string}|null
     */
    public ?array $finishOnWeb = null;

    public string $server = '';

    public function mount(): void
    {
        // From the screen before, or flashed by Unauthenticated::render() when a 401 escaped a screen.
        $status = $this->data('status') ?? session('status');
        $this->status = is_string($status) ? $status : null;
        $this->server = rtrim((string) config('koma.api.url'), '/');
    }

    public function signIn(): void
    {
        $this->fieldErrors = [];
        $this->status = null;
        $this->finishOnWeb = null;

        $validator = Validator::make(
            ['email' => trim($this->email), 'password' => $this->password, 'code' => trim($this->code)],
            [
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string'],
                'code' => ['nullable', 'string', 'max:16'],
            ],
        );

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        try {
            $signedIn = $this->koma()->signIn(
                trim($this->email),
                $this->password,
                $this->deviceName(),
                filled(trim($this->code)) ? trim($this->code) : null,
            );
        } catch (InvalidInput $e) {
            $this->fieldErrors = $this->formErrors($e);
            $this->askForCode = $this->askForCode || array_key_exists('code', $e->errors);

            return;
        } catch (Unverified $e) {
            // The API has just emailed a code. The app never asks again by itself: each sign-in
            // with this account sends another one.
            $this->finishOnWeb = [
                'message' => "{$e->getMessage()} Check your email, then enter the code on the website and sign in here.",
                'url' => $this->website('/verify'),
            ];

            return;
        } catch (ApiFailed $e) {
            $this->fieldErrors = ['email' => [$e->getMessage()]];

            return;
        }

        // A token for an account still in its welcome steps opens nothing but those steps, so
        // storing it would only bounce the fan back here from Home. Revoke it at once rather
        // than leave it live on the server for its 24 hours.
        if ($signedIn['step'] !== 'done') {
            rescue(fn () => $this->koma()->signOut($signedIn['token']), report: false);
            $this->finishOnWeb = [
                'message' => 'Your account is almost ready. Finish setting it up on the website, then sign in here.',
                'url' => $this->website('/welcome'),
            ];

            return;
        }

        try {
            $this->tokens()->put($signedIn['token']);
        } catch (RuntimeException) {
            // Don't leave a working token on the server that no device holds.
            rescue(fn () => $this->koma()->signOut($signedIn['token']), report: false);
            $this->fieldErrors = ['email' => ["This device couldn't save your sign-in. Try again."]];

            return;
        }

        $this->password = '';
        $this->code = '';
        session()->put('koma.handle', $signedIn['user']['handle'] ?? null);

        $this->replace($this->pullIntended('/'));
    }

    protected function guardedByLock(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view('native.login');
    }

    /** A page on Koma's website, where a fan finishes what the app can't do yet. */
    private function website(string $path): string
    {
        return rtrim((string) config('koma.web.url'), '/').$path;
    }

    /** The name the token gets on the server, so a list of signed-in devices can tell them apart. */
    private function deviceName(): string
    {
        if (! $this->tokens()->onDevice()) {
            return 'Koma mobile';
        }

        return match (System::platform()) {
            'ios' => 'Koma for iOS',
            'android' => 'Koma for Android',
            default => 'Koma mobile',
        };
    }

    /**
     * The form has email, password and code fields. Anything else the API rejects (such as the
     * device name) is shown under email.
     *
     * @return array<string, list<string>>
     */
    private function formErrors(InvalidInput $e): array
    {
        $errors = Arr::only($e->errors, ['email', 'password', 'code']);
        $others = Arr::flatten(Arr::except($e->errors, ['email', 'password', 'code']));

        if ($others !== [] || $errors === []) {
            $errors['email'] = [...($errors['email'] ?? []), ...($others ?: [$e->getMessage()])];
        }

        // Asked for the code for the first time: that's a prompt, not a mistake.
        if (isset($errors['code']) && ! $this->askForCode && trim($this->code) === '') {
            unset($errors['code']);
        }

        return $errors;
    }
}
