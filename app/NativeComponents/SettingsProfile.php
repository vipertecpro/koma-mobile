<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Edit profile: the same form as the website's /settings/profile. Links are one address per
 * line. Photos can be removed here; choosing new ones stays on the website for now.
 */
class SettingsProfile extends Screen
{
    public string $name = '';

    public string $handle = '';

    public string $bio = '';

    public string $pronouns = '';

    public string $links = '';

    public bool $hasAvatar = false;

    public bool $hasCover = false;

    public bool $removeAvatar = false;

    public bool $removeCover = false;

    public function mount(): void
    {
        $kept = $this->draft('profile');
        $me = $this->load(fn () => $this->koma()->me());

        if ($me === null) {
            return;
        }

        $profile = $me['profile'];
        $this->hasAvatar = is_string($profile['avatar_url'] ?? null);
        $this->hasCover = is_string($profile['cover_url'] ?? null);

        // A draft kept when a save failed (offline, or signed out) wins over what the API has.
        $this->name = (string) ($kept['name'] ?? $profile['name'] ?? '');
        $this->handle = (string) ($kept['handle'] ?? $profile['handle'] ?? '');
        $this->bio = (string) ($kept['bio'] ?? $profile['bio'] ?? '');
        $this->pronouns = (string) ($kept['pronouns'] ?? $profile['pronouns'] ?? '');
        $this->links = (string) ($kept['links'] ?? implode("\n", array_filter(array_map(
            fn ($link) => is_array($link) && is_string($link['url'] ?? null) ? $link['url'] : null,
            is_array($profile['links'] ?? null) ? $profile['links'] : [],
        ))));
    }

    public function navTitle(): string
    {
        return 'Profile';
    }

    public function toggleRemoveAvatar(): void
    {
        $this->removeAvatar = ! $this->removeAvatar;
    }

    public function toggleRemoveCover(): void
    {
        $this->removeCover = ! $this->removeCover;
    }

    public function save(): void
    {
        $form = [
            'name' => trim($this->name),
            'handle' => mb_strtolower(trim($this->handle)),
            'bio' => trim($this->bio),
            'pronouns' => trim($this->pronouns),
            'links' => trim($this->links),
        ];

        $validator = Validator::make($form, [
            'name' => ['required', 'string', 'max:60'],
            'handle' => ['required', 'string', 'regex:/^[a-z0-9_.]{3,30}$/'],
            'bio' => ['nullable', 'string', 'max:160'],
            'pronouns' => ['nullable', 'string', 'max:30'],
            'links' => ['nullable', 'string', 'max:900'],
        ], ['handle.regex' => 'Use 3 to 30 of a–z, 0–9, "_" and ".".']);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $this->keepDraft('profile', $form);
        $profile = $this->act(fn () => $this->koma()->saveProfile([...$form, 'remove_avatar' => $this->removeAvatar, 'remove_cover' => $this->removeCover], settings: true));

        if ($profile === null) {
            return;
        }

        $this->dropDraft('profile');
        session()->put('koma.handle', is_string($profile['handle'] ?? null) ? $profile['handle'] : $form['handle']);
        $this->hasAvatar = $this->hasAvatar && ! $this->removeAvatar;
        $this->hasCover = $this->hasCover && ! $this->removeCover;
        $this->removeAvatar = $this->removeCover = false;
        $this->haptic();
        $this->say('Profile saved.');
    }

    public function render(): View
    {
        return view('native.settings-profile');
    }
}
