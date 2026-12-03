<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\View\View;

/**
 * Appearance. The website has its own light, dark and reduced-motion switches; the app follows
 * the phone's (an owner decision: "appearance stays on the device"). EDGE can't change the
 * theme of screens already drawn, and the app adds no animations of its own.
 */
class SettingsAppearance extends Screen
{
    public function mount(): void
    {
        //
    }

    public function navTitle(): string
    {
        return 'Appearance';
    }

    public function render(): View
    {
        return view('native.settings-appearance');
    }
}
