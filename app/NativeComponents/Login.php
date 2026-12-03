<?php

namespace App\NativeComponents;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\Unverified;
use App\Native\Screen;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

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
        } catch (Unverified) {
            // The password was right and the API has just emailed a fresh code, with no token.
            // The code screen takes it from here; it never asks for another code by itself.
            $this->password = '';
            $this->navigate('/join/verify', ['email' => trim($this->email), 'sent' => true]);

            return;
        } catch (ApiFailed $e) {
            $this->fieldErrors = ['email' => [$e->getMessage()]];

            return;
        }

        // A setup token (the welcome steps aren't done) is kept, and opens only those steps.
        if (! $this->holdToken($signedIn['token'], $signedIn['user']['handle'] ?? null, $signedIn['step'])) {
            $this->fieldErrors = ['email' => ["This device couldn't save your sign-in. Try again."]];

            return;
        }

        $this->password = '';
        $this->code = '';

        $this->replace($signedIn['step'] === 'done' ? $this->pullIntended('/') : '/welcome');
    }

    protected function guardedByLock(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view('native.login');
    }

    public function join(): void
    {
        $this->navigate('/join');
    }

    public function forgot(): void
    {
        $this->navigate('/forgot', ['email' => trim($this->email)]);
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
