<?php

namespace App\NativeComponents;

use App\Exceptions\Api\ApiFailed;
use App\Native\Concerns\ListsPosts;
use App\Native\Screen;
use App\Services\AppLock;
use App\Services\Reminders;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Facades\Biometrics;

/**
 * The fan's own tab: their profile, their fan card, their posts, what's set on this phone
 * (reminders and the app lock), their account, and signing out.
 */
class Me extends Screen
{
    use ListsPosts;

    /** @var array<string, mixed>|null */
    public ?array $me = null;

    /** @var array<string, mixed>|null */
    public ?array $profile = null;

    public bool $lockOn = false;

    /** Waiting for the face or finger before the lock goes on or off. */
    public bool $asking = false;

    /** What the face or finger is for: 'on' or 'off'. */
    public ?string $lockChange = null;

    public function mount(): void
    {
        $this->lockOn = app(AppLock::class)->enabled();

        $signedIn = $this->load(fn () => $this->koma()->me());

        if ($signedIn !== null) {
            $this->me = $signedIn['me'];
            $this->profile = $signedIn['profile'];
            session()->put('koma.handle', $this->me['handle'] ?? null);
            $this->loadPosts();
        }
    }

    /** Back from the fan card or a post: the counts may have moved. */
    public function onResume(): void
    {
        $this->mount();
    }

    public function openCard(): void
    {
        $this->navigate('/me/card');
    }

    public function openSettings(): void
    {
        $this->navigate('/me/settings');
    }

    public function compose(): void
    {
        $this->navigate('/compose');
    }

    protected function fetchPosts(?int $before): array
    {
        return $this->koma()->userPosts((string) ($this->me['handle'] ?? ''), $before);
    }

    /**
     * Turning the lock on asks for the face or finger first, so a fan can't lock themselves out
     * of an app their phone can't unlock.
     */
    public function turnLockOn(): void
    {
        if ($this->lockedOut()) {
            return;
        }

        $this->asking = true;
        $this->lockChange = 'on';

        Biometrics::prompt();
    }

    /** Turning it off asks too, so whoever picks up an unlocked phone can't switch it off. */
    public function turnLockOff(): void
    {
        if ($this->lockedOut()) {
            return;
        }

        $this->asking = true;
        $this->lockChange = 'off';

        Biometrics::prompt();
    }

    #[On(Completed::class)]
    public function answered(bool $success): void
    {
        if (! $this->asking) {
            return;
        }

        $this->asking = false;
        $change = $this->lockChange;
        $this->lockChange = null;

        if (! $success) {
            return;
        }

        if ($change === 'on') {
            app(AppLock::class)->enable();
            $this->lockOn = true;
            $this->say('Koma is locked when you step away for 10 minutes.');
        } elseif ($change === 'off') {
            app(AppLock::class)->disable();
            $this->lockOn = false;
            $this->say('The app lock is off.');
        }
    }

    public function signOut(): void
    {
        if ($this->lockedOut()) {
            return;
        }

        try {
            $this->koma()->signOut();
        } catch (ApiFailed) {
            // Offline: forget the token here anyway. It stays valid on the server until the
            // fan signs out of this device from the web app.
        }

        $this->tokens()->forget();
        // The next fan to sign in on this phone starts without this one's lock or reminders.
        app(AppLock::class)->forget();
        app(Reminders::class)->oshi(null, null);
        $this->dropAllDrafts();
        session()->flush();

        $this->replace('/login', ['status' => 'Signed out. See you soon!']);
    }

    public function isTabRoot(): bool
    {
        return true;
    }

    public function navTitle(): string
    {
        return 'Me';
    }

    public function render(): View
    {
        return view('native.me');
    }
}
