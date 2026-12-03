<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\View\View;

/** Any path the app has no screen for: an old link, or a deep link from a newer version. */
class NotFound extends Screen
{
    public function navTitle(): string
    {
        return 'Not found';
    }

    public function home(): void
    {
        $this->replace('/');
    }

    public function render(): View
    {
        return view('native.not-found');
    }
}
