<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\View\View;

/** Settings: one row per page, as on the website's /settings. */
class Settings extends Screen
{
    public const PAGES = [
        ['label' => 'Profile', 'text' => 'Name, handle, bio, pronouns and links', 'icon' => 'person', 'path' => '/me/settings/profile'],
        ['label' => 'Email', 'text' => 'The address you sign in with', 'icon' => 'mail', 'path' => '/me/settings/email'],
        ['label' => 'Password', 'text' => 'Changing it signs out your other devices', 'icon' => 'lock', 'path' => '/me/settings/password'],
        ['label' => 'Security', 'text' => 'Two-step sign-in, devices and browsers', 'icon' => 'shield', 'path' => '/me/settings/security'],
        ['label' => 'Appearance', 'text' => 'Light, dark and motion', 'icon' => 'visibility', 'path' => '/me/settings/appearance'],
    ];

    public function mount(): void
    {
        //
    }

    public function open(int $index): void
    {
        if (isset(self::PAGES[$index])) {
            $this->navigate(self::PAGES[$index]['path']);
        }
    }

    public function navTitle(): string
    {
        return 'Settings';
    }

    public function render(): View
    {
        return view('native.settings', ['pages' => self::PAGES]);
    }
}
