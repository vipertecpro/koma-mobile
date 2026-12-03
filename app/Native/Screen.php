<?php

namespace App\Native;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\Unauthenticated;
use App\Services\KomaApi;
use App\Services\TokenStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Device;
use Native\Mobile\Facades\Dialog;

/**
 * What every Koma screen shares: the API, and one way of handling its failures.
 *
 * A screen loads what it shows with load(), and a button press does its work with act().
 *
 * - load() turns a failure into $failure, which the screen's view draws in place of its content
 *   (resources/views/native/partials/failure.blade.php): offline with "Try again", not found,
 *   or signed out with "Sign in". Once the screen has shown its content, a refresh that can't
 *   reach the API keeps that content and says why in a toast instead.
 * - act() keeps the screen as it is and says what went wrong: the API's field errors land in
 *   $fieldErrors for the form to show, anything else is a short toast.
 *
 * Either way a 401 (the token was revoked, perhaps from the web app) forgets the token and opens
 * Sign in, exactly once.
 */
abstract class Screen extends NativeComponent
{
    /**
     * Why the content couldn't load, or null when it did.
     *
     * @var array{kind: 'offline'|'missing'|'signed_out', message: string, reason: string|null}|null
     */
    public ?array $failure = null;

    /** @var array<string, list<string>> The API's messages for each form field it rejected. */
    public array $fieldErrors = [];

    /** The screen has shown its content once. A failed refresh then keeps it, and says so. */
    public bool $loaded = false;

    protected function koma(): KomaApi
    {
        return app(KomaApi::class);
    }

    protected function tokens(): TokenStore
    {
        return app(TokenStore::class);
    }

    /**
     * Runs a call that loads what the screen shows. On failure it records why in $failure and
     * returns null, so the view draws the failure instead of half a screen.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T|null
     */
    protected function load(Closure $call): mixed
    {
        $this->failure = null;

        try {
            $result = $call();
            $this->loaded = true;

            return $result;
        } catch (Unauthenticated $e) {
            $this->signedOut($e);
        } catch (NotFound $e) {
            $this->failure = ['kind' => 'missing', 'message' => $this->missingMessage(), 'reason' => null];
        } catch (ApiFailed $e) {
            if ($this->loaded) {
                // Offline or slow on a refresh: the last screen stays, with what went wrong.
                $this->say($e->getMessage());
            } else {
                $this->failure = ['kind' => 'offline', 'message' => $e->getMessage(), 'reason' => $e->reason];
            }
        }

        return null;
    }

    /**
     * Runs a call that the screen can do without: a panel or a rail. It returns null on failure
     * and leaves the rest of the screen alone. Only a revoked token stops the screen.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T|null
     */
    protected function optional(Closure $call): mixed
    {
        try {
            return $call();
        } catch (Unauthenticated $e) {
            $this->signedOut($e);
        } catch (ApiFailed) {
            //
        }

        return null;
    }

    /**
     * Runs what a button press asked for. Field errors go to $fieldErrors; any other failure is a
     * toast, and the screen stays as it was.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T|null
     */
    protected function act(Closure $call): mixed
    {
        $this->fieldErrors = [];

        try {
            return $call();
        } catch (Unauthenticated $e) {
            $this->signedOut($e);
        } catch (InvalidInput $e) {
            $this->fieldErrors = $e->errors ?: ['api' => [$e->getMessage()]];
            $this->say(collect($this->fieldErrors)->flatten()->first() ?? $e->getMessage());
        } catch (NotFound) {
            $this->say("That isn't there any more.");
        } catch (ApiFailed $e) {
            $this->say($e->getMessage());
        }

        return null;
    }

    /** "Try again" on the failure panel: the screen loads itself again. */
    public function retry(): void
    {
        $this->failure = null;
        $this->mount();
    }

    /** "Sign in" on the signed-out panel. */
    public function signInAgain(): void
    {
        $this->replace('/login');
    }

    /** A short message at the foot of the screen, read out by VoiceOver and TalkBack. */
    protected function say(string $message): void
    {
        Dialog::toast($message);
    }

    /** A short haptic tap when something the fan did has worked: a stamp, a follow, a post. */
    protected function haptic(): void
    {
        rescue(fn () => Device::vibrate(), report: false);
    }

    /** The first message the API gave for a field, for the text input's supporting line. */
    public function error(string $field): ?string
    {
        return $this->fieldErrors[$field][0] ?? null;
    }

    /** What the not-found panel says. Screens about a person or a post say it their own way. */
    protected function missingMessage(): string
    {
        return "This isn't on Koma, or it has been taken down.";
    }

    /**
     * Where the fan was going when Sign in or the lock screen stepped in, as a path inside the
     * app. Only a path that one of the app's screens answers counts (not the not-found screen);
     * anything else, or nothing, is $default.
     */
    protected function pullIntended(string $default): string
    {
        $url = session()->pull('url.intended');
        $path = is_string($url) ? parse_url($url, PHP_URL_PATH) : null;

        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $default;
        }

        $route = rescue(fn () => Route::getRoutes()->match(Request::create($path)), report: false);

        return $route !== null && in_array($route->getName(), ['login', 'locked', 'missing'], true) === false ? $path : $default;
    }

    /**
     * Keeps what the fan is writing (a post, a comment) for this account, so a lost connection or
     * an expired sign-in never loses it. Signing out on purpose flushes the session, drafts too.
     *
     * @param  array<string, mixed>  $draft
     */
    protected function keepDraft(string $key, array $draft): void
    {
        session()->put('koma.drafts.'.$key, ['handle' => session('koma.handle'), 'draft' => $draft]);
    }

    /** @return array<string, mixed>|null A draft kept by this account, never another's. */
    protected function draft(string $key): ?array
    {
        $kept = session('koma.drafts.'.$key);

        return is_array($kept) && ($kept['handle'] ?? null) === session('koma.handle') && is_array($kept['draft'] ?? null)
            ? $kept['draft']
            : null;
    }

    protected function dropDraft(string $key): void
    {
        session()->forget('koma.drafts.'.$key);
    }

    private function signedOut(Unauthenticated $e): void
    {
        $this->tokens()->forget();
        $this->failure = ['kind' => 'signed_out', 'message' => $e->getMessage(), 'reason' => null];
        $this->replace('/login', ['status' => $e->getMessage()]);
    }
}
