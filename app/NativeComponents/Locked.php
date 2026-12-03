<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Services\AppLock;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Facades\Biometrics;

/**
 * The lock screen. The phone checks the face or fingerprint (Face ID, Touch ID or Android
 * biometrics, with the passcode as the fallback) and the app carries on to where the fan was going.
 *
 * Only an answer to a prompt this screen opened counts: $asking is set when it asks and cleared
 * by the first answer, so a stray "success" can't unlock the app.
 */
class Locked extends Screen
{
    public bool $asking = false;

    public bool $failed = false;

    public function mount(): void
    {
        if (! app(AppLock::class)->locked()) {
            $this->replace($this->pullIntended('/'));

            return;
        }

        $this->ask();
    }

    public function ask(): void
    {
        $this->asking = true;
        $this->failed = false;

        Biometrics::prompt();
    }

    #[On(Completed::class)]
    public function answered(bool $success): void
    {
        if (! $this->asking) {
            return;
        }

        $this->asking = false;

        if (! $success) {
            $this->failed = true;

            return;
        }

        app(AppLock::class)->unlock();
        $this->replace($this->pullIntended('/'));
    }

    /** Android's back button leaves the app from here rather than revealing the screen behind. */
    public function onBackPressed(): void
    {
        //
    }

    protected function guardedByLock(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view('native.locked');
    }
}
