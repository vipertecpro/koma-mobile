<?php

namespace App\Native;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\Unauthenticated;
use App\NativeComponents\PostCreate;
use App\Services\AppLock;
use App\Services\KomaApi;
use App\Services\TokenStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Device;
use Native\Mobile\Facades\Dialog;
use Native\Mobile\Facades\System;
use RuntimeException;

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
 * Sign in, exactly once. And with the app lock on, all three open the lock screen instead of
 * running once the fan has been away for ten minutes, even on a screen that stayed open.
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

    /** Set while a timer (the pulse) runs the screen's calls, which never count as the fan being there. */
    protected bool $polling = false;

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
        if ($this->lockedOut()) {
            return null;
        }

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
        if ($this->lockedOut()) {
            return null;
        }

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
        if ($this->lockedOut()) {
            return null;
        }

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

    /** Whether the tab bar steps aside: screens with a box to write in at their foot say yes. */
    public function hidesTabBar(): bool
    {
        return false;
    }

    /** Whether the app lock covers this screen. Sign in and the lock screen itself say no. */
    protected function guardedByLock(): bool
    {
        return true;
    }

    /**
     * The unlocked guard runs only when a screen opens. A screen left open (or the app brought
     * back after ten minutes) checks here, before it calls the API, and opens the lock screen
     * instead. Using the app counts as being there, so each call keeps it unlocked.
     */
    protected function lockedOut(): bool
    {
        // A fan still in the welcome steps holds a setup token, which every other screen's
        // calls would answer with 401 (and so forget). Send them back to finish instead.
        if (! $this->partOfSetup() && $this->settingUp()) {
            $this->replace('/welcome');

            return true;
        }

        if (! $this->guardedByLock()) {
            return false;
        }

        $lock = app(AppLock::class);

        if (! $lock->locked()) {
            if (! $this->polling) {
                $lock->touch();
            }

            return false;
        }

        $this->replace('/locked');

        return true;
    }

    /** Whether this screen belongs to the welcome steps, which a setup token may open. */
    protected function partOfSetup(): bool
    {
        return false;
    }

    /** The phone holds a setup token: the account is verified but its welcome steps aren't done. */
    protected function settingUp(): bool
    {
        return is_string(session('koma.setup')) && $this->tokens()->get() !== null;
    }

    /**
     * Runs a call made on a timer (the pulse), not by the fan. It never counts as the fan being
     * there, so a conversation left open still locks after ten minutes; it never toasts, so a
     * poll that fails offline or during a 429 wait just tries again next time; and only a
     * revoked token stops it.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T|null
     */
    protected function quietly(Closure $call): mixed
    {
        // Signed out already (a tab root left mounted behind the sign-in screen): nothing to ask.
        if ($this->tokens()->get() === null || $this->settingUp()) {
            return null;
        }

        if ($this->guardedByLock() && app(AppLock::class)->locked()) {
            $this->replace('/locked');

            return null;
        }

        $polling = $this->polling;
        $this->polling = true;

        try {
            return $call();
        } catch (Unauthenticated $e) {
            $this->signedOut($e);
        } catch (ApiFailed) {
            //
        } finally {
            $this->polling = $polling;
        }

        return null;
    }

    /**
     * Keeps a token the API has just issued (signing in, or finishing joining) and remembers
     * whose it is. A setup token also marks the welcome steps as waiting. When the phone can't
     * store it, the token is revoked so none is left live on the server that no device holds.
     */
    protected function holdToken(#[\SensitiveParameter] string $token, mixed $handle, string $step): bool
    {
        try {
            $this->tokens()->put($token);
        } catch (RuntimeException) {
            rescue(fn () => $this->koma()->signOut($token), report: false);

            return false;
        }

        session()->put('koma.handle', is_string($handle) && $handle !== '' ? $handle : null);
        session()->put('koma.setup', $step === 'done' ? null : $step);

        return true;
    }

    /**
     * Swaps in the full token the API handed back once (the last welcome step, a verified code,
     * a new password). The old token already stopped working on the server.
     */
    protected function swapToken(#[\SensitiveParameter] string $token): bool
    {
        try {
            $this->tokens()->put($token);
        } catch (RuntimeException) {
            rescue(fn () => $this->koma()->signOut($token), report: false);
            $this->tokens()->forget();
            session()->forget('koma.setup');
            $this->replace('/login', ['status' => "This device couldn't save your sign-in. Sign in again."]);

            return false;
        }

        session()->forget('koma.setup');

        return true;
    }

    /** The name a token gets on the server, so the fan's list of devices can tell them apart. */
    protected function deviceName(): string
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
        // A reload the timer asked for never toasts: the fan didn't do anything.
        if ($this->polling) {
            return;
        }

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
     * an expired sign-in never loses it. Drafts are filed under the fan's handle: a different fan
     * signing in on the same phone never sees them, and the first fan gets them back. Signing out
     * on purpose drops them all (dropAllDrafts()).
     *
     * @param  array<string, mixed>  $draft
     */
    protected function keepDraft(string $key, array $draft): void
    {
        $shelf = $this->draftShelf();

        if ($shelf !== null) {
            session()->put($shelf.'.'.$key, $draft);
        }
    }

    /** @return array<string, mixed>|null A draft kept by this account, never another's. */
    protected function draft(string $key): ?array
    {
        $shelf = $this->draftShelf();
        $kept = $shelf !== null ? session($shelf.'.'.$key) : null;

        return is_array($kept) ? $kept : null;
    }

    protected function dropDraft(string $key): void
    {
        $shelf = $this->draftShelf();

        if ($shelf !== null) {
            session()->forget($shelf.'.'.$key);
        }
    }

    /** Signing out: every draft on the phone goes, with the picker's copies of their pictures. */
    protected function dropAllDrafts(): void
    {
        $drafts = session()->pull('koma.drafts');

        if (is_array($drafts)) {
            array_walk_recursive($drafts, function (mixed $value, int|string $key): void {
                if ($key === 'path') {
                    PostCreate::discardCopy($value);
                }
            });
        }
    }

    /**
     * Where this fan's drafts are kept in the session, or null with no fan to keep them for. The
     * handle is hashed because handles may hold dots, which the session reads as nesting.
     */
    private function draftShelf(): ?string
    {
        $handle = session('koma.handle');

        // Signed in, but the session forgot who (it outlived its lifetime): ask the API once.
        if ((! is_string($handle) || $handle === '') && $this->tokens()->get() !== null) {
            $handle = $this->optional(fn () => $this->koma()->me()['me']['handle'] ?? null);
            session()->put('koma.handle', is_string($handle) && $handle !== '' ? $handle : null);
        }

        return is_string($handle) && $handle !== '' ? 'koma.drafts.'.hash('sha256', $handle) : null;
    }

    protected function signedOut(Unauthenticated $e): void
    {
        $this->tokens()->forget();
        // The lock belongs to the account that set it; left on, it would trap whoever signs in
        // next (a setup token bounces between /locked and /welcome). The badge goes with it.
        app(AppLock::class)->forget();
        session()->forget(['koma.setup', 'koma.unread']);
        $this->failure = ['kind' => 'signed_out', 'message' => $e->getMessage(), 'reason' => null];
        $this->replace('/login', ['status' => $e->getMessage()]);
    }
}
